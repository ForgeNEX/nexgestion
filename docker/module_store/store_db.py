from __future__ import annotations

import importlib
import json
import os
from dataclasses import dataclass
from typing import Any

try:
    import pymysql
    from pymysql.cursors import DictCursor
except ImportError:  # pragma: no cover
    pymysql = None
    DictCursor = None


@dataclass(frozen=True)
class StoreDBConfig:
    host: str
    port: int
    name: str
    user: str
    password: str


def ensure_pymysql():
    global pymysql, DictCursor
    if pymysql is not None and DictCursor is not None:
        return pymysql, DictCursor
    pymysql = importlib.import_module("pymysql")
    cursors = importlib.import_module("pymysql.cursors")
    DictCursor = getattr(cursors, "DictCursor")
    return pymysql, DictCursor


def load_config() -> StoreDBConfig:
    return StoreDBConfig(
        host=(os.environ.get("STORE_DB_HOST", "127.0.0.1") or "127.0.0.1").strip(),
        port=int((os.environ.get("STORE_DB_PORT", "3307") or "3307").strip() or "3307"),
        name=(os.environ.get("STORE_DB_NAME", "nexgestion_module_store") or "nexgestion_module_store").strip(),
        user=(os.environ.get("STORE_DB_USER", "") or "").strip(),
        password=(os.environ.get("STORE_DB_PASS", "") or "").strip(),
    )


def connect(config: StoreDBConfig | None = None):
    cfg = config or load_config()
    if cfg.user == "" or cfg.name == "":
        raise RuntimeError("STORE_DB_USER y STORE_DB_NAME son obligatorios.")
    mysql_mod, dict_cursor = ensure_pymysql()
    return mysql_mod.connect(
        host=cfg.host,
        port=cfg.port,
        user=cfg.user,
        password=cfg.password,
        database=cfg.name,
        charset="utf8mb4",
        autocommit=False,
        cursorclass=dict_cursor,
        connect_timeout=10,
        read_timeout=30,
        write_timeout=30,
    )


def ensure_schema() -> None:
    conn = connect()
    try:
        with conn.cursor() as cursor:
            for statement in _schema_statements():
                cursor.execute(statement)
        conn.commit()
    finally:
        conn.close()


def ensure_root_admin(email: str, password_hash: str, name: str = "Admin Store") -> None:
    if email.strip() == "" or password_hash.strip() == "":
        return
    conn = connect()
    try:
        with conn.cursor() as cursor:
            cursor.execute(
                "SELECT user_id FROM store_users WHERE system_admin = 1 ORDER BY created_at ASC LIMIT 1"
            )
            existing = cursor.fetchone()
            if existing:
                conn.commit()
                return
            payload = {
                "id": _token(16),
                "name": name,
                "email": email.strip().lower(),
                "password_hash": password_hash,
                "role": "admin",
                "group": "admin",
                "status": "active",
                "system_admin": True,
                "created_at": _now_ts(),
            }
            _insert_user_row(cursor, payload, 0)
        conn.commit()
    finally:
        conn.close()


def load_catalog_state() -> dict[str, Any]:
    modules = _load_payload_rows("store_modules", "display_order", "payload")
    categories = load_categories_state()["categories"]
    return {"modules": modules, "categories": categories}


def save_catalog_state(data: dict[str, Any]) -> None:
    modules = data.get("modules", [])
    if not isinstance(modules, list):
        modules = []
    conn = connect()
    try:
        with conn.cursor() as cursor:
            cursor.execute("DELETE FROM store_modules")
            for index, row in enumerate(modules):
                if not isinstance(row, dict):
                    continue
                _insert_module_row(cursor, row, index)
        conn.commit()
    finally:
        conn.close()
    if "categories" in data:
        save_categories_state({"categories": data.get("categories", [])})


def load_users_state() -> dict[str, Any]:
    return {"users": _load_payload_rows("store_users", "display_order", "payload")}


