-- Listas de reproducción, favoritos y valoraciones (SQLite).
CREATE TABLE IF NOT EXISTS playlists (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id         INTEGER NOT NULL,
    name            TEXT    NOT NULL,
    description     TEXT    NULL DEFAULT NULL,
    cover_path      TEXT    NULL DEFAULT NULL,
    is_public       INTEGER NOT NULL DEFAULT 0,
    track_count     INTEGER NOT NULL DEFAULT 0,
    total_duration  REAL    NOT NULL DEFAULT 0.00,
    created_at      TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at      TEXT    NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_playlists_user ON playlists (user_id, updated_at);
CREATE INDEX IF NOT EXISTS idx_playlists_public ON playlists (is_public, updated_at);

CREATE TABLE IF NOT EXISTS playlist_tracks (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    playlist_id     INTEGER NOT NULL,
    track_id        INTEGER NOT NULL,
    position        INTEGER NOT NULL DEFAULT 1,
    added_at        TEXT    NOT NULL DEFAULT (datetime('now')),
    UNIQUE (playlist_id, track_id),
    FOREIGN KEY (playlist_id) REFERENCES playlists (id) ON DELETE CASCADE,
    FOREIGN KEY (track_id) REFERENCES tracks (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_playlist_tracks_pos ON playlist_tracks (playlist_id, position);

CREATE TABLE IF NOT EXISTS track_likes (
    user_id         INTEGER NOT NULL,
    track_id        INTEGER NOT NULL,
    created_at      TEXT    NOT NULL DEFAULT (datetime('now')),
    PRIMARY KEY (user_id, track_id),
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    FOREIGN KEY (track_id) REFERENCES tracks (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_track_likes_track ON track_likes (track_id);
CREATE INDEX IF NOT EXISTS idx_track_likes_created ON track_likes (user_id, created_at);

CREATE TABLE IF NOT EXISTS track_ratings (
    user_id         INTEGER NOT NULL,
    track_id        INTEGER NOT NULL,
    rating          INTEGER NOT NULL,
    created_at      TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at      TEXT    NOT NULL DEFAULT (datetime('now')),
    PRIMARY KEY (user_id, track_id),
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    FOREIGN KEY (track_id) REFERENCES tracks (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_track_ratings_track ON track_ratings (track_id);
