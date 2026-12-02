import os
from pathlib import Path
from typing import Optional
from dotenv import load_dotenv

import cv2
import numpy as np
import time
import threading
import asyncio
import mediapipe as mp

from mediapipe.tasks import python
from mediapipe.tasks.python import vision
from PIL import Image
from transformers import CLIPProcessor, CLIPModel

from db_utils import get_student_attire_condition

import uvicorn
from fastapi import FastAPI, Depends, HTTPException, Query
from fastapi.responses import StreamingResponse
from fastapi.middleware.cors import CORSMiddleware
from contextlib import asynccontextmanager

# ---
# secure access via token
# ---

# load token from .env file (and web/.env if present)
load_dotenv()
web_env = Path(__file__).resolve().parents[3] / "web" / ".env"
if web_env.exists():
    load_dotenv(web_env)

GATE_TOKEN = os.getenv("GATE_TOKEN") or os.getenv("VITE_GATE_TOKEN") or "a9e7aa90f9de0a3d04c7e5b46d5923a7fe5ed65813fa131d05a2a40d64511845"

def verify_access(token: str = Query(None)):
  # if token is wrong or does not exist
  if token != GATE_TOKEN:
    # raise exception code 401
    raise HTTPException(status_code=401, detail="Unauthorized Access: Missing or Invalid Token")

# ---
# create pose detector
# ---
script_dir = os.path.dirname(os.path.abspath(__file__))
task_path = os.path.join(script_dir, "pose_landmarker_full.task")
# base_options = python.BaseOptions(model_asset_path="pose_landmarker_full.task")
base_options = python.BaseOptions(model_asset_path=task_path)

# confidence threshold is 0.5
options = vision.PoseLandmarkerOptions(
  base_options=base_options, 
  running_mode = vision.RunningMode.VIDEO,
  num_poses = 1,
  min_pose_detection_confidence=0.5,
  min_pose_presence_confidence=0.7,
  min_tracking_confidence=0.5
  )
pose_landmarker = vision.PoseLandmarker.create_from_options(options)

# ---
# initialize CLIP
# ---
model_id = "openai/clip-vit-base-patch32"
processor = CLIPProcessor.from_pretrained(model_id)
model = CLIPModel.from_pretrained(model_id)

# TODO: test with actual uniforms and improve prompts
PIERCING_RULES = {
  "inappropriate": [
    "A close-up photo of a man's head wearing a metal earring",
    "A close-up photo of a man's head with facial piercings"
  ],
  "appropriate": [
    "A close-up photo of a man's head with clean, bare ears and no jewelry",
    "A close-up photo of a man's head with no earrings"
  ]
}
UNIFORM_RULES = {
  "JUNIOR_HIGH_MALE": {
    "inappropriate": [
      "A photo of a person wearing jeans",
      "A photo of a person wearing casual attire",
      "A photo of a person wearing informal attire",
      "A photo of a person wearing sneakers",
      "A photo of a person wearing a white polo with a blue circular logo with nothing hanging over the shirt and black pants"
    ],
    "appropriate": [
      "A photo of a person wearing a white polo with a blue circular logo and black pants and an ID lanyard",
    ],
  },
  "SENIOR_HIGH_FEMALE": {
    "inappropriate": [
      "A photo of a person wearing a skirt above the knee",
      "A photo of a person wearing casual attire",
      "A photo of a person wearing informal attire",
    ],
    "appropriate": [
      "A photo of a person wearing a black blazer with a white undershirt, an ID lace, a black skirt, and black shoes",
    ],
  },
  "COLLEGE_BSIT_MALE": {
    "inappropriate": [
      "A photo of a person wearing ripped jeans",
      "A photo of a person wearing casual streetwear",
    ],
    "appropriate": [
      "A photo of a person wearing a light blue polo, an ID lace, navy slacks and black shoes",
    ],
  },
  "P.E. Uniform": {
    "inappropriate": [
      "A photo of a person wearing a plain white t-shirt with no logo and light wash jeans",
      "A photo of a person wearing casual streetwear and baggy jeans",
      "A photo of a person wearing a dark or colored shirt",
      "A photo of a person wearing a light blue polo shirt and navy slacks",
      "A photo of a person wearing a navy blazer with a white undershirt and a navy skirt",
    ],
    "appropriate": [
      "A photo of a student wearing a white t-shirt with a large circular blue graphic on the chest and royal blue athletic track pants with white side stripes",
      "A photo of a person wearing a printed white shirt and shiny blue jogging pants",
    ],
  },
}

