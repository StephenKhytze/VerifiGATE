## ID Scanning Module: routes and pages

### Ports and processes (development)

| Process | Address | How to start |
|---|---|---|
| Laravel + Queue + Vite | http://127.0.0.1:8000 | `composer run dev` in `web/` (starts `php artisan serve`, `queue:listen`, and Vite) |
| OCR service (FastAPI, Python 3.12) | http://127.0.0.1:8001 | `uvicorn app.main:app --host 127.0.0.1 --port 8001 --workers 1` in `python/services/id-ocr` |
| Uniform Checker (FastAPI, Python 3.12) | http://127.0.0.1:8002 | `uvicorn uniform_checker_module:app --host 127.0.0.1 --port 8002` in `python/services/unif-scanning` |
| Capture worker (Python) | none (crop server on 127.0.0.1:8003) | `python capture.py` in `python/services/id-capture` |

All services run on the same PC and listen on `127.0.0.1` only.

### Pages (browser, login & permission required)

| URL | File | Who uses it |
|---|---|---|
| `/gate/guard` | `web/resources/js/pages/gate/guard.tsx` | Guard monitor (landscape): scan queue, On-Time/Late toggle, manual entry, SMS alerts |
| `/gate/screen` | `web/resources/js/pages/gate/screen.tsx` | Student-facing monitor (vertical) with live Uniform Checker stream |
| `/dashboard/admin` | `web/resources/js/pages/reports/admin.tsx` | Admin dashboard, live campus occupancy & printable reports (`/dashboard/admin/print`) |
| `/dashboard/faculty` | `web/resources/js/pages/reports/faculty.tsx` | Faculty dashboard & printable reports (`/dashboard/faculty/print`) |
| `/logs` | `web/resources/js/pages/school-logs/index.tsx` | School Logs (Daily/Weekly/Monthly filterable attendance & entry/exit logs + detail modal) |
| `/accounts` | `web/resources/js/pages/accounts/index.tsx` | User accounts, role presets & per-user permission overrides |
| `/accounts/audit-log` | `web/resources/js/pages/accounts/audit-log.tsx` | Account and permission audit log |

Shared components: `web/resources/js/components/gate/` (`log-card`, `history-modal`, `search-panel`, `attendance-toggle`, `webcam-background`).
Helpers: `web/resources/js/lib/gate-api.ts` (types and `api()`), `web/resources/js/hooks/use-poll.ts`.

### Guard endpoints (JSON, session login, prefix `/gate`)

Defined in `web/routes/gate_guard.php`.

| Method | URL | Purpose | Controller |
|---|---|---|---|
| GET | `/gate/state` | Guard screen data, polled every 500 ms | `GateStateController@guard` |
| GET | `/gate/screen-state` | Student screen data, polled every 500 ms (never includes flag reasons) | `GateStateController@screen` |
| GET | `/gate/events/{event}/id-image` | Scanned ID image, streamed from the worker's memory | `IdImageController` |
| GET | `/gate/events/{event}/history` | Today's entry/exit rows for the person on an event | `GateStateController@history` |
| GET | `/gate/people/search?q=` | Search students and staff by name or ID number | `GuardActionsController@search` |
| POST | `/gate/attendance-mode` | Toggle Guard On-Time / Late attendance mode | `GuardActionsController@attendanceMode` |
| POST | `/gate/events/manual` | Start a manual entry (lost ID) | `GuardActionsController@manual` |
| POST | `/gate/events/{event}/identify` | Attach a person to an unidentified or wrong scan | `GuardActionsController@identify` |
| POST | `/gate/events/{event}/decision` | Guard approves or denies (`approve` / `deny`) | `GuardDecisionController` |

All `/gate/*` routes are protected by `can:gate.guard_screen` (and manual/identify require `can:gate.manual_entry`).

### Station endpoints (capture worker to Laravel, prefix `/api/station`)

Defined in `web/routes/gate_station.php`. They are protected by the `X-Station-Token` header, not by login.

| Method | URL | Purpose |
|---|---|---|
| POST | `/api/station/scans?attempt=1` or `2` | Send a cropped ID image (raw `image/jpeg` body, max 1 MB). Returns `approved`, `pending`, `retry`, or `duplicate` |
| POST | `/api/station/signal` | `{"state": "card" \| "clear"}`: tells the student screen a card is in view |

### OCR service endpoints (FastAPI, `X-OCR-Token` header)

| Method | URL | Purpose |
|---|---|---|
| GET | `http://127.0.0.1:8001/health` | Is the service up? |
| POST | `http://127.0.0.1:8001/ocr` | Raw JPEG body, returns text lines, confidences, type hint and quality metrics |

Only Laravel calls this service. Images are processed in memory and discarded.

### Capture worker crop server (`X-Station-Token` header)

| Method | URL | Purpose |
|---|---|---|
| GET | `http://127.0.0.1:8003/crops/{event_id}` | ID crop held in memory for up to 10 minutes. Only Laravel calls it |

