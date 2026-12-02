from __future__ import annotations

import unittest
from datetime import datetime, timedelta, timezone
from unittest.mock import patch

from app import (
    control_plane_password_reset_consume,
    control_plane_password_reset_request,
    control_plane_password_reset_token,
    control_plane_password_reset_url,
    password_reset_email_html,
)


class _Cursor:
    def __init__(self, row=None, rowcount: int = 0) -> None:
        self.row = row
        self.rowcount = rowcount

    def fetchone(self):
        return self.row


class _Connection:
    def __init__(self, row=None) -> None:
        self.row = row
        self.queries = []
        self.began = False
        self.committed = False

    def execute(self, query, params=()):
        self.queries.append((query, tuple(params)))
        if query.lstrip().upper().startswith("SELECT"):
            return _Cursor(self.row)
        return _Cursor(rowcount=1)

    def begin(self):
        self.began = True

    def commit(self):
        self.committed = True

    def rollback(self):
        pass

    def close(self):
        pass


class PasswordResetTests(unittest.TestCase):
    def test_reset_url_encodes_token(self) -> None:
        with patch.dict("os.environ", {"CP_DOMAIN": "panel.test"}, clear=False):
            self.assertEqual(
                "https://panel.test/reset-password?token=abc%2B123",
                control_plane_password_reset_url("abc+123"),
            )

    def test_unknown_account_returns_generic_success(self) -> None:
        conn = _Connection(row=None)
        with patch("app.db", return_value=conn):
            result = control_plane_password_reset_request("unknown@example.com")
        self.assertEqual({"ok": True, "sent": False}, result)

    def test_request_creates_single_use_token_and_sends_email(self) -> None:
        lookup = _Connection(row={"id": 7, "email": "admin@example.com"})
        insert = _Connection()
        with patch("app.db", side_effect=[lookup, insert]), patch(
            "app.smtp_send_from_tools", return_value=(True, "ok")
        ) as send:
            result = control_plane_password_reset_request("ADMIN@example.com")
        self.assertEqual({"ok": True, "sent": True}, result)
        self.assertTrue(insert.began)
        self.assertTrue(insert.committed)
        self.assertEqual(2, len(insert.queries))
        self.assertEqual("admin@example.com", send.call_args.args[0])

    def test_expired_token_is_rejected(self) -> None:
        expired = (datetime.now(timezone.utc).replace(tzinfo=None) - timedelta(minutes=1)).strftime("%Y-%m-%d %H:%M:%S")
        conn = _Connection(row={"id": 1, "user_id": 7, "email": "admin@example.com", "expires_at": expired, "used_at": None})
        with patch("app.db", return_value=conn):
            self.assertIsNone(control_plane_password_reset_token("token"))

    def test_valid_token_changes_password_and_is_committed(self) -> None:
        expires = (datetime.now(timezone.utc).replace(tzinfo=None) + timedelta(minutes=30)).strftime("%Y-%m-%d %H:%M:%S")
        token_row = {"id": 1, "user_id": 7, "email": "admin@example.com", "expires_at": expires, "used_at": None}
        lookup = _Connection(row=token_row)
        consume = _Connection(row=token_row)
        with patch("app.db", side_effect=[lookup, consume]):
            result = control_plane_password_reset_consume("token", "new-password")
        self.assertTrue(result["ok"])
        self.assertTrue(consume.began)
        self.assertTrue(consume.committed)

    def test_email_escapes_account_data(self) -> None:
        html = password_reset_email_html(
            reset_url="https://panel.test/reset-password?token=abc%2B123",
            email="a<b>@example.com",
        )
        self.assertIn("a&lt;b&gt;@example.com", html)
        self.assertNotIn("<b>", html)


if __name__ == "__main__":
    unittest.main()