def save_users_state(data: dict[str, Any]) -> None:
    users = data.get("users", [])
    if not isinstance(users, list):
        users = []
    conn = connect()
    try:
        with conn.cursor() as cursor:
            cursor.execute("DELETE FROM store_users")
            for index, row in enumerate(users):
                if not isinstance(row, dict):
                    continue
                _insert_user_row(cursor, row, index)
        conn.commit()
    finally:
        conn.close()


def load_submissions_state() -> dict[str, Any]:
    return {"submissions": _load_payload_rows("store_submissions", "display_order", "payload")}


def save_submissions_state(data: dict[str, Any]) -> None:
    submissions = data.get("submissions", [])
    if not isinstance(submissions, list):
        submissions = []
    conn = connect()
    try:
        with conn.cursor() as cursor:
            cursor.execute("DELETE FROM store_submissions")
            for index, row in enumerate(submissions):
                if not isinstance(row, dict):
                    continue
                _insert_submission_row(cursor, row, index)
        conn.commit()
    finally:
        conn.close()


def load_licenses_state() -> dict[str, Any]:
    return {"licenses": _load_payload_rows("store_licenses", "display_order", "payload")}


def save_licenses_state(data: dict[str, Any]) -> None:
    licenses = data.get("licenses", [])
    if not isinstance(licenses, list):
        licenses = []
    conn = connect()
    try:
        with conn.cursor() as cursor:
            cursor.execute("DELETE FROM store_licenses")
            for index, row in enumerate(licenses):
                if not isinstance(row, dict):
                    continue
                _insert_license_row(cursor, row, index)
        conn.commit()
    finally:
        conn.close()


def load_registrations_state() -> dict[str, Any]:
    return {"crms": _load_payload_rows("store_registrations", "updated_at", "payload")}


def save_registrations_state(data: dict[str, Any]) -> None:
    rows = data.get("crms", [])
    if not isinstance(rows, list):
        rows = []
    conn = connect()
    try:
        with conn.cursor() as cursor:
            cursor.execute("DELETE FROM store_registrations")
            for row in rows:
                if not isinstance(row, dict):
                    continue
                _insert_registration_row(cursor, row)
        conn.commit()
    finally:
        conn.close()


def load_categories_state() -> dict[str, Any]:
    return {"categories": _load_payload_rows("store_categories", "display_order", "payload")}


def save_categories_state(data: dict[str, Any]) -> None:
    rows = data.get("categories", [])
    if not isinstance(rows, list):
        rows = []
    conn = connect()
    try:
        with conn.cursor() as cursor:
            cursor.execute("DELETE FROM store_categories")
            for index, row in enumerate(rows):
                if not isinstance(row, dict):
                    continue
                _insert_category_row(cursor, row, index)
        conn.commit()
    finally:
        conn.close()


def _load_payload_rows(table: str, order_column: str, payload_column: str) -> list[dict[str, Any]]:
    conn = connect()
    try:
        with conn.cursor() as cursor:
            cursor.execute(f"SELECT {payload_column} FROM {table} ORDER BY {order_column} ASC")
            rows = cursor.fetchall() or []
        conn.commit()
    finally:
        conn.close()
    out: list[dict[str, Any]] = []
    for row in rows:
        try:
            payload = json.loads(str(row.get(payload_column) or "{}"))
        except Exception:
            payload = {}
        if isinstance(payload, dict):
            out.append(payload)
    return out


def _insert_user_row(cursor: Any, row: dict[str, Any], index: int) -> None:
    payload = json.dumps(row, ensure_ascii=False)
    email = str(row.get("email", "")).strip().lower()
    cursor.execute(
        """
        INSERT INTO store_users (
            user_id, email, display_name, role, group_name, status, system_admin,
            created_at, display_order, payload
        ) VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
        """,
        (
            str(row.get("id", "")).strip() or _token(16),
            email,
            str(row.get("name", "")).strip(),
            str(row.get("role", "client")).strip().lower(),
            str(row.get("group", "")).strip().lower(),
            str(row.get("status", "active")).strip().lower(),
            1 if bool(row.get("system_admin")) else 0,
            int(row.get("created_at", _now_ts()) or _now_ts()),
            index,
            payload,
        ),
    )