### How a scan flows

```
Camera -> capture worker --POST /api/station/scans--> Laravel --POST /ocr--> OCR service
                                                         |
                       match database, apply routing, write gate_events
                                                         |
   guard screen <-- GET /gate/state --  Laravel  -- GET /gate/screen-state --> student screen
```

### Environment variables

| Where | Name | Meaning |
|---|---|---|
| Laravel `.env` | `OCR_URL`, `OCR_TOKEN`, `OCR_TIMEOUT` | OCR service address, shared token, timeout in seconds |
| Laravel `.env` | `STATION_TOKEN` | Shared token for the capture worker |
| Laravel `.env` | `CROP_URL` | Capture worker's crop server |
| Laravel `.env` | `UNIFORM_MODE` | `unavailable` (uses Port 8002; falls back safely if offline) or `stub_compliant` (dev mock) |
| Laravel `.env` | `NOTIFY_DRIVER`, `NOTIFY_MOCK_RESULT` | SMS driver (`mock` or `semaphore`) and mock delivery outcome (`delivered` / `failed`) |
| Laravel `.env` | `SEMAPHORE_API_KEY` | API key when `NOTIFY_DRIVER=semaphore` |
| Laravel `.env` | `VITE_GATE_TOKEN` | Shared token appended to Uniform Checker MJPEG stream URLs |
| OCR service shell | `OCR_TOKEN`, `OCR_DET_MODEL`, `OCR_REC_MODEL`, `OCR_CPU_THREADS` | Token, Paddle model names, thread count |
| Capture worker shell | `STATION_TOKEN`, `LARAVEL_URL`, `CAMERA_INDEX`, `MIN_SHARPNESS` | Token, Laravel address, camera number, blur threshold |

Never commit real token values. Use `.env.example` with placeholders.

### Remaining Items / Roadmap

Exit scanning hardware trigger, registration-card OCR parsing, physical turnstile integration, and upcoming sidebar tabs (`Schedules`, `Classes`, `Uniform & Attire`, `ID Scan Rules`) marked "Coming soon".

## Uniform Checker Module (VerifiGATE)
Features to be added:
- Piercing check for male students
- Checking of ID lace
- Adding new uniform/dept. shirt (will be added when Admin side is in development)
- Improving prompts

The Uniform Checker is a privacy-first computer vision service. It uses **MediaPipe Pose** to isolate the student's body in the frame (height-agnostic) and a **CLIP** zero-shot classifier to evaluate attire against dynamic, database-driven "Anchor Prompts" (e.g., distinguishing between compliant uniforms, valid civilian attire, and inappropriate clothing). 

### Ports and processes (development)

| Process | Address | How to start |
|---|---|---|
| Uniform Checker (FastAPI, Python) | http://127.0.0.1:8002 | `uvicorn uniform_checker_module:app --host 127.0.0.1 --port 8002` |

*Note: Ensure this runs on a different port (e.g., `8002`) than the OCR service (`8001`).*

### Endpoints (FastAPI, Protected by Token)

These endpoints require a valid token passed as a URL query parameter (`?token=YOUR_TOKEN`), as standard HTTP headers cannot be attached to HTML `<img>` media streams.

| Method | URL | Purpose |
|---|---|---|
| GET | `/video_feed?token=` | An MJPEG multi-part stream of the live webcam. Pauses on a freeze frame when a full body is detected. |
| GET | `/reset_frame?token=` | Clears the active freeze frame and resumes the live camera feed. |
| GET | `/id_scanned?token=` | Evaluates the frozen crop against CLIP anchor prompts based on the student's expected attire. |

### How a uniform check flows

```text
Camera -> MediaPipe (Detects Full Body via Nose-to-Foot Ratio) -> Triggers Freeze Frame
                                                                       |
                  Streamed via MJPEG to Student/Guard React UI <-------+
                                                                       |
Student Scans ID -> Laravel triggers /id_scanned -> CLIP Inference on frozen crop
                                                                       |
               <--- Returns Compliant / Flagged / Denied string -------+
```

### Security & Environment Variables (.env Setup)

To prevent unauthorized access to the live camera feed and evaluation endpoints, the Uniform Checker is secured using a synchronized token between the React frontend and the Python backend.

**1. Generating a Secure Token:**
Never use a simple password. Generate a secure 64-character hex token by running this command in your terminal:
```bash
python -c "import secrets; print(secrets.token_hex(32))"
```

**2. Python Backend (`.env`):**
Create a `.env` file in the same directory as your Uniform Checker Python script and add the token:
```env
GATE_TOKEN=paste_your_generated_token_here
```

**3. Laravel/React Frontend (`.env`):**
Add the *exact same token* to your main Laravel `.env` file. 

```env
VITE_GATE_TOKEN=paste_your_generated_token_here
```
*Note: It is prefixed with `VITE_` so the React frontend is permitted to bundle it and append it to the `<img>` stream URL.*

*Important: Never commit real token values to version control.*