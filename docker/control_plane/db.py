from __future__ import annotations

import importlib
import os
import secrets
from dataclasses import dataclass
from typing import Any, Iterable

try:
    import pymysql
    from pymysql.cursors import DictCursor
except ImportError:  # pragma: no cover - dependency may be missing before bootstrap
    pymysql = None
    DictCursor = None


def ensure_pymysql():
    global pymysql, DictCursor
    if pymysql is not None and DictCursor is not None:
        return pymysql, DictCursor
    try:
        pymysql = importlib.import_module("pymysql")
        cursors = importlib.import_module("pymysql.cursors")
        DictCursor = getattr(cursors, "DictCursor")
        return pymysql, DictCursor
    except Exception as exc:
        raise RuntimeError(
            "Falta dependencia pymysql. Instala requirements del control_plane. "
            f"Detalle import: {exc}"
        ) from exc


@dataclass(frozen=True)
class DBConfig:
    host: str
    port: int
    name: str
    user: str
    password: str


class RowAdapter(dict):
    def __init__(self, mapping: dict[str, Any], ordered: list[Any]) -> None:
        super().__init__(mapping)
        self._ordered = ordered

    def __getitem__(self, key: Any) -> Any:
        if isinstance(key, int):
            return self._ordered[key]
        return super().__getitem__(key)


class CursorWrapper:
    def __init__(self, cursor: Any) -> None:
        self.cursor = cursor

    @property
    def lastrowid(self) -> int:
        return int(getattr(self.cursor, "lastrowid", 0) or 0)

    @property
    def rowcount(self) -> int:
        return int(getattr(self.cursor, "rowcount", 0) or 0)

    def fetchone(self) -> RowAdapter | None:
        row = self.cursor.fetchone()
        return adapt_row(row)

    def fetchall(self) -> list[RowAdapter]:
        rows = self.cursor.fetchall() or []
        out: list[RowAdapter] = []
        for row in rows:
            adapted = adapt_row(row)
            if adapted is not None:
                out.append(adapted)
        return out


class ConnectionWrapper:
    def __init__(self, raw: Any) -> None:
        self.driver = "mysql"
        self.raw = raw

    def execute(self, query: str, params: Iterable[Any] | None = None) -> CursorWrapper:
        cursor = self.raw.cursor()
        cursor.execute(_translate_mysql_placeholders(query), tuple(params or ()))
        return CursorWrapper(cursor)

    def commit(self) -> None:
        self.raw.commit()

    def rollback(self) -> None:
        self.raw.rollback()

    def begin(self) -> None:
        self.raw.begin()

    def close(self) -> None:
        self.raw.close()


def adapt_row(row: Any) -> RowAdapter | None:
    if row is None:
        return None
    if isinstance(row, RowAdapter):
        return row
    if isinstance(row, dict):
        return RowAdapter(dict(row), list(row.values()))
    if hasattr(row, "keys"):
        keys = list(row.keys())
        mapping = {str(key): row[key] for key in keys}
        ordered = [row[idx] for idx in range(len(row))]
        return RowAdapter(mapping, ordered)
    if isinstance(row, (list, tuple)):
        ordered = list(row)
        return RowAdapter({}, ordered)
    return RowAdapter({}, [row])


def load_config() -> DBConfig:
    driver = str(os.environ.get("CP_DB_DRIVER", "mysql") or "mysql").strip().lower()
    if driver not in {"", "mysql"}:
        raise RuntimeError("Control Plane solo soporta MySQL. Ajusta CP_DB_DRIVER=mysql o elimina esa variable.")

    return DBConfig(
        host=str(os.environ.get("CP_DB_HOST", "127.0.0.1") or "127.0.0.1").strip(),
        port=int(str(os.environ.get("CP_DB_PORT", "3307") or "3307").strip() or "3307"),
        name=str(os.environ.get("CP_DB_NAME", "nexgestion_control_plane") or "nexgestion_control_plane").strip(),
        user=str(os.environ.get("CP_DB_USER", "") or "").strip(),
        password=str(os.environ.get("CP_DB_PASS", "") or "").strip(),
    )