# ---
# shared state
# ---
running = True
cap = None
freeze_frame = None
frame_timestamp_ms = 0 # for motion smoothing and so it works with RunningMode.VIDEO
latest_frame_bytes = None

# processing loop
freeze_frame = None
clip_frame = None
head_crop_frame = None

def capture_camera():
  global freeze_frame, frame_timestamp_ms, latest_frame_bytes, running, cap, clip_frame, head_crop_frame

  try:
    display_frame = None
    while running:
      # if freeze frame exists, display it
      if freeze_frame is not None:
        display_frame = freeze_frame
      elif cap is None or not cap.isOpened():
        # Camera is not available (e.g. locked by capture.py on single webcam dev)
        placeholder = np.zeros((720, 1280, 3), dtype=np.uint8)
        cv2.putText(placeholder, "CAMERA UNAVAILABLE / IN USE BY ID SCANNER", (100, 300),
                    cv2.FONT_HERSHEY_SIMPLEX, 0.9, (0, 0, 255), 2)
        cv2.putText(placeholder, "Single webcam: set UNIFORM_MODE=stub_compliant in web/.env", (100, 360),
                    cv2.FONT_HERSHEY_SIMPLEX, 0.7, (220, 220, 220), 2)
        cv2.putText(placeholder, "Or connect 2nd camera / DroidCam: set UNIF_CAMERA_INDEX=1", (100, 410),
                    cv2.FONT_HERSHEY_SIMPLEX, 0.7, (220, 220, 220), 2)
        display_frame = placeholder
        time.sleep(0.3)
      else:
        success, frame = cap.read()
        if not success:
          time.sleep(0.01)
          continue

        # mediapipe/pose estimation
        rgb = cv2.cvtColor(frame, cv2.COLOR_BGR2RGB)
        mp_image = mp.Image(image_format=mp.ImageFormat.SRGB, data=rgb)
        frame_timestamp_ms += 33

        result = pose_landmarker.detect_for_video(mp_image, frame_timestamp_ms)
        height, width = frame.shape[:2]

        if result.pose_landmarks:
          landmarks = result.pose_landmarks[0]

          # ---
          # uniform/attire checking
          # ---
          # get landmarks of nose, left and right ankles
          # nose = 0, left ankle = 27, right ankle = 28
          # alt: left and right feet indexes = 31, 32

          nose_norm_coords = landmarks[0]
          l_foot_norm_coords, r_foot_norm_coords = landmarks[31], landmarks[32]

          # # ---
          # # earrings/piercings checking (male students)
          # # ---
          # # get landmarks of ears and shoulders

          # l_ear_norm_coords, r_ear_norm_coords = landmarks[7], landmarks[8]
          # l_shoulder_norm_coords, r_shoulder_norm_coords = landmarks[11], landmarks[12]

          # # calculate space taken up by head in frame
          # head_x_norm_coords = [l_ear_norm_coords.x, r_ear_norm_coords.x, nose_norm_coords.x]
          # head_y_min = min(l_ear_norm_coords.y, r_ear_norm_coords.y)
          # head_y_max = min(l_shoulder_norm_coords.y, r_shoulder_norm_coords.y)

          # draw circles over landmarks (debugging)
          # landmarks_norm_coords_array = (nose_norm_coords, l_foot_norm_coords, r_foot_norm_coords)
          # for landmark in landmarks_norm_coords_array:
          #   landmark_x = int(landmark.x * width)
          #   landmark_y = int(landmark.y * height)
          #   cv2.circle(frame, (landmark_x, landmark_y), 20, (0, 255, 0), -1) 

          # calculate space taken up by body in frame
          highest_foot_landmark = max(l_foot_norm_coords.y, r_foot_norm_coords.y)
          body_ratio = highest_foot_landmark - nose_norm_coords.y
          # show percentage of frame taken up by body (debugging)
          # cv2.putText(frame, "Body takes up " + f"{body_ratio:.2f}" + "% of frame", (50, 50), cv2.FONT_HERSHEY_SIMPLEX, 2, (255, 0, 0), 2)

          # freeze frame once full body is in frame
          low_threshold = 0.70
          high_threshold = 0.80
          if low_threshold < body_ratio < high_threshold:
            # cv2.putText(frame, "VALID", (50, 50), cv2.FONT_HERSHEY_SIMPLEX, 2, (0, 255, 0), 2)
            freeze_frame = frame.copy()

            # ---
            # crop image to student before sending to CLIP
            # ---

            # get all normalized coordinates
            all_x_norm_coords = [landmark.x for landmark in landmarks]
            all_y_norm_coords = [landmark.y for landmark in landmarks]

            # convert to pixel coordinates
            x_min, x_max = int(min(all_x_norm_coords) * width), int(max(all_x_norm_coords) * width)
            y_min, y_max = int(min(all_y_norm_coords) * height), int(max(all_y_norm_coords) * height)

            # add padding
            padding_ratio_x = 0.05
            padding_ratio_y_bottom = 0.05
            padding_ratio_y_head = 0.15 # so head/face is included
            padding_x, padding_y_bottom, padding_y_top = int(width * padding_ratio_x), int(width * padding_ratio_y_bottom), int(width * padding_ratio_y_head)

            # constrain crop to be within bounds of frame (prevents slicing errors)
            x_min = max(0, x_min - padding_x)
            y_min = max(0, y_min - padding_y_top)
            x_max = min(width, x_max + padding_x)
            y_max = min(height, y_max + padding_y_bottom)

            # slice the frame array [x-range, y-range] for CLIP
            if x_max > x_min and y_max > y_min:
              clip_frame = frame[y_min:y_max, x_min:x_max].copy()

              # #show cropped frame (debugging)
              # cv2.imshow("Student Cropped Image", clip_frame)
            else:
              print("Bounding box invalid, skipping crop.")

            # # ---
            # # earrings/piercings checking (male students)
            # # ---
            # # convert to pixel coords
            # hd_x_min, hd_x_max = int(min(head_x_norm_coords) * width), int(max(head_x_norm_coords) * width)
            # hd_y_min, hd_y_max = int(head_y_min * height), int(head_y_max * height)
      
            # # add padding
            # hd_padding_ratio_x = 0.08
            # hd_padding_ratio_top = 0.10
            # hd_padding_x = int(width * hd_padding_ratio_x)
            # hd_padding_top = int(height * hd_padding_ratio_top)
      
            # hd_x_min = max(0, hd_x_min - hd_padding_x)
            # hd_y_min = max(0, hd_y_min - hd_padding_top)
            # hd_x_max = min(width, hd_x_max + hd_padding_top)
            # hd_y_max = min(height, hd_y_max)
      
            # if hd_x_max > hd_x_min and hd_y_max > hd_y_min:
            #   head_crop_frame = frame[hd_y_min:hd_y_max, hd_x_min:hd_x_max].copy()
            #   #show cropped frame (debugging)
            #   cv2.imwrite("debug_head_crop.jpg", head_crop_frame)
            # else:
            #   print("[UNIF. CHECKER] Bounding box invalid, skipping crop.")


          # # draw points on landmarks (debugging)
          # for pose in result.pose_landmarks:
          #   for landmark in pose:
          #     x = int(landmark.x * width)
          #     y = int(landmark.y * height)
          #     cv2.circle(frame, (x, y), 5, (0, 255, 0), -1)
        display_frame = frame    

      # ---
      # convert to jpg
      # ---
      ret, buffer = cv2.imencode(".jpg", display_frame)
      # frame_bytes = buffer.tobytes()
      if ret:
        latest_frame_bytes = buffer.tobytes()

      time.sleep(0.01)
  except Exception as e:
    print(f"\nCritical error in camera thread: {e}\n")
    running = False


