from __future__ import annotations

import unittest
from datetime import datetime, timedelta

from app import past_due_grace_ends_at, retention_notification_type, retention_policy_for_fiscal_activity


class RetentionPolicyTests(unittest.TestCase):
    def test_fiscal_activity_uses_ninety_day_policy(self) -> None:
        policy, days = retention_policy_for_fiscal_activity(True)
        self.assertEqual("fiscal", policy)
        self.assertEqual(90, days)

    def test_standard_activity_uses_thirty_day_policy(self) -> None:
        policy, days = retention_policy_for_fiscal_activity(False)
        self.assertEqual("standard", policy)
        self.assertEqual(30, days)

    def test_weekly_notification_key_is_stable_during_same_week(self) -> None:
        now = datetime(2026, 7, 21, 9, 0, 0)
        end = now + timedelta(days=88)
        self.assertEqual(retention_notification_type(end, now), retention_notification_type(end, now + timedelta(days=3)))

    def test_past_due_grace_uses_configured_days(self) -> None:
        start = datetime(2026, 7, 1, 10, 0, 0)
        self.assertEqual(datetime(2026, 7, 8, 10, 0, 0), past_due_grace_ends_at(start))


if __name__ == "__main__":
    unittest.main()