def connect(target: DBConfig | None = None) -> ConnectionWrapper:
    return connect_mysql(target or load_config())


def connect_mysql(config: DBConfig) -> ConnectionWrapper:
    mysql_mod, dict_cursor = ensure_pymysql()
    if config.user == "" or config.name == "":
        raise RuntimeError("CP_DB_USER y CP_DB_NAME son obligatorios para el control_plane MySQL.")
    conn = mysql_mod.connect(
        host=config.host,
        port=config.port,
        user=config.user,
        password=config.password,
        database=config.name,
        charset="utf8mb4",
        autocommit=True,
        cursorclass=dict_cursor,
        connect_timeout=10,
        read_timeout=30,
        write_timeout=30,
    )
    return ConnectionWrapper(conn)


def provision_mysql_database(
    *,
    host: str,
    port: int,
    root_password: str,
    database_name: str,
    app_user: str,
    app_password: str,
    reset_existing: bool = True,
) -> DBConfig:
    mysql_mod, _ = ensure_pymysql()
    if database_name.strip() == "":
        raise RuntimeError("El nombre de base de datos MySQL es obligatorio.")
    if app_user.strip() == "":
        raise RuntimeError("El usuario de aplicacion MySQL es obligatorio.")
    if app_password.strip() == "":
        raise RuntimeError("La password de aplicacion MySQL es obligatoria.")

    conn = mysql_mod.connect(
        host=host,
        port=port,
        user="root",
        password=root_password,
        charset="utf8mb4",
        autocommit=True,
        connect_timeout=10,
        read_timeout=30,
        write_timeout=30,
    )
    try:
        with conn.cursor() as cursor:
            if reset_existing:
                cursor.execute(f"DROP DATABASE IF EXISTS `{database_name}`")
                cursor.execute(f"DROP USER IF EXISTS '{sql_escape(app_user)}'@'%'")
                cursor.execute(f"DROP USER IF EXISTS '{sql_escape(app_user)}'@'localhost'")
            cursor.execute(
                f"CREATE DATABASE IF NOT EXISTS `{database_name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
            )
            cursor.execute(
                f"CREATE USER IF NOT EXISTS '{sql_escape(app_user)}'@'%' IDENTIFIED BY '{sql_escape(app_password)}'"
            )
            cursor.execute(
                f"ALTER USER '{sql_escape(app_user)}'@'%' IDENTIFIED BY '{sql_escape(app_password)}'"
            )
            cursor.execute(
                f"GRANT ALL PRIVILEGES ON `{database_name}`.* TO '{sql_escape(app_user)}'@'%'"
            )
            cursor.execute("FLUSH PRIVILEGES")
    finally:
        conn.close()

    return DBConfig(
        host=host,
        port=port,
        name=database_name,
        user=app_user,
        password=app_password,
    )


def generate_mysql_password(length: int = 32) -> str:
    token = secrets.token_urlsafe(length)
    return token[:length]


def sql_escape(value: str) -> str:
    return value.replace("\\", "\\\\").replace("'", "\\'")


