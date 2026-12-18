"""
MySQL attire & exemption lookup helper for the Uniform Checker (:8002).
Reads per-student exemptions (exemptions table) plus active event-wide exemptions
(events + event_exemption_types) using the same Asia/Manila window rule as web/app/Models/Event.php.
"""

import os
from datetime import datetime, timedelta, timezone
from pathlib import Path
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError
import mysql.connector

try:
    MANILA_TZ = ZoneInfo("Asia/Manila")
except ZoneInfoNotFoundError:
    MANILA_TZ = timezone(timedelta(hours=8))

try:
    from dotenv import load_dotenv
    load_dotenv()
    # Also load from web/.env if present
    web_env = Path(__file__).resolve().parents[3] / "web" / ".env"
    if web_env.exists():
        load_dotenv(web_env)
except ImportError:
    pass

def get_db_connection():
    return mysql.connector.connect(
        host=os.getenv("DB_HOST", "127.0.0.1"),
        port=int(os.getenv("DB_PORT", "3306")),
        user=os.getenv("DB_USERNAME", os.getenv("DB_USER", "root")),
        password=os.getenv("DB_PASSWORD", ""),
        database=os.getenv("DB_DATABASE", "verifigate")
    )

def get_manila_date_time(at=None):
  now = (at.astimezone(MANILA_TZ) if at and at.tzinfo else (at.replace(tzinfo=MANILA_TZ) if at else datetime.now(MANILA_TZ)))
  return now.strftime("%Y-%m-%d"), now.strftime("%H:%M:%S")

def get_active_event_exemptions(cursor, at=None):
  """
  Return allowed exemption names for the highest-priority active event in Asia/Manila.

  SYNC: web/app/Models/Event.php (scopeActive & scopePrioritizedForGate).
  Event window is event_date + start_time/end_time in Asia/Manila (NULL = open boundary).
  """
  manila_date, manila_time = get_manila_date_time(at)
  try:
    cursor.execute(
      """
      SELECT id, requires_uniform_check
      FROM events
      WHERE cancelled_at IS NULL
        AND event_date = %s
        AND (start_time IS NULL OR start_time <= %s)
        AND (end_time IS NULL OR end_time >= %s)
      ORDER BY requires_ticket DESC,
               CASE WHEN event_type = 'major' THEN 0 ELSE 1 END ASC,
               CASE WHEN start_time IS NOT NULL OR end_time IS NOT NULL THEN 0 ELSE 1 END ASC,
               id DESC
      LIMIT 1
      """,
      (manila_date, manila_time, manila_time),
    )
    event = cursor.fetchone()
    if not event or not event.get("requires_uniform_check"):
      return []

    cursor.execute(
      """
      SELECT et.name AS exemption_name
      FROM event_exemption_types eet
      JOIN exemption_types et ON et.id = eet.exemption_type_id
      WHERE eet.event_id = %s
      ORDER BY et.id ASC
      """,
      (event["id"],),
    )
    return [row["exemption_name"] for row in cursor.fetchall() if row.get("exemption_name")]
  except mysql.connector.Error:
    return []

def get_student_attire_conditions(student_number, at=None):
  try:
    #connect to database
    conn = get_db_connection()
    cursor = conn.cursor(dictionary=True)

    #get today's date in Asia/Manila to match SchoolClock
    today, _ = get_manila_date_time(at)

    # get "id" column from student no. taken from scan
    # and get student section/program details
    query_student = """
      SELECT 
        s.id,
        s.sex,
        sec.level,
        sec.year_or_grade,
        p.code AS program_code,
        p.department_id
      FROM students s
      LEFT JOIN sections sec ON s.section_id = sec.id
      LEFT JOIN programs p ON sec.program_id = p.id
      WHERE s.student_number = %s
    """
    cursor.execute(query_student, (student_number,))
    student = cursor.fetchone()

    if not student:
      # if somehow student does not exist (will be expanded for visitor here ig)
      return ["Unknown"]

    student_id = student["id"]
    student_sex = str(student.get("sex") or "male").upper()

    # check for student exemptions + active event exemptions
    exemption_query = """
      SELECT e.date, et.name AS exemption_name
      FROM exemptions e
      JOIN exemption_types et ON e.exemption_type_id = et.id
      WHERE e.student_id = %s AND e.date = %s
    """
    cursor.execute(exemption_query, (student_id, today))
    student_exemptions = [row["exemption_name"] for row in cursor.fetchall() if row.get("exemption_name")]
    event_exemptions = get_active_event_exemptions(cursor, at)

    combined = list(dict.fromkeys(student_exemptions + event_exemptions))
    if combined:
      print(f"Active exemption(s) found: {', '.join(combined)}")
      return combined

    # get prompt code based on student details
    level = str(student.get("level") or "").strip().lower()
    program_code = str(student.get("program_code") or "").strip().upper()

    # format into prompt code
    if level == "college" and program_code:
      return [f"COLLEGE_{program_code}_{student_sex}"]
    if level:
      return [f"{level.upper()}_{student_sex}"]

    # return default standard if nothing matches (e.g. student does not have program or level assigned yet)
    return [f"Standard_{student_sex}"]

  except mysql.connector.Error as err:
    print(f"Database error: {err}")
    return []
  finally:
    if "conn" in locals() and conn.is_connected():
      cursor.close()
      conn.close()

def get_student_attire_condition(student_number):
  conditions = get_student_attire_conditions(student_number)
  if not conditions:
    return None
  if "Unknown" in conditions:
    return "Unknown"
  for preferred in conditions:
    if preferred.lower() == "civilian":
      return preferred
  return conditions[0]