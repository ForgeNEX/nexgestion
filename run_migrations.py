"""
Ejecuta todas las migraciones SQL pendientes contra MySQL.
Lee las credenciales desde PROMPTS/datos.txt.

Uso:
    pip install pymysql
    python run_migrations.py
"""

import os
import sys

try:
    import pymysql
    import pymysql.cursors
except ImportError:
    print("ERROR: Instala pymysql primero: pip install pymysql")
    sys.exit(1)

SCRIPT_DIR    = os.path.dirname(os.path.abspath(__file__))
DATOS_PATH    = os.path.join(SCRIPT_DIR, "PROMPTS", "datos.txt")
MIGRATIONS_DIR = os.path.join(SCRIPT_DIR, "db", "migrations", "mysql")


def parse_datos(path: str) -> dict:
    creds = {}
    with open(path, encoding="utf-8") as f:
        for line in f:
            line = line.strip()
            if not line or ":" not in line:
                continue
            key, _, value = line.partition(":")
            key   = key.strip().lower().replace("usurio", "usuario")
            value = value.strip()
            creds[key] = value
    return creds


def split_statements(sql: str) -> list[str]:
    """Reemplica la lógica de MigrationRunner::splitSqlStatements."""
    statements = []
    current    = []

    for line in sql.splitlines():
        stripped = line.lstrip()
        if not stripped:
            continue
        if stripped.startswith("--") or stripped.startswith("#"):
            continue
        if stripped.startswith("/*!"):
            continue
        current.append(line)

    joined = "\n".join(current)
    for part in joined.split(";"):
        part = part.strip()
        if part:
            statements.append(part)

    return statements


def main():
    if not os.path.isfile(DATOS_PATH):
        print(f"ERROR: No se encuentra {DATOS_PATH}")
        sys.exit(1)

    creds = parse_datos(DATOS_PATH)
    host  = creds.get("host",    "127.0.0.1")
    port  = int(creds.get("port", 3306))
    user  = creds.get("usuario", creds.get("user", "root"))
    pwd   = creds.get("pass",    "")
    db    = creds.get("db",      "crm_dehesa")

    print(f"Conectando a {host}:{port} / {db} ...")

    conn = pymysql.connect(
        host=host, port=port, user=user, password=pwd,
        database=db, charset="utf8mb4",
        cursorclass=pymysql.cursors.DictCursor,
        autocommit=True,
    )

    with conn.cursor() as cur:
        # Asegurar que existe la tabla de migraciones
        cur.execute("""
            CREATE TABLE IF NOT EXISTS schema_migrations (
                id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration  VARCHAR(255) NOT NULL UNIQUE,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        """)
        # Compatibilidad con el esquema extendido usado por MigrationRunner
        cur.execute("SHOW COLUMNS FROM schema_migrations")
        existing_cols = {row["Field"] for row in cur.fetchall()}
        if "checksum" not in existing_cols:
            cur.execute("ALTER TABLE schema_migrations ADD COLUMN checksum VARCHAR(64) NULL")
        if "status" not in existing_cols:
            cur.execute("ALTER TABLE schema_migrations ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'applied'")
        if "error_message" not in existing_cols:
            cur.execute("ALTER TABLE schema_migrations ADD COLUMN error_message TEXT NULL")
        if "last_attempted_at" not in existing_cols:
            cur.execute("ALTER TABLE schema_migrations ADD COLUMN last_attempted_at DATETIME NULL")

        cur.execute("SELECT migration FROM schema_migrations WHERE status = 'applied'")
        applied = {row["migration"] for row in cur.fetchall()}

    # Obtener ficheros SQL ordenados
    sql_files = sorted([
        f for f in os.listdir(MIGRATIONS_DIR)
        if f.endswith(".sql")
    ])

    pending = [f for f in sql_files if f not in applied]

    if not pending:
        print("OK: No hay migraciones pendientes.")
        conn.close()
        return

    print(f"\nMigraciones pendientes: {len(pending)}\n")

    for filename in pending:
        filepath = os.path.join(MIGRATIONS_DIR, filename)
        with open(filepath, encoding="utf-8") as f:
            sql = f.read()

        statements = split_statements(sql)

        print(f"  -> {filename} ({len(statements)} sentencia(s))", end="", flush=True)

        try:
            with conn.cursor() as cur:
                for stmt in statements:
                    cur.execute(stmt)
                cur.execute("""
                    INSERT INTO schema_migrations
                        (migration, checksum, status, error_message, applied_at, last_attempted_at)
                    VALUES
                        (%s, SHA2(%s, 256), 'applied', NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE
                        checksum = VALUES(checksum),
                        status = 'applied',
                        error_message = NULL,
                        applied_at = CURRENT_TIMESTAMP,
                        last_attempted_at = CURRENT_TIMESTAMP
                """, (filename, sql))
            print(" OK")
        except pymysql.Error as e:
            with conn.cursor() as cur:
                cur.execute("""
                    INSERT INTO schema_migrations
                        (migration, checksum, status, error_message, last_attempted_at)
                    VALUES
                        (%s, SHA2(%s, 256), 'failed', %s, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE
                        checksum = VALUES(checksum),
                        status = 'failed',
                        error_message = VALUES(error_message),
                        last_attempted_at = CURRENT_TIMESTAMP
                """, (filename, sql, str(e)[:2000]))
            print(f" ERROR: {e}")
            print("\nAbortando. Corrige el error y vuelve a ejecutar.")
            conn.close()
            sys.exit(1)

    with conn.cursor() as cur:
        cur.execute("SELECT COUNT(*) AS cnt FROM schema_migrations WHERE status = 'failed'")
        failed_count = int(cur.fetchone()["cnt"])

        if failed_count > 0:
            cur.execute("""
                SELECT migration, error_message
                FROM schema_migrations
                WHERE status = 'failed'
                ORDER BY id DESC
                LIMIT 5
            """)
            failed_rows = cur.fetchall()
            print(f"\nERROR: Hay {failed_count} migracion(es) en estado failed.")
            for row in failed_rows:
                err = (row.get("error_message") or "").replace("\n", " ").strip()
                print(f"  - {row['migration']}: {err[:180]}")
            conn.close()
            sys.exit(1)

    print(f"\nOK: {len(pending)} migracion(es) aplicada(s) correctamente y sin failed.")
    conn.close()


if __name__ == "__main__":
    main()