# ---
# async lifespan manager
# ---
@asynccontextmanager
async def lifespan(app: FastAPI):
  global cap, running

  # clip warmup
  print(f"[UNIF. CHECKER] Warming up CLIP...")
  warmup_start = time.time()

  warmup_image = Image.new("RGB", (224, 224), color="black")

  for rule_data in UNIFORM_RULES.values():
    all_rule_prompts = rule_data["inappropriate"] + rule_data["appropriate"]
    warmup_inputs = processor(text=all_rule_prompts, images=warmup_image, return_tensors="pt", padding=True)
    model(**warmup_inputs)

  print(f"[UNIF. CHECKER] CLIP warmup completed in {time.time() - warmup_start:.2f}s.")

  # start cam (configurable via UNIF_CAMERA_INDEX: supports camera index or video file path)
  cam_source = os.environ.get("UNIF_CAMERA_INDEX", "0")
  cap = cv2.VideoCapture(int(cam_source) if cam_source.isdigit() else cam_source)

  if not cap.isOpened():
    print(f"\n[UNIF. CHECKER WARNING] Could not open camera source '{cam_source}'.")
    # If using default camera 0 and it failed (likely locked by capture.py), try camera 1
    if cam_source == "0":
      print("[UNIF. CHECKER] Trying fallback to camera index 1 (DroidCam/external)...")
      cap_alt = cv2.VideoCapture(1)
      if cap_alt.isOpened():
        cap = cap_alt
        print("[UNIF. CHECKER] Successfully connected to camera index 1!")
      else:
        cap_alt.release()
        print("[UNIF. CHECKER] No alternative camera found. Streaming placeholder frame.")
        print("[UNIF. CHECKER] Tip: If testing with 1 camera, set UNIFORM_MODE=stub_compliant in web/.env\n")

  cam_thread = threading.Thread(target=capture_camera, daemon=True)
  cam_thread.start()
  yield

  # shutdown
  running = False
  cam_thread.join(timeout=2.0)

  if cap is not None and cap.isOpened():
    cap.release()

