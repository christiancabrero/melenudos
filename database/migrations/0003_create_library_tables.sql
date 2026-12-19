-- Biblioteca musical, escáner y clasificación técnica/musical (Fase 3 · Módulos 2 y 3).
-- Tablas: library_roots, artists, albums, genres, tracks, track_genres, track_stats,
-- scan_jobs y scan_errors.

CREATE TABLE IF NOT EXISTS library_roots (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    path       VARCHAR(500) NOT NULL,
    label      VARCHAR(100) NOT NULL,
    is_active  TINYINT(1)   NOT NULL DEFAULT 1,
    last_scan  DATETIME     NULL DEFAULT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_library_roots_path (path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS artists (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(190) NOT NULL,
    sort_name   VARCHAR(190) NOT NULL,
    image_path  VARCHAR(255) NULL DEFAULT NULL,
    country     VARCHAR(80)  NULL DEFAULT NULL,
    bio         TEXT         NULL DEFAULT NULL,
    album_count INT UNSIGNED NOT NULL DEFAULT 0,
    track_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_artists_name (name),
    KEY idx_artists_sort_name (sort_name),
    KEY idx_artists_country (country)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS albums (
    id             INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    title          VARCHAR(190)      NOT NULL,
    artist_id      INT UNSIGNED      NULL DEFAULT NULL,
    album_artist   VARCHAR(190)      NOT NULL DEFAULT '',
    year           SMALLINT UNSIGNED NULL DEFAULT NULL,
    country        VARCHAR(80)       NULL DEFAULT NULL,
    cover_path     VARCHAR(255)      NULL DEFAULT NULL,
    track_count    INT UNSIGNED      NOT NULL DEFAULT 0,
    disc_count     SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    total_duration DECIMAL(10,2)     NOT NULL DEFAULT 0.00,
    created_at     DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_albums_title_artist (title, album_artist),
    KEY idx_albums_artist (artist_id),
    KEY idx_albums_year (year),
    KEY idx_albums_country (country),
    CONSTRAINT fk_albums_artist
        FOREIGN KEY (artist_id) REFERENCES artists (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS genres (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(100) NOT NULL,
    slug        VARCHAR(110) NOT NULL,
    track_count INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uk_genres_name (name),
    UNIQUE KEY uk_genres_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tracks (
    id                 BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT,
    library_root_id    INT UNSIGNED      NULL DEFAULT NULL,
    title              VARCHAR(255)      NOT NULL,
    artist_id          INT UNSIGNED      NULL DEFAULT NULL,
    album_id           INT UNSIGNED      NULL DEFAULT NULL,
    album_artist       VARCHAR(190)      NULL DEFAULT NULL,
    genre_summary      VARCHAR(190)      NULL DEFAULT NULL,
    year               SMALLINT UNSIGNED NULL DEFAULT NULL,
    country            VARCHAR(80)       NULL DEFAULT NULL,
    track_number       SMALLINT UNSIGNED NULL DEFAULT NULL,
    disc_number        SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    duration           DECIMAL(10,2)     NOT NULL DEFAULT 0.00,
    format             VARCHAR(20)       NOT NULL,
    codec              VARCHAR(60)       NOT NULL,
    bitrate            INT UNSIGNED      NULL DEFAULT NULL,
    sample_rate        INT UNSIGNED      NULL DEFAULT NULL,
    bit_depth          TINYINT UNSIGNED  NULL DEFAULT NULL,
    channels           TINYINT UNSIGNED  NULL DEFAULT NULL,
    is_lossless        TINYINT(1)        NOT NULL DEFAULT 0,
    file_size          BIGINT UNSIGNED   NOT NULL DEFAULT 0,
    file_path          VARCHAR(750)      NOT NULL,
    file_path_hash     CHAR(64)          NOT NULL,
    file_hash          CHAR(64)          NOT NULL,
    cover_path         VARCHAR(255)      NULL DEFAULT NULL,
    has_embedded_cover TINYINT(1)        NOT NULL DEFAULT 0,
    file_modified_at   DATETIME          NOT NULL,
    is_missing         TINYINT(1)        NOT NULL DEFAULT 0,
    created_at         DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_tracks_path_hash (file_path_hash),
    KEY idx_tracks_file_hash (file_hash),
    KEY idx_tracks_artist (artist_id),
    KEY idx_tracks_album (album_id),
    KEY idx_tracks_title (title),
    KEY idx_tracks_year (year),
    KEY idx_tracks_country (country),
    KEY idx_tracks_format (format),
    KEY idx_tracks_codec (codec),
    KEY idx_tracks_bitrate (bitrate),
    KEY idx_tracks_sample_rate (sample_rate),
    KEY idx_tracks_bit_depth (bit_depth),
    KEY idx_tracks_duration (duration),
    KEY idx_tracks_created_at (created_at),
    CONSTRAINT fk_tracks_root
        FOREIGN KEY (library_root_id) REFERENCES library_roots (id) ON DELETE SET NULL,
    CONSTRAINT fk_tracks_artist
        FOREIGN KEY (artist_id) REFERENCES artists (id) ON DELETE SET NULL,
    CONSTRAINT fk_tracks_album
        FOREIGN KEY (album_id) REFERENCES albums (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS track_genres (
    track_id BIGINT UNSIGNED NOT NULL,
    genre_id INT UNSIGNED    NOT NULL,
    PRIMARY KEY (track_id, genre_id),
    KEY idx_track_genres_genre (genre_id),
    CONSTRAINT fk_track_genres_track
        FOREIGN KEY (track_id) REFERENCES tracks (id) ON DELETE CASCADE,
    CONSTRAINT fk_track_genres_genre
        FOREIGN KEY (genre_id) REFERENCES genres (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS track_stats (
    track_id         BIGINT UNSIGNED NOT NULL,
    play_count       INT UNSIGNED    NOT NULL DEFAULT 0,
    unique_listeners INT UNSIGNED    NOT NULL DEFAULT 0,
    like_count       INT UNSIGNED    NOT NULL DEFAULT 0,
    avg_rating       DECIMAL(3,2)    NOT NULL DEFAULT 0.00,
    rating_count     INT UNSIGNED    NOT NULL DEFAULT 0,
    popularity_score DECIMAL(6,2)    NOT NULL DEFAULT 0.00,
    last_played_at   DATETIME        NULL DEFAULT NULL,
    updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (track_id),
    KEY idx_track_stats_plays (play_count),
    KEY idx_track_stats_rating (avg_rating),
    KEY idx_track_stats_popularity (popularity_score),
    CONSTRAINT fk_track_stats_track
        FOREIGN KEY (track_id) REFERENCES tracks (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scan_jobs (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    library_root_id  INT UNSIGNED NULL DEFAULT NULL,
    status           ENUM('running', 'completed', 'failed') NOT NULL DEFAULT 'running',
    scan_type        ENUM('full', 'incremental', 'verify')  NOT NULL DEFAULT 'incremental',
    progress_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
    files_found      INT UNSIGNED NOT NULL DEFAULT 0,
    files_processed  INT UNSIGNED NOT NULL DEFAULT 0,
    files_skipped    INT UNSIGNED NOT NULL DEFAULT 0,
    files_errored    INT UNSIGNED NOT NULL DEFAULT 0,
    tracks_added     INT UNSIGNED NOT NULL DEFAULT 0,
    tracks_updated   INT UNSIGNED NOT NULL DEFAULT 0,
    tracks_missing   INT UNSIGNED NOT NULL DEFAULT 0,
    execution_ms     INT UNSIGNED NOT NULL DEFAULT 0,
    started_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at      DATETIME     NULL DEFAULT NULL,
    log_path         VARCHAR(255) NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_scan_jobs_started (started_at),
    CONSTRAINT fk_scan_jobs_root
        FOREIGN KEY (library_root_id) REFERENCES library_roots (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scan_errors (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    scan_job_id   INT UNSIGNED    NOT NULL,
    file_path     VARCHAR(750)    NOT NULL,
    error_type    ENUM('corrupted', 'duplicate', 'unreadable', 'metadata', 'missing') NOT NULL,
    error_message TEXT            NOT NULL,
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_scan_errors_job (scan_job_id, error_type),
    CONSTRAINT fk_scan_errors_job
        FOREIGN KEY (scan_job_id) REFERENCES scan_jobs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
