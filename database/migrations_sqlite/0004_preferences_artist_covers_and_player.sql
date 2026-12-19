-- Preferencias personales, portadas de respaldo de artistas, reproductor y transcodificación (SQLite).
ALTER TABLE user_preferences ADD COLUMN font_scale TEXT NOT NULL DEFAULT 'normal';
ALTER TABLE user_preferences ADD COLUMN accent_color TEXT NOT NULL DEFAULT 'orange';
ALTER TABLE user_preferences ADD COLUMN pagination_mode TEXT NOT NULL DEFAULT 'pages';

ALTER TABLE artists ADD COLUMN fallback_cover_path TEXT NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS playback_sessions (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id             INTEGER NOT NULL,
    device_id           TEXT    NOT NULL,
    device_name         TEXT    NOT NULL DEFAULT 'Navegador web',
    current_track_id    INTEGER NULL DEFAULT NULL,
    queue_json          TEXT    NULL DEFAULT NULL,
    original_queue_json TEXT    NULL DEFAULT NULL,
    queue_index         INTEGER NOT NULL DEFAULT 0,
    position_sec        REAL    NOT NULL DEFAULT 0.000,
    is_playing          INTEGER NOT NULL DEFAULT 0,
    volume              INTEGER NOT NULL DEFAULT 80,
    is_muted            INTEGER NOT NULL DEFAULT 0,
    shuffle_enabled     INTEGER NOT NULL DEFAULT 0,
    repeat_mode         TEXT    NOT NULL DEFAULT 'off',
    stream_quality      INTEGER NOT NULL DEFAULT 0,
    updated_at          TEXT    NOT NULL DEFAULT (datetime('now')),
    UNIQUE (user_id, device_id),
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    FOREIGN KEY (current_track_id) REFERENCES tracks (id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_playback_track ON playback_sessions (current_track_id);
CREATE INDEX IF NOT EXISTS idx_playback_updated ON playback_sessions (updated_at);

CREATE TABLE IF NOT EXISTS playback_history (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id        INTEGER NULL DEFAULT NULL,
    track_id       INTEGER NOT NULL,
    device_id      TEXT    NOT NULL DEFAULT '',
    played_seconds INTEGER NOT NULL DEFAULT 0,
    completed      INTEGER NOT NULL DEFAULT 0,
    played_at      TEXT    NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
    FOREIGN KEY (track_id) REFERENCES tracks (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_playback_history_user_date ON playback_history (user_id, played_at);
CREATE INDEX IF NOT EXISTS idx_playback_history_track ON playback_history (track_id);

CREATE TABLE IF NOT EXISTS transcode_cache (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    track_id         INTEGER NOT NULL,
    target_format    TEXT    NOT NULL,
    target_bitrate   INTEGER NOT NULL,
    cache_file       TEXT    NOT NULL,
    file_size        INTEGER NOT NULL DEFAULT 0,
    created_at       TEXT    NOT NULL DEFAULT (datetime('now')),
    last_accessed_at TEXT    NOT NULL DEFAULT (datetime('now')),
    UNIQUE (track_id, target_format, target_bitrate),
    FOREIGN KEY (track_id) REFERENCES tracks (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_transcode_last_access ON transcode_cache (last_accessed_at);