# ---
# fastapi setup
# ---
app = FastAPI(lifespan=lifespan)
app.add_middleware(
  CORSMiddleware,
  allow_origins=["http://localhost:8000", "http://localhost:5173", "http://127.0.0.1:8000"],
  allow_methods=["*"],
  allow_headers=["*"]
)

# ---
# streamer
# ---
async def generate_frames():
  global running, latest_frame_bytes
  try:
    while running:
      frame_bytes = latest_frame_bytes

      if frame_bytes is not None:
        try:
          yield(b'--frame\r\n'
                b'Content-Type: image/jpeg\r\n\r\n' + frame_bytes + b'\r\n')
        except (RuntimeError, ConnectionError, BrokenPipeError):
          break
        
        await asyncio.sleep(0.03)
  except asyncio.CancelledError:
    pass
  finally:
    print("[UNIF. CHECKER] A client stream disconnected")

# ---
# fast api endpoints
# ---
@app.get("/video_feed", dependencies=[Depends(verify_access)])
async def video_feed():
  return StreamingResponse(generate_frames(), media_type="multipart/x-mixed-replace; boundary=frame")

# reset frame (debugging; need way to do this automatically obv in actual)
@app.get("/reset_frame", dependencies=[Depends(verify_access)])
def reset_frame():
  global freeze_frame
  freeze_frame = None
  return {"status": "Frame reset"}

last_processed_frame = None
cached_scan_result = None

