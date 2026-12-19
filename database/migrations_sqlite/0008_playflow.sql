-- Playflow: Sesiones de escucha compartida en tiempo real mediante SSE (SQLite).
CREATE TABLE IF NOT EXISTS playflow_sessions (
    id                     INTEGER PRIMARY KEY AUTOINCREMENT,
    token                  TEXT    NOT NULL UNIQUE,
    name                   TEXT    NOT NULL,
    host_user_id           INTEGER NOT NULL,
    current_track_id       INTEGER NULL,
    reference_position_ms  INTEGER NOT NULL DEFAULT 0,
    reference_timestamp_ms INTEGER NOT NULL DEFAULT 0,
    is_playing             INTEGER NOT NULL DEFAULT 0,
    playback_rate          REAL    NOT NULL DEFAULT 1.00,
    queue_json             TEXT    NULL,
    is_active              INTEGER NOT NULL DEFAULT 1,
    created_at             TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at             TEXT    NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (host_user_id) REFERENCES users (id) ON DELETE CASCADE,
    FOREIGN KEY (current_track_id) REFERENCES tracks (id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_playflow_token ON playflow_sessions (token);
CREATE INDEX IF NOT EXISTS idx_playflow_active ON playflow_sessions (is_active);

CREATE TABLE IF NOT EXISTS playflow_members (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    session_id   INTEGER NOT NULL,
    user_id      INTEGER NULL,
    device_token TEXT    NOT NULL,
    display_name TEXT    NOT NULL,
    avatar_url   TEXT    NULL,
    is_host      INTEGER NOT NULL DEFAULT 0,
    is_synced    INTEGER NOT NULL DEFAULT 1,
    last_seen_ms INTEGER NOT NULL DEFAULT 0,
    created_at   TEXT    NOT NULL DEFAULT (datetime('now')),
    UNIQUE (session_id, device_token),
    FOREIGN KEY (session_id) REFERENCES playflow_sessions (id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_session_members ON playflow_members (session_id);

CREATE TABLE IF NOT EXISTS playflow_events (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    session_id     INTEGER NOT NULL,
    event_type     TEXT    NOT NULL,
    payload_json   TEXT    NOT NULL,
    server_time_ms INTEGER NOT NULL,
    created_at     TEXT    NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (session_id) REFERENCES playflow_sessions (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_session_events ON playflow_events (session_id, id);
