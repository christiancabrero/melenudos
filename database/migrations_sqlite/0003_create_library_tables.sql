-- Biblioteca musical, escáner y clasificación técnica/musical (SQLite).
CREATE TABLE IF NOT EXISTS library_roots (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    path       TEXT    NOT NULL UNIQUE,
    label      TEXT    NOT NULL,
    is_active  INTEGER NOT NULL DEFAULT 1,
    last_scan  TEXT    NULL DEFAULT NULL,
    created_at TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS artists (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    name        TEXT    NOT NULL UNIQUE,
    sort_name   TEXT    NOT NULL,
    image_path  TEXT    NULL DEFAULT NULL,
    country     TEXT    NULL DEFAULT NULL,
    bio         TEXT    NULL DEFAULT NULL,
    album_count INTEGER NOT NULL DEFAULT 0,
    track_count INTEGER NOT NULL DEFAULT 0,
    created_at  TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_artists_sort_name ON artists (sort_name);
CREATE INDEX IF NOT EXISTS idx_artists_country ON artists (country);

CREATE TABLE IF NOT EXISTS albums (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    title          TEXT    NOT NULL,
    artist_id      INTEGER NULL DEFAULT NULL,
    album_artist   TEXT    NOT NULL DEFAULT '',
    year           INTEGER NULL DEFAULT NULL,
    country        TEXT    NULL DEFAULT NULL,
    cover_path     TEXT    NULL DEFAULT NULL,
    track_count    INTEGER NOT NULL DEFAULT 0,
    disc_count     INTEGER NOT NULL DEFAULT 1,
    total_duration REAL    NOT NULL DEFAULT 0.00,
    created_at     TEXT    NOT NULL DEFAULT (datetime('now')),
    UNIQUE (title, album_artist),
    FOREIGN KEY (artist_id) REFERENCES artists (id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_albums_artist ON albums (artist_id);
CREATE INDEX IF NOT EXISTS idx_albums_year ON albums (year);
CREATE INDEX IF NOT EXISTS idx_albums_country ON albums (country);

CREATE TABLE IF NOT EXISTS genres (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    name        TEXT    NOT NULL UNIQUE,
    slug        TEXT    NOT NULL UNIQUE,
    track_count INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS tracks (
    id                 INTEGER PRIMARY KEY AUTOINCREMENT,
    library_root_id    INTEGER NULL DEFAULT NULL,
    title              TEXT    NOT NULL,
    artist_id          INTEGER NULL DEFAULT NULL,
    album_id           INTEGER NULL DEFAULT NULL,
    album_artist       TEXT    NULL DEFAULT NULL,
    genre_summary      TEXT    NULL DEFAULT NULL,
    year               INTEGER NULL DEFAULT NULL,
    country            TEXT    NULL DEFAULT NULL,
    track_number       INTEGER NULL DEFAULT NULL,
    disc_number        INTEGER NOT NULL DEFAULT 1,
    duration           REAL    NOT NULL DEFAULT 0.00,
    format             TEXT    NOT NULL,
    codec              TEXT    NOT NULL,
    bitrate            INTEGER NULL DEFAULT NULL,
    sample_rate        INTEGER NULL DEFAULT NULL,
    bit_depth          INTEGER NULL DEFAULT NULL,
    channels           INTEGER NULL DEFAULT NULL,
    is_lossless        INTEGER NOT NULL DEFAULT 0,
    file_size          INTEGER NOT NULL DEFAULT 0,
    file_path          TEXT    NOT NULL,
    file_path_hash     TEXT    NOT NULL UNIQUE,
    file_hash          TEXT    NOT NULL,
    cover_path         TEXT    NULL DEFAULT NULL,
    has_embedded_cover INTEGER NOT NULL DEFAULT 0,
    file_modified_at   TEXT    NOT NULL,
    is_missing         INTEGER NOT NULL DEFAULT 0,
    created_at         TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at         TEXT    NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (library_root_id) REFERENCES library_roots (id) ON DELETE SET NULL,
    FOREIGN KEY (artist_id) REFERENCES artists (id) ON DELETE SET NULL,
    FOREIGN KEY (album_id) REFERENCES albums (id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_tracks_file_hash ON tracks (file_hash);
CREATE INDEX IF NOT EXISTS idx_tracks_artist ON tracks (artist_id);
CREATE INDEX IF NOT EXISTS idx_tracks_album ON tracks (album_id);
CREATE INDEX IF NOT EXISTS idx_tracks_title ON tracks (title);
CREATE INDEX IF NOT EXISTS idx_tracks_year ON tracks (year);
CREATE INDEX IF NOT EXISTS idx_tracks_country ON tracks (country);
CREATE INDEX IF NOT EXISTS idx_tracks_format ON tracks (format);
CREATE INDEX IF NOT EXISTS idx_tracks_codec ON tracks (codec);
CREATE INDEX IF NOT EXISTS idx_tracks_bitrate ON tracks (bitrate);
CREATE INDEX IF NOT EXISTS idx_tracks_sample_rate ON tracks (sample_rate);
CREATE INDEX IF NOT EXISTS idx_tracks_bit_depth ON tracks (bit_depth);
CREATE INDEX IF NOT EXISTS idx_tracks_duration ON tracks (duration);
CREATE INDEX IF NOT EXISTS idx_tracks_created_at ON tracks (created_at);

CREATE TABLE IF NOT EXISTS track_genres (
    track_id INTEGER NOT NULL,
    genre_id INTEGER NOT NULL,
    PRIMARY KEY (track_id, genre_id),
    FOREIGN KEY (track_id) REFERENCES tracks (id) ON DELETE CASCADE,
    FOREIGN KEY (genre_id) REFERENCES genres (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_track_genres_genre ON track_genres (genre_id);

CREATE TABLE IF NOT EXISTS track_stats (
    track_id         INTEGER PRIMARY KEY,
    play_count       INTEGER NOT NULL DEFAULT 0,
    unique_listeners INTEGER NOT NULL DEFAULT 0,
    like_count       INTEGER NOT NULL DEFAULT 0,
    avg_rating       REAL    NOT NULL DEFAULT 0.00,
    rating_count     INTEGER NOT NULL DEFAULT 0,
    popularity_score REAL    NOT NULL DEFAULT 0.00,
    last_played_at   TEXT    NULL DEFAULT NULL,
    updated_at       TEXT    NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (track_id) REFERENCES tracks (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_track_stats_plays ON track_stats (play_count);
CREATE INDEX IF NOT EXISTS idx_track_stats_rating ON track_stats (avg_rating);
CREATE INDEX IF NOT EXISTS idx_track_stats_popularity ON track_stats (popularity_score);

CREATE TABLE IF NOT EXISTS scan_jobs (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    library_root_id  INTEGER NULL DEFAULT NULL,
    status           TEXT    NOT NULL DEFAULT 'running',
    scan_type        TEXT    NOT NULL DEFAULT 'incremental',
    progress_percent INTEGER NOT NULL DEFAULT 0,
    files_found      INTEGER NOT NULL DEFAULT 0,
    files_processed  INTEGER NOT NULL DEFAULT 0,
    files_skipped    INTEGER NOT NULL DEFAULT 0,
    files_errored    INTEGER NOT NULL DEFAULT 0,
    tracks_added     INTEGER NOT NULL DEFAULT 0,
    tracks_updated   INTEGER NOT NULL DEFAULT 0,
    tracks_missing   INTEGER NOT NULL DEFAULT 0,
    execution_ms     INTEGER NOT NULL DEFAULT 0,
    started_at       TEXT    NOT NULL DEFAULT (datetime('now')),
    finished_at      TEXT    NULL DEFAULT NULL,
    log_path         TEXT    NULL DEFAULT NULL,
    FOREIGN KEY (library_root_id) REFERENCES library_roots (id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_scan_jobs_started ON scan_jobs (started_at);

CREATE TABLE IF NOT EXISTS scan_errors (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    scan_job_id   INTEGER NOT NULL,
    file_path     TEXT    NOT NULL,
    error_type    TEXT    NOT NULL,
    error_message TEXT    NOT NULL,
    created_at    TEXT    NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (scan_job_id) REFERENCES scan_jobs (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_scan_errors_job ON scan_errors (scan_job_id, error_type);