def _insert_category_row(cursor: Any, row: dict[str, Any], index: int) -> None:
    payload = json.dumps(row, ensure_ascii=False)
    cursor.execute(
        """
        INSERT INTO store_categories (
            category_type, slug, display_name, display_order, payload
        ) VALUES (%s, %s, %s, %s, %s)
        """,
        (
            str(row.get("type", "")).strip().lower(),
            str(row.get("slug", "")).strip().lower(),
            str(row.get("name", "")).strip(),
            index,
            payload,
        ),
    )


def _insert_module_row(cursor: Any, row: dict[str, Any], index: int) -> None:
    payload = json.dumps(row, ensure_ascii=False)
    cursor.execute(
        """
        INSERT INTO store_modules (
            slug, module_type, display_name, status, category_slug, developer_email,
            price_type, price_amount, currency, updated_at, display_order, payload
        ) VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
        """,
        (
            str(row.get("slug", "")).strip().lower(),
            str(row.get("type", "plugin")).strip().lower(),
            str(row.get("name", "")).strip(),
            str(row.get("status", "published")).strip().lower(),
            str(row.get("category_slug", "")).strip().lower(),
            str(row.get("developer_email", "")).strip().lower(),
            str(row.get("price_type", "free")).strip().lower(),
            str(row.get("price_amount", "0")).strip(),
            str(row.get("currency", "EUR")).strip().upper(),
            int(_extract_updated_at(row) or _now_ts()),
            index,
            payload,
        ),
    )


def _insert_submission_row(cursor: Any, row: dict[str, Any], index: int) -> None:
    payload = json.dumps(row, ensure_ascii=False)
    cursor.execute(
        """
        INSERT INTO store_submissions (
            submission_id, slug, module_type, status, owner_email, owner_name,
            created_at, display_order, payload
        ) VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s)
        """,
        (
            str(row.get("id", "")).strip() or _token(16),
            str(row.get("slug", "")).strip().lower(),
            str(row.get("type", "plugin")).strip().lower(),
            str(row.get("status", "pending")).strip().lower(),
            str(row.get("owner_email", "")).strip().lower(),
            str(row.get("owner_name", "")).strip(),
            int(row.get("created_at", _now_ts()) or _now_ts()),
            index,
            payload,
        ),
    )


def _insert_license_row(cursor: Any, row: dict[str, Any], index: int) -> None:
    payload = json.dumps(row, ensure_ascii=False)
    cursor.execute(
        """
        INSERT INTO store_licenses (
            slug, crm_id, email, source, created_at, display_order, payload
        ) VALUES (%s, %s, %s, %s, %s, %s, %s)
        """,
        (
            str(row.get("slug", "")).strip().lower(),
            str(row.get("crm_id", "")).strip().lower(),
            str(row.get("email", "")).strip().lower(),
            str(row.get("source", "")).strip(),
            int(row.get("created_at", _now_ts()) or _now_ts()),
            index,
            payload,
        ),
    )


def _insert_registration_row(cursor: Any, row: dict[str, Any]) -> None:
    payload = json.dumps(row, ensure_ascii=False)
    cursor.execute(
        """
        INSERT INTO store_registrations (
            crm_id, tenant_slug, tenant_domain, admin_email, updated_at, payload
        ) VALUES (%s, %s, %s, %s, %s, %s)
        """,
        (
            str(row.get("crm_id", "")).strip().lower(),
            str(row.get("tenant_slug", "")).strip().lower(),
            str(row.get("tenant_domain", "")).strip().lower(),
            str(row.get("admin_email", "")).strip().lower(),
            int(row.get("updated_at", _now_ts()) or _now_ts()),
            payload,
        ),
    )


def _extract_updated_at(row: dict[str, Any]) -> int:
    versions = row.get("versions", [])
    if isinstance(versions, list):
        for item in versions:
            if isinstance(item, dict) and str(item.get("published_at", "")).strip().isdigit():
                return int(item["published_at"])
    raw = row.get("updated_at") or row.get("created_at")
    try:
        return int(raw)
    except Exception:
        return _now_ts()


