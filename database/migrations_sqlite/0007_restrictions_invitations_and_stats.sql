-- Invitaciones y estadísticas (SQLite).
CREATE TABLE IF NOT EXISTS invitation_links (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    code        TEXT    NOT NULL UNIQUE,
    label       TEXT    NOT NULL DEFAULT '',
    max_uses    INTEGER NOT NULL DEFAULT 0,
    used_count  INTEGER NOT NULL DEFAULT 0,
    is_active   INTEGER NOT NULL DEFAULT 1,
    created_by  INTEGER NULL DEFAULT NULL,
    created_at  TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at  TEXT    NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_invitation_active ON invitation_links (is_active);

ALTER TABLE users ADD COLUMN invitation_code TEXT NULL DEFAULT NULL;