@app.get("/id_scanned")
def scan_id(
      token: Optional[str] = Query(None),
      student_number: Optional[str] = Query(None),
      sex: Optional[str] = Query(None)
    ):

    if GATE_TOKEN and token != GATE_TOKEN:
        raise HTTPException(status_code=401, detail="Unauthorized Access: Missing or Invalid Token")

    global freeze_frame, last_processed_frame, cached_scan_result, clip_frame

    target_frame = clip_frame if clip_frame is not None else freeze_frame

    # return unavailable if neither crop nor freeze frame exists
    if target_frame is None:
        return {"status": "unavailable", "confidence": 0.0}

    # record time taken (debugging)
    start_time = time.time()

    # determine attire condition dynamically
    attire_condition = None
    if student_number:
        try:
            attire_condition = get_student_attire_condition(student_number)
        except Exception as e:
            print(f"[UNIFORM] Database lookup error for student {student_number}: {e}")
            attire_condition = None

    if not attire_condition or attire_condition == "Unknown":
        if sex:
            attire_condition = f"Standard_{sex.upper()}"
        else:
            attire_condition = "Standard_MALE"

    # Match key case-insensitively or fallback
    matched_key = next((k for k in UNIFORM_RULES if k.upper() == attire_condition.upper()), None)
    if matched_key:
        rule = UNIFORM_RULES[matched_key]
    else:
        rule = UNIFORM_RULES.get("JUNIOR_HIGH_MALE") or next(iter(UNIFORM_RULES.values()))

    # get appropriate and inappropriate prompts
    inapp_prompts = rule["inappropriate"]
    app_prompts = rule["appropriate"]
    attire_prompts = inapp_prompts + app_prompts
    inapp_count = len(inapp_prompts)

    rgb_clip_image = cv2.cvtColor(target_frame, cv2.COLOR_BGR2RGB)
    pli_image = Image.fromarray(rgb_clip_image)

    inputs = processor(text=attire_prompts, images=pli_image, return_tensors="pt", padding=True)
    outputs = model(**inputs)

    logits_per_image = outputs.logits_per_image
    probabilities = logits_per_image.softmax(dim=1).detach().numpy()[0]

    # get average of appropriateness and inappropriateness
    # makes it so that compliant prompts aren't fighting each other and contribute to the same "compliance" confidence rating
    inappropriate_prob = sum(probabilities[:inapp_count])
    appropriate_prob = sum(probabilities[inapp_count:])

    # get best match
    best_match_idx = probabilities.argmax()
    best_match_probability = probabilities[best_match_idx]
    best_match_prompt = attire_prompts[best_match_idx]

    for prompt, probability in zip(attire_prompts, probabilities):
        print(f"{prompt}: {probability * 100:.2f}%")

    # record time taken (debugging)
    process_time = time.time() - start_time

    print(f"\n [UNIF. CHECKER] Process completed in {process_time:.2f} seconds")
    print("\n--- SCORE SUMMARY ---")
    print(f"Total appropriate probability: {appropriate_prob * 100:.2f}%")
    print(f"Total inappropriate probability: {inappropriate_prob * 100:.2f}%")
    print(f"Best matching prompt: {best_match_prompt} at {best_match_probability * 100:.2f}%")

    piercing_flagged = False
    piercing_confidence = 0.0
    piercing_threshold = 0.65

    # # piercing/earrings check
    # if sex == "male" and head_crop_frame is not None:
    #   start_time_pr = time.time()
    #   inapp_pr_prompts = PIERCING_RULES["inappropriate"]
    #   app_pr_prompts = PIERCING_RULES["appropriate"]
    #   pr_prompts = inapp_pr_prompts + app_pr_prompts
    #   inapp_pr_count = len(inapp_pr_prompts)

    #   rgb_head_clip_image = cv2.cvtColor(head_crop_frame, cv2.COLOR_BGR2RGB)
    #   pli_head_image = Image.fromarray(rgb_head_clip_image)

    #   inputs_pr = processor(text=pr_prompts, images=pli_head_image, return_tensors="pt", padding=True)
    #   outputs_pr = model(**inputs_pr)

    #   logits_per_pr_image = outputs_pr.logits_per_image
    #   probabilities_pr = logits_per_pr_image.softmax(dim=1).detach().numpy()[0]

    #   inappropriate_prob_pr = sum(probabilities_pr[:inapp_pr_count])
    #   appropriate_prob_pr = sum(probabilities_pr[inapp_pr_count:])

    #   for prompt, probability in zip(pr_prompts, probabilities_pr):
    #     print(f"{prompt}: {probability * 100:.2f}%")

    #   process_pr_time = time.time() - start_time_pr
    #   print(f"\n [UNIF. CHECKER] Process completed in {process_pr_time:.2f} seconds")
    #   print("\n--- PIERCINGS/EARRINGS SUMMARY ---")
    #   print(f"Total appropriate probability: {appropriate_prob_pr * 100:.2f}%")
    #   print(f"Total inappropriate probability: {inappropriate_prob_pr * 100:.2f}%")

    #   if inappropriate_prob_pr >= piercing_threshold:
    #     piercing_flagged = True
    #     piercing_confidence = round(inappropriate_prob_pr * 100, 2)

    # ---
    # confidence-based routing
    # ---    
    confidence_threshold = 0.65
    highest_confidence = max(inappropriate_prob, appropriate_prob)

    # if system cannot confidently say within threshold, send to guard
    if highest_confidence < confidence_threshold:
        print(f"FLAGGED FOR REVIEW: Low confidence scan. Guard must manually verify. (only {highest_confidence * 100:.2f}% confidence)")
        status = "low_confidence"
    elif inappropriate_prob >= confidence_threshold:
        # attire is inappropriate
        print(f"DENIED: Inappropriate attire detected ({inappropriate_prob * 100:.2f}%).")
        status = "non_compliant"
    else:
        # attire is appropriate
        print(f"APPROVED: Compliant attire ({appropriate_prob * 100:.2f}%).")
        status = "compliant"

    cached_scan_result = {
      "status": status, 
      "confidence": float(highest_confidence * 100),
      # "piercing_flagged": bool(piercing_flagged),
      # "piercing_confidence": float(piercing_confidence)
    }

    last_processed_frame = target_frame

    return cached_scan_result

# run fastapi server
if __name__ == "__main__":
  uvicorn.run(app, host="127.0.0.1", port=8002)