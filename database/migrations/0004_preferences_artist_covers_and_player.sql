-- Mejoras de preferencias personales, portadas de respaldo de artistas y Fase 4 (Módulos 4 y 5:
-- Reproductor HTML5 Audio, colas independientes por usuario/dispositivo y caché de transcodificación).

ALTER TABLE user_preferences
    MODIFY COLUMN default_view VARCHAR(20) NOT NULL DEFAULT 'visual',
    ADD COLUMN IF NOT EXISTS font_scale VARCHAR(16) NOT NULL DEFAULT 'normal' AFTER theme,
    ADD COLUMN IF NOT EXISTS accent_color VARCHAR(24) NOT NULL DEFAULT 'orange' AFTER font_scale,
    ADD COLUMN IF NOT EXISTS pagination_mode VARCHAR(16) NOT NULL DEFAULT 'pages' AFTER default_view;

ALTER TABLE artists
    ADD COLUMN IF NOT EXISTS fallback_cover_path VARCHAR(255) NULL DEFAULT NULL AFTER image_path;

CREATE TABLE IF NOT EXISTS playback_sessions (
    id                  BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT,
    user_id             INT UNSIGNED      NOT NULL,
    device_id           VARCHAR(64)       NOT NULL,
    device_name         VARCHAR(120)      NOT NULL DEFAULT 'Navegador web',
    current_track_id    BIGINT UNSIGNED   NULL DEFAULT NULL,
    queue_json          MEDIUMTEXT        NULL DEFAULT NULL,
    original_queue_json MEDIUMTEXT        NULL DEFAULT NULL,
    queue_index         INT UNSIGNED      NOT NULL DEFAULT 0,
    position_sec        DECIMAL(10,3)     NOT NULL DEFAULT 0.000,
    is_playing          TINYINT(1)        NOT NULL DEFAULT 0,
    volume              TINYINT UNSIGNED  NOT NULL DEFAULT 80,
    is_muted            TINYINT(1)        NOT NULL DEFAULT 0,
    shuffle_enabled     TINYINT(1)        NOT NULL DEFAULT 0,
    repeat_mode         ENUM('off', 'all', 'one') NOT NULL DEFAULT 'off',
    stream_quality      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at          DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_playback_user_device (user_id, device_id),
    KEY idx_playback_track (current_track_id),
    KEY idx_playback_updated (updated_at),
    CONSTRAINT fk_playback_sessions_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_playback_sessions_track
        FOREIGN KEY (current_track_id) REFERENCES tracks (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS playback_history (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id        INT UNSIGNED    NULL DEFAULT NULL,
    track_id       BIGINT UNSIGNED NOT NULL,
    device_id      VARCHAR(64)     NOT NULL DEFAULT '',
    played_seconds INT UNSIGNED    NOT NULL DEFAULT 0,
    completed      TINYINT(1)      NOT NULL DEFAULT 0,
    played_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_playback_history_user_date (user_id, played_at),
    KEY idx_playback_history_track (track_id),
    CONSTRAINT fk_playback_history_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_playback_history_track
        FOREIGN KEY (track_id) REFERENCES tracks (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transcode_cache (
    id               BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT,
    track_id         BIGINT UNSIGNED   NOT NULL,
    target_format    VARCHAR(16)       NOT NULL,
    target_bitrate   SMALLINT UNSIGNED NOT NULL,
    cache_file       VARCHAR(255)      NOT NULL,
    file_size        BIGINT UNSIGNED   NOT NULL DEFAULT 0,
    created_at       DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_accessed_at DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_transcode_profile (track_id, target_format, target_bitrate),
    KEY idx_transcode_last_access (last_accessed_at),
    CONSTRAINT fk_transcode_cache_track
        FOREIGN KEY (track_id) REFERENCES tracks (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
