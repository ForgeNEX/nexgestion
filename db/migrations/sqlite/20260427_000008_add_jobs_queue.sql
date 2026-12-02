CREATE TABLE IF NOT EXISTS jobs (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    queue        TEXT    NOT NULL DEFAULT 'default',
    payload      TEXT    NOT NULL,
    attempts     INTEGER NOT NULL DEFAULT 0,
    max_attempts INTEGER NOT NULL DEFAULT 3,
    available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reserved_at  DATETIME NULL,
    failed_at    DATETIME NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_jobs_queue_available ON jobs (queue, available_at);
CREATE INDEX IF NOT EXISTS idx_jobs_reserved ON jobs (reserved_at);

CREATE TABLE IF NOT EXISTS failed_jobs (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    queue     TEXT     NOT NULL DEFAULT 'default',
    payload   TEXT     NOT NULL,
    exception TEXT     NULL,
    failed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
