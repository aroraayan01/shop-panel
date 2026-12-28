-- The panel's own data: who can sign in, and what they did. Times are UTC.
CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY, email TEXT NOT NULL UNIQUE COLLATE NOCASE, name TEXT NOT NULL, hash TEXT NOT NULL,
  owner INTEGER NOT NULL DEFAULT 0,                 -- 1: can open Team and Activity
  stores TEXT NOT NULL DEFAULT '{}',                -- {"xomexo": "their admin email there", "phk": ""}; empty email: the same as this login's
  disabled INTEGER NOT NULL DEFAULT 0, last_login TEXT, created_at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE TABLE IF NOT EXISTS activity (id INTEGER PRIMARY KEY, user_id INTEGER, who TEXT NOT NULL, what TEXT NOT NULL, ip TEXT NOT NULL DEFAULT '', at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE TABLE IF NOT EXISTS attempts (ip TEXT NOT NULL, at TEXT NOT NULL DEFAULT (datetime('now')));
CREATE INDEX IF NOT EXISTS attempts_i ON attempts (ip, at);
