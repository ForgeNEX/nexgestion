from __future__ import annotations

import hashlib
from pathlib import Path

from db import ConnectionWrapper


MIGRATIONS_DIR = Path(__file__).resolve().parent / "migrations" / "mysql"


def split_sql_statements(sql: str) -> list[str]:
    statements: list[str] = []
    current: list[str] = []
    for line in sql.splitlines():
        stripped = line.lstrip()
        if stripped == "" or stripped.startswith("--") or stripped.startswith("#") or stripped.startswith("/*!"):
            continue
        current.append(line)
    joined = "\n".join(current)
    for part in joined.split(";"):
        chunk = part.strip()
        if chunk:
            statements.append(chunk)
    return statements


def _ensure_schema_migrations_table(conn: ConnectionWrapper) -> None:
    conn.execute(
        """
        CREATE TABLE IF NOT EXISTS schema_migrations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(255) NOT NULL,
            checksum VARCHAR(64) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'applied',
            error_message TEXT NULL,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_attempted_at DATETIME NULL,
            UNIQUE KEY uniq_schema_migrations_migration (migration)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """
    )
    conn.commit()


def _migration_files() -> list[Path]:
    if not MIGRATIONS_DIR.exists():
        return []
    return sorted(path for path in MIGRATIONS_DIR.iterdir() if path.is_file() and path.suffix.lower() == ".sql")


def _applied_migrations(conn: ConnectionWrapper) -> set[str]:
    _ensure_schema_migrations_table(conn)
    rows = conn.execute("SELECT migration FROM schema_migrations WHERE status = ?", ("applied",)).fetchall()
    return {str(row["migration"]) for row in rows}


def _record_applied_migration(conn: ConnectionWrapper, migration: str, checksum: str) -> None:
    conn.execute(
        """
        INSERT INTO schema_migrations (migration, checksum, status, error_message, applied_at, last_attempted_at)
        VALUES (?, ?, 'applied', NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ON DUPLICATE KEY UPDATE
            checksum = VALUES(checksum),
            status = 'applied',
            error_message = NULL,
            applied_at = CURRENT_TIMESTAMP,
            last_attempted_at = CURRENT_TIMESTAMP
        """,
        (migration, checksum),
    )
    conn.commit()


def _record_failed_migration(conn: ConnectionWrapper, migration: str, checksum: str, error_message: str) -> None:
    shortened = error_message[:2000]
    conn.execute(
        """
        INSERT INTO schema_migrations (migration, checksum, status, error_message, last_attempted_at)
        VALUES (?, ?, 'failed', ?, CURRENT_TIMESTAMP)
        ON DUPLICATE KEY UPDATE
            checksum = VALUES(checksum),
            status = 'failed',
            error_message = VALUES(error_message),
            last_attempted_at = CURRENT_TIMESTAMP
        """,
        (migration, checksum, shortened),
    )
    conn.commit()


def apply_pending_migrations(conn: ConnectionWrapper) -> list[str]:
    applied = _applied_migrations(conn)
    applied_now: list[str] = []
    for path in _migration_files():
        if path.name in applied:
            continue
        sql = path.read_text(encoding="utf-8")
        checksum = hashlib.sha256(sql.encode("utf-8")).hexdigest()
        try:
            for statement in split_sql_statements(sql):
                conn.execute(statement)
            _record_applied_migration(conn, path.name, checksum)
            applied_now.append(path.name)
        except Exception as exc:
            try:
                conn.rollback()
            except Exception:
                pass
            _record_failed_migration(conn, path.name, checksum, str(exc))
            raise RuntimeError(f"Fallo aplicando migracion {path.name}: {exc}") from exc
    return applied_now
