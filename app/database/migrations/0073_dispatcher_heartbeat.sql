-- architex:migration-mode=ddl
-- Module 4: the dispatcher writes a heartbeat on every run so readiness can tell a working cron from a missing one.
CREATE TABLE IF NOT EXISTS dispatcher_heartbeats (
  name VARCHAR(64) PRIMARY KEY,
  last_run_at DATETIME(6) NOT NULL,
  last_claimed INT UNSIGNED NOT NULL DEFAULT 0,
  last_succeeded INT UNSIGNED NOT NULL DEFAULT 0,
  last_dead INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
