-- Heartbeat Postgres bootstrap.
-- Runs once on first container start (when pgdata volume is empty).

CREATE EXTENSION IF NOT EXISTS "uuid-ossp";
CREATE EXTENSION IF NOT EXISTS "pgcrypto";
CREATE EXTENSION IF NOT EXISTS "citext";