def init_schema(conn: ConnectionWrapper) -> None:
    statements = [
        """
        CREATE TABLE IF NOT EXISTS users (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(190) NOT NULL,
            password_hash TEXT NOT NULL,
            role VARCHAR(20) NOT NULL,
            partner_id BIGINT UNSIGNED NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            last_login_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_users_email (email),
            KEY idx_users_partner_id (partner_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS partners (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(190) NOT NULL,
            contact_email VARCHAR(190) NOT NULL,
            contact_name VARCHAR(190) NULL,
            mobile_phone VARCHAR(60) NULL,
            tier VARCHAR(20) NOT NULL DEFAULT 'bronze',
            parent_partner_id BIGINT UNSIGNED NULL,
            is_channel_active TINYINT(1) NOT NULL DEFAULT 1,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_partners_contact_email (contact_email),
            KEY idx_partners_parent_partner_id (parent_partner_id),
            KEY idx_partners_tier (tier)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS tenant_requests (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            partner_id BIGINT UNSIGNED NOT NULL,
            slug VARCHAR(190) NOT NULL,
            domain VARCHAR(255) NOT NULL,
            tenant_port VARCHAR(20) NOT NULL DEFAULT '8180',
            admin_name VARCHAR(190) NOT NULL,
            admin_email VARCHAR(190) NOT NULL,
            admin_password TEXT NULL,
            mariadb_container VARCHAR(190) NOT NULL DEFAULT 'nexgestion_mariadb',
            mariadb_root_password TEXT NULL,
            db_name VARCHAR(190) NULL,
            db_user VARCHAR(190) NULL,
            db_pass TEXT NULL,
            notify_email_to VARCHAR(190) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            provision_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            approval_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            notes TEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_tenant_requests_partner_id (partner_id),
            KEY idx_tenant_requests_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS tenants (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            partner_id BIGINT UNSIGNED NOT NULL,
            slug VARCHAR(190) NOT NULL,
            domain VARCHAR(255) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            request_id BIGINT UNSIGNED NULL,
            approval_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            billing_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            billing_started_at DATETIME NULL,
            next_payment_due_at DATETIME NULL,
            notes TEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_tenants_slug (slug),
            KEY idx_tenants_partner_id (partner_id),
            KEY idx_tenants_request_id (request_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS google_login_states (
            state_token VARCHAR(190) NOT NULL PRIMARY KEY,
            code_verifier VARCHAR(255) NOT NULL,
            tenant_slug VARCHAR(190) NOT NULL,
            audience VARCHAR(20) NOT NULL,
            return_url VARCHAR(500) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_google_login_states_expiry (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS google_login_grants (
            grant_token VARCHAR(190) NOT NULL PRIMARY KEY,
            tenant_slug VARCHAR(190) NOT NULL,
            audience VARCHAR(20) NOT NULL,
            google_subject VARCHAR(255) NOT NULL,
            email VARCHAR(190) NOT NULL,
            email_verified TINYINT(1) NOT NULL DEFAULT 0,
            display_name VARCHAR(255) NULL,
            expires_at DATETIME NOT NULL,
            redeemed_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_google_login_grants_expiry (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS google_control_login_states (
            state_token VARCHAR(190) NOT NULL PRIMARY KEY,
            code_verifier VARCHAR(255) NOT NULL,
            purpose VARCHAR(30) NOT NULL,
            user_id BIGINT UNSIGNED NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_google_control_login_states_expiry (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS google_control_registration_claims (
            claim_token VARCHAR(190) NOT NULL PRIMARY KEY,
            google_subject VARCHAR(255) NOT NULL,
            email VARCHAR(190) NOT NULL,
            display_name VARCHAR(255) NULL,
            expires_at DATETIME NOT NULL,
            consumed_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_google_control_registration_subject (google_subject),
            KEY idx_google_control_registration_expiry (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS control_plane_external_identities (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            provider VARCHAR(40) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            email_snapshot VARCHAR(190) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_control_plane_external_identity (provider, subject),
            KEY idx_control_plane_external_identity_user (user_id),
            CONSTRAINT fk_control_plane_external_identity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS audit_log (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            actor_user_id BIGINT UNSIGNED NULL,
            actor_email VARCHAR(190) NULL,
            action VARCHAR(120) NOT NULL,
            target_type VARCHAR(80) NOT NULL,
            target_id VARCHAR(190) NULL,
            target_label VARCHAR(255) NULL,
            detail TEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_audit_log_actor_user_id (actor_user_id),
            KEY idx_audit_log_action (action),
            KEY idx_audit_log_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS background_jobs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            owner_user_id BIGINT UNSIGNED NULL,
            owner_role VARCHAR(40) NOT NULL DEFAULT 'partner',
            partner_id BIGINT UNSIGNED NULL,
            request_id BIGINT UNSIGNED NULL,
            job_type VARCHAR(80) NOT NULL,
            target_slug VARCHAR(190) NULL,
            target_label VARCHAR(255) NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'queued',
            progress_label VARCHAR(190) NULL,
            payload_json LONGTEXT NULL,
            result_detail LONGTEXT NULL,
            error_detail LONGTEXT NULL,
            worker_id VARCHAR(120) NULL,
            started_at DATETIME NULL,
            finished_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_background_jobs_status_id (status, id),
            KEY idx_background_jobs_owner_user_id (owner_user_id),
            KEY idx_background_jobs_partner_id (partner_id),
            KEY idx_background_jobs_request_id (request_id),
            KEY idx_background_jobs_target_slug (target_slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS demo_tenants (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            slot_slug VARCHAR(64) NOT NULL,
            tenant_slug VARCHAR(64) NOT NULL,
            tenant_domain VARCHAR(255) NOT NULL,
            tenant_port VARCHAR(20) NOT NULL,
            owner_user_id BIGINT UNSIGNED NOT NULL,
            owner_role VARCHAR(40) NOT NULL,
            partner_id BIGINT UNSIGNED NULL,
            admin_email VARCHAR(190) NOT NULL,
            admin_password VARCHAR(255) NULL,
            admin_password_encrypted TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME NOT NULL,
            purged_at DATETIME NULL,
            last_error TEXT NULL,
            KEY idx_demo_tenants_slot_slug (slot_slug),
            KEY idx_demo_tenants_tenant_slug (tenant_slug),
            KEY idx_demo_tenants_owner_user_id (owner_user_id),
            KEY idx_demo_tenants_partner_id (partner_id),
            KEY idx_demo_tenants_status_expires (status, expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
        """
        CREATE TABLE IF NOT EXISTS partner_commission_ledger (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            period_month VARCHAR(7) NOT NULL,
            partner_id BIGINT UNSIGNED NOT NULL,
            tier VARCHAR(20) NOT NULL,
            direct_billable_active INT NOT NULL DEFAULT 0,
            indirect_billable_active INT NOT NULL DEFAULT 0,
            base_monthly_value DECIMAL(12,2) NOT NULL DEFAULT 0,
            direct_rate DECIMAL(8,4) NOT NULL DEFAULT 0,
            indirect_rate DECIMAL(8,4) NOT NULL DEFAULT 0,
            amount_direct DECIMAL(12,2) NOT NULL DEFAULT 0,
            amount_indirect DECIMAL(12,2) NOT NULL DEFAULT 0,
            amount_total DECIMAL(12,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            generated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            paid_at DATETIME NULL,
            note TEXT NULL,
            UNIQUE KEY uniq_partner_commission_ledger_period_partner (period_month, partner_id),
            KEY idx_partner_commission_ledger_partner_id (partner_id),
            KEY idx_partner_commission_ledger_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """,
    ]
    for statement in statements:
        conn.execute(statement)
    _ensure_column_mysql(conn, "users", "is_active", "TINYINT(1) NOT NULL DEFAULT 1")
    _ensure_column_mysql(conn, "users", "last_login_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "tenant_requests", "tenant_port", "VARCHAR(20) NOT NULL DEFAULT '8180'")
    _ensure_column_mysql(conn, "tenant_requests", "admin_password", "TEXT NULL")
    _ensure_column_mysql(conn, "tenant_requests", "mariadb_container", "VARCHAR(190) NOT NULL DEFAULT 'nexgestion_mariadb'")
    _ensure_column_mysql(conn, "tenant_requests", "mariadb_root_password", "TEXT NULL")
    _ensure_column_mysql(conn, "tenant_requests", "db_name", "VARCHAR(190) NULL")
    _ensure_column_mysql(conn, "tenant_requests", "db_user", "VARCHAR(190) NULL")
    _ensure_column_mysql(conn, "tenant_requests", "db_pass", "TEXT NULL")
    _ensure_column_mysql(conn, "tenant_requests", "notify_email_to", "VARCHAR(190) NULL")
    _ensure_column_mysql(conn, "tenant_requests", "signup_mode", "VARCHAR(30) NOT NULL DEFAULT 'manual'")
    _ensure_column_mysql(conn, "tenant_requests", "business_name", "VARCHAR(190) NULL")
    _ensure_column_mysql(conn, "tenant_requests", "contact_phone", "VARCHAR(60) NULL")
    _ensure_column_mysql(conn, "tenant_requests", "trial_ends_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "tenant_requests", "trial_block_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "tenant_requests", "trial_blocked_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "tenant_requests", "trial_purge_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "tenant_requests", "trial_payment_url", "VARCHAR(1024) NULL")
    _ensure_column_mysql(conn, "tenant_requests", "trial_payment_invoice_id", "VARCHAR(190) NULL")
    _ensure_column_mysql(conn, "tenant_requests", "trial_payment_link_sent_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "tenant_requests", "trial_reminder_sent_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "tenant_requests", "trial_welcome_sent_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "tenant_requests", "provision_status", "VARCHAR(20) NOT NULL DEFAULT 'pending'")
    _ensure_column_mysql(conn, "tenant_requests", "approval_status", "VARCHAR(20) NOT NULL DEFAULT 'pending'")
    _ensure_column_mysql(conn, "control_plane_customer_profiles", "company_name", "VARCHAR(190) NULL")
    _ensure_column_mysql(conn, "control_plane_customer_profiles", "is_business", "TINYINT(1) NULL")
    _ensure_column_mysql(conn, "control_plane_customer_profiles", "company_size", "VARCHAR(20) NULL")
    _ensure_column_mysql(conn, "control_plane_customer_profiles", "primary_need", "VARCHAR(40) NULL")
    _ensure_column_mysql(conn, "background_jobs", "owner_user_id", "BIGINT UNSIGNED NULL")
    _ensure_column_mysql(conn, "background_jobs", "owner_role", "VARCHAR(40) NOT NULL DEFAULT 'partner'")
    _ensure_column_mysql(conn, "background_jobs", "partner_id", "BIGINT UNSIGNED NULL")
    _ensure_column_mysql(conn, "background_jobs", "request_id", "BIGINT UNSIGNED NULL")
    _ensure_column_mysql(conn, "background_jobs", "job_type", "VARCHAR(80) NOT NULL DEFAULT 'tenant_provision'")
    _ensure_column_mysql(conn, "background_jobs", "target_slug", "VARCHAR(190) NULL")
    _ensure_column_mysql(conn, "background_jobs", "target_label", "VARCHAR(255) NULL")
    _ensure_column_mysql(conn, "background_jobs", "status", "VARCHAR(30) NOT NULL DEFAULT 'queued'")
    _ensure_column_mysql(conn, "background_jobs", "progress_label", "VARCHAR(190) NULL")
    _ensure_column_mysql(conn, "background_jobs", "payload_json", "LONGTEXT NULL")
    _ensure_column_mysql(conn, "background_jobs", "result_detail", "LONGTEXT NULL")
    _ensure_column_mysql(conn, "background_jobs", "error_detail", "LONGTEXT NULL")
    _ensure_column_mysql(conn, "background_jobs", "worker_id", "VARCHAR(120) NULL")
    _ensure_column_mysql(conn, "background_jobs", "started_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "background_jobs", "finished_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "background_jobs", "created_at", "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP")
    _ensure_column_mysql(conn, "background_jobs", "updated_at", "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP")
    _ensure_column_mysql(conn, "tenants", "request_id", "BIGINT UNSIGNED NULL")
    _ensure_column_mysql(conn, "tenants", "approval_status", "VARCHAR(20) NOT NULL DEFAULT 'pending'")
    _ensure_column_mysql(conn, "tenants", "billing_status", "VARCHAR(20) NOT NULL DEFAULT 'pending'")
    _ensure_column_mysql(conn, "tenants", "billing_started_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "tenants", "next_payment_due_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "tenants", "notes", "TEXT NULL")
    _ensure_column_mysql(conn, "partners", "contact_name", "VARCHAR(190) NULL")
    _ensure_column_mysql(conn, "partners", "mobile_phone", "VARCHAR(60) NULL")
    _ensure_column_mysql(conn, "partners", "tier", "VARCHAR(20) NOT NULL DEFAULT 'bronze'")
    _ensure_column_mysql(conn, "partners", "parent_partner_id", "BIGINT UNSIGNED NULL")
    _ensure_column_mysql(conn, "partners", "is_channel_active", "TINYINT(1) NOT NULL DEFAULT 1")
    _ensure_column_mysql(conn, "partner_commission_ledger", "period_month", "VARCHAR(7) NOT NULL DEFAULT ''")
    _ensure_column_mysql(conn, "partner_commission_ledger", "partner_id", "BIGINT UNSIGNED NOT NULL DEFAULT 0")
    _ensure_column_mysql(conn, "partner_commission_ledger", "tier", "VARCHAR(20) NOT NULL DEFAULT 'bronze'")
    _ensure_column_mysql(conn, "partner_commission_ledger", "direct_billable_active", "INT NOT NULL DEFAULT 0")
    _ensure_column_mysql(conn, "partner_commission_ledger", "indirect_billable_active", "INT NOT NULL DEFAULT 0")
    _ensure_column_mysql(conn, "partner_commission_ledger", "base_monthly_value", "DECIMAL(12,2) NOT NULL DEFAULT 0")
    _ensure_column_mysql(conn, "partner_commission_ledger", "direct_rate", "DECIMAL(8,4) NOT NULL DEFAULT 0")
    _ensure_column_mysql(conn, "partner_commission_ledger", "indirect_rate", "DECIMAL(8,4) NOT NULL DEFAULT 0")
    _ensure_column_mysql(conn, "partner_commission_ledger", "amount_direct", "DECIMAL(12,2) NOT NULL DEFAULT 0")
    _ensure_column_mysql(conn, "partner_commission_ledger", "amount_indirect", "DECIMAL(12,2) NOT NULL DEFAULT 0")
    _ensure_column_mysql(conn, "partner_commission_ledger", "amount_total", "DECIMAL(12,2) NOT NULL DEFAULT 0")
    _ensure_column_mysql(conn, "partner_commission_ledger", "status", "VARCHAR(20) NOT NULL DEFAULT 'pending'")
    _ensure_column_mysql(conn, "partner_commission_ledger", "generated_at", "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP")
    _ensure_column_mysql(conn, "partner_commission_ledger", "paid_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "partner_commission_ledger", "note", "TEXT NULL")
    _ensure_column_mysql(conn, "demo_tenants", "slot_slug", "VARCHAR(64) NOT NULL DEFAULT 'demo'")
    _ensure_column_mysql(conn, "demo_tenants", "tenant_slug", "VARCHAR(64) NOT NULL DEFAULT 'demo'")
    _ensure_column_mysql(conn, "demo_tenants", "tenant_domain", "VARCHAR(255) NOT NULL DEFAULT ''")
    _ensure_column_mysql(conn, "demo_tenants", "tenant_port", "VARCHAR(20) NOT NULL DEFAULT '8180'")
    _ensure_column_mysql(conn, "demo_tenants", "owner_user_id", "BIGINT UNSIGNED NOT NULL DEFAULT 0")
    _ensure_column_mysql(conn, "demo_tenants", "owner_role", "VARCHAR(40) NOT NULL DEFAULT 'partner'")
    _ensure_column_mysql(conn, "demo_tenants", "partner_id", "BIGINT UNSIGNED NULL")
    _ensure_column_mysql(conn, "demo_tenants", "admin_email", "VARCHAR(190) NOT NULL DEFAULT ''")
    _ensure_column_mysql(conn, "demo_tenants", "admin_password", "VARCHAR(255) NULL")
    _ensure_column_mysql(conn, "demo_tenants", "admin_password_encrypted", "TEXT NULL")
    _ensure_column_mysql(conn, "demo_tenants", "status", "VARCHAR(20) NOT NULL DEFAULT 'active'")
    _ensure_column_mysql(conn, "demo_tenants", "expires_at", "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP")
    _ensure_column_mysql(conn, "demo_tenants", "purged_at", "DATETIME NULL")
    _ensure_column_mysql(conn, "demo_tenants", "last_error", "TEXT NULL")
    conn.commit()


def _ensure_column_mysql(conn: ConnectionWrapper, table: str, column: str, definition: str) -> None:
    row = conn.execute(
        """
        SELECT 1
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = ?
          AND column_name = ?
        LIMIT 1
        """,
        (table, column),
    ).fetchone()
    if row is not None:
        return
    conn.execute(f"ALTER TABLE {table} ADD COLUMN {column} {definition}")


def _translate_mysql_placeholders(query: str) -> str:
    return query.replace("?", "%s")
