import os
from datetime import date
from pathlib import Path
import mysql.connector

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

def get_student_attire_condition(student_number):
  try:
    #connect to database
    conn = get_db_connection()
    cursor = conn.cursor(dictionary=True)

    #get today's date
    today = date.today().strftime("%Y-%m-%d")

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
      return "Unknown"

    student_id = student["id"]
    student_sex = str(student.get("sex") or "male").upper()

    # check for exemptions
    exemption_query = """
      SELECT e.date, et.name AS exemption_name
      FROM exemptions e
      JOIN exemption_types et ON e.exemption_type_id = et.id
      WHERE e.student_id = %s AND e.date = %s
    """
    cursor.execute(exemption_query, (student_id, today))
    # TODO: fix possible edge case: a student may have multiple exemptions
    exemption = cursor.fetchone()

    # if an exemption exists
    if exemption:
      print(f"Active exemption found: {exemption['exemption_name']}")
      return exemption["exemption_name"]

    # get prompt code based on student details
    level = str(student.get("level") or "").strip().lower()
    program_code = str(student.get("program_code") or "").strip().upper()

    # format into prompt code
    if level == "college" and program_code:
      return f"COLLEGE_{program_code}_{student_sex}"
    if level:
      return f"{level.upper()}_{student_sex}"

    # return default standard if nothing matches (e.g. student does not have program or level assigned yet)
    return f"Standard_{student_sex}"
       
  except mysql.connector.Error as err:
    print(f"Database error: {err}")
    return None
  finally:
    if "conn" in locals() and conn.is_connected():
      cursor.close()
      conn.close()