def _schema_statements() -> list[str]:
    return [
        """
        CREATE TABLE IF NOT EXISTS store_users (
            user_id VARCHAR(64) NOT NULL PRIMARY KEY,
            email VARCHAR(190) NOT NULL,
            display_name VARCHAR(190) NOT NULL DEFAULT '',
            role VARCHAR(32) NOT NULL DEFAULT 'client',
            group_name VARCHAR(64) NOT NULL DEFAULT 'client',
            status VARCHAR(32) NOT NULL DEFAULT 'active',
            system_admin TINYINT(1) NOT NULL DEFAULT 0,
            created_at BIGINT NOT NULL DEFAULT 0,
            display_order INT NOT NULL DEFAULT 0,
            payload LONGTEXT NOT NULL,
            UNIQUE KEY uniq_store_users_email (email),
            KEY idx_store_users_role (role),
            KEY idx_store_users_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS store_categories (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            category_type VARCHAR(32) NOT NULL,
            slug VARCHAR(64) NOT NULL,
            display_name VARCHAR(190) NOT NULL DEFAULT '',
            display_order INT NOT NULL DEFAULT 0,
            payload LONGTEXT NOT NULL,
            UNIQUE KEY uniq_store_categories (category_type, slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS store_modules (
            slug VARCHAR(64) NOT NULL PRIMARY KEY,
            module_type VARCHAR(32) NOT NULL DEFAULT 'plugin',
            display_name VARCHAR(190) NOT NULL DEFAULT '',
            status VARCHAR(32) NOT NULL DEFAULT 'published',
            category_slug VARCHAR(64) NOT NULL DEFAULT '',
            developer_email VARCHAR(190) NOT NULL DEFAULT '',
            price_type VARCHAR(32) NOT NULL DEFAULT 'free',
            price_amount VARCHAR(32) NOT NULL DEFAULT '0',
            currency VARCHAR(16) NOT NULL DEFAULT 'EUR',
            updated_at BIGINT NOT NULL DEFAULT 0,
            display_order INT NOT NULL DEFAULT 0,
            payload LONGTEXT NOT NULL,
            KEY idx_store_modules_type_status (module_type, status),
            KEY idx_store_modules_category_slug (category_slug),
            KEY idx_store_modules_developer_email (developer_email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS store_submissions (
            submission_id VARCHAR(64) NOT NULL PRIMARY KEY,
            slug VARCHAR(64) NOT NULL DEFAULT '',
            module_type VARCHAR(32) NOT NULL DEFAULT 'plugin',
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            owner_email VARCHAR(190) NOT NULL DEFAULT '',
            owner_name VARCHAR(190) NOT NULL DEFAULT '',
            created_at BIGINT NOT NULL DEFAULT 0,
            display_order INT NOT NULL DEFAULT 0,
            payload LONGTEXT NOT NULL,
            KEY idx_store_submissions_status (status),
            KEY idx_store_submissions_owner_email (owner_email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS store_licenses (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(64) NOT NULL DEFAULT '',
            crm_id VARCHAR(190) NOT NULL DEFAULT '',
            email VARCHAR(190) NOT NULL DEFAULT '',
            source VARCHAR(64) NOT NULL DEFAULT '',
            created_at BIGINT NOT NULL DEFAULT 0,
            display_order INT NOT NULL DEFAULT 0,
            payload LONGTEXT NOT NULL,
            KEY idx_store_licenses_slug (slug),
            KEY idx_store_licenses_crm (crm_id),
            KEY idx_store_licenses_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS store_registrations (
            crm_id VARCHAR(190) NOT NULL PRIMARY KEY,
            tenant_slug VARCHAR(190) NOT NULL DEFAULT '',
            tenant_domain VARCHAR(255) NOT NULL DEFAULT '',
            admin_email VARCHAR(190) NOT NULL DEFAULT '',
            updated_at BIGINT NOT NULL DEFAULT 0,
            payload LONGTEXT NOT NULL,
            KEY idx_store_registrations_admin_email (admin_email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
    ]


def _token(length: int) -> str:
    import secrets

    return secrets.token_hex(length // 2)


def _now_ts() -> int:
    import time

    return int(time.time())
