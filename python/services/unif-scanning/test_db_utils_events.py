from datetime import datetime, timezone
import sys
import types
import unittest
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))

if "mysql" not in sys.modules:
    mysql_mod = types.ModuleType("mysql")
    connector_mod = types.ModuleType("mysql.connector")

    class _DummyError(Exception):
        pass

    connector_mod.Error = _DummyError
    connector_mod.connect = lambda **kwargs: None
    mysql_mod.connector = connector_mod
    sys.modules["mysql"] = mysql_mod
    sys.modules["mysql.connector"] = connector_mod

import db_utils


class FakeCursor:
    def __init__(self, student_row=None, student_exemptions=None, active_event=None, event_exemptions=None):
        self.student_row = student_row
        self.student_exemptions = student_exemptions or []
        self.active_event = active_event
        self.event_exemptions = event_exemptions or []
        self._result_one = None
        self._result_all = []
        self.queries = []

    def execute(self, sql, params=()):
        self.queries.append((sql.strip(), params))
        if "FROM students" in sql:
            self._result_one = self.student_row
        elif "FROM exemptions" in sql:
            self._result_all = self.student_exemptions
        elif "FROM events" in sql:
            self._result_one = self.active_event
        elif "FROM event_exemption_types" in sql:
            self._result_all = self.event_exemptions

    def fetchone(self):
        return self._result_one

    def fetchall(self):
        return self._result_all

    def close(self):
        pass


class FakeConnection:
    def __init__(self, cursor):
        self._cursor = cursor

    def cursor(self, dictionary=True):
        return self._cursor

    def is_connected(self):
        return True

    def close(self):
        pass


class DbUtilsEventTests(unittest.TestCase):
    def test_manila_date_conversion_matches_school_clock(self):
        # 2026-12-11 16:30:00 UTC is 2026-12-12 00:30:00 in Asia/Manila
        utc_dt = datetime(2026, 12, 11, 16, 30, 0, tzinfo=timezone.utc)
        date_str, time_str = db_utils.get_manila_date_time(utc_dt)
        self.assertEqual(date_str, "2026-12-12")
        self.assertEqual(time_str, "00:30:00")

    def test_student_and_event_exemptions_merge_without_duplicates(self):
        cur = FakeCursor(
            student_row={"id": 5, "sex": "female", "level": "college", "program_code": "BSIT"},
            student_exemptions=[{"exemption_name": "Department Shirt"}],
            active_event={"id": 9, "requires_uniform_check": 1},
            event_exemptions=[{"exemption_name": "Department Shirt"}, {"exemption_name": "Civilian"}],
        )
        with patch.object(db_utils, "get_db_connection", return_value=FakeConnection(cur)):
            conditions = db_utils.get_student_attire_conditions("C24-9002")
            self.assertEqual(conditions, ["Department Shirt", "Civilian"])
            # Backward-compatible string helper prioritizes Civilian
            self.assertEqual(db_utils.get_student_attire_condition("C24-9002"), "Civilian")

    def test_active_event_skips_exemptions_when_uniform_check_disabled(self):
        cur = FakeCursor(active_event={"id": 10, "requires_uniform_check": 0})
        names = db_utils.get_active_event_exemptions(cur)
        self.assertEqual(names, [])


if __name__ == "__main__":
    unittest.main()
