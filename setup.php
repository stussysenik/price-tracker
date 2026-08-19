<?php
// Run once: php setup.php  — creates the SQLite schema.
require __DIR__ . '/config.php';

db()->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS users (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    email         TEXT UNIQUE NOT NULL,
    name          TEXT,
    subscription  TEXT DEFAULT NULL,          -- 'active' | NULL
    stripe_id     TEXT DEFAULT NULL,
    created_at    DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS competitors (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    name        TEXT NOT NULL,                -- "Joe's Gym"
    url         TEXT NOT NULL,                -- competitor website
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS snapshots (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    competitor_id INTEGER NOT NULL REFERENCES competitors(id) ON DELETE CASCADE,
    prices_json   TEXT NOT NULL,              -- [{"service":"Standard Clean","price":150,"unit":"one-time"}]
    scraped_at    DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS reports (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    pdf_path    TEXT,
    sent_email  INTEGER DEFAULT 0,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_snap_comp ON snapshots(competitor_id);
CREATE INDEX IF NOT EXISTS idx_comp_user ON competitors(user_id);
SQL);

// migration: drag-to-reorder support (ADD COLUMN fails if present → swallow it)
try { db()->exec('ALTER TABLE competitors ADD COLUMN sort_order INTEGER NOT NULL DEFAULT 0'); }
catch (\Throwable $e) { /* already migrated */ }

echo "✓ Schema ready at " . STORAGE . "/tracker.db\n";
