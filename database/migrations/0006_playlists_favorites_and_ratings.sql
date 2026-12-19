-- Migración 0006: Listas de reproducción (Fase 4), favoritos y valoraciones (Fase 5).

CREATE TABLE IF NOT EXISTS playlists (
    id              INT UNSIGNED    NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED    NOT NULL,
    name            VARCHAR(140)    NOT NULL,
    description     VARCHAR(500)    NULL DEFAULT NULL,
    cover_path      VARCHAR(255)    NULL DEFAULT NULL,
    is_public       TINYINT(1)      NOT NULL DEFAULT 0,
    track_count     INT UNSIGNED    NOT NULL DEFAULT 0,
    total_duration  DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_playlists_user (user_id, updated_at),
    INDEX idx_playlists_public (is_public, updated_at),
    CONSTRAINT fk_playlists_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS playlist_tracks (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    playlist_id     INT UNSIGNED    NOT NULL,
    track_id        BIGINT UNSIGNED NOT NULL,
    position        INT UNSIGNED    NOT NULL DEFAULT 1,
    added_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_playlist_track (playlist_id, track_id),
    INDEX idx_playlist_tracks_pos (playlist_id, position),
    CONSTRAINT fk_playlist_tracks_playlist
        FOREIGN KEY (playlist_id) REFERENCES playlists (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_playlist_tracks_track
        FOREIGN KEY (track_id) REFERENCES tracks (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS track_likes (
    user_id         INT UNSIGNED    NOT NULL,
    track_id        BIGINT UNSIGNED NOT NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, track_id),
    INDEX idx_track_likes_track (track_id),
    INDEX idx_track_likes_created (user_id, created_at),
    CONSTRAINT fk_track_likes_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_track_likes_track
        FOREIGN KEY (track_id) REFERENCES tracks (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS track_ratings (
    user_id         INT UNSIGNED    NOT NULL,
    track_id        BIGINT UNSIGNED NOT NULL,
    rating          TINYINT UNSIGNED NOT NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, track_id),
    INDEX idx_track_ratings_track (track_id),
    CONSTRAINT fk_track_ratings_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_track_ratings_track
        FOREIGN KEY (track_id) REFERENCES tracks (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
