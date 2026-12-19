-- Fase 6 · Playflow: Sesiones de escucha compartida en tiempo real mediante SSE
CREATE TABLE IF NOT EXISTS playflow_sessions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token VARCHAR(32) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    host_user_id INT UNSIGNED NOT NULL,
    current_track_id BIGINT UNSIGNED NULL,
    reference_position_ms BIGINT UNSIGNED NOT NULL DEFAULT 0,
    reference_timestamp_ms BIGINT UNSIGNED NOT NULL DEFAULT 0,
    is_playing TINYINT(1) NOT NULL DEFAULT 0,
    playback_rate DECIMAL(3, 2) NOT NULL DEFAULT 1.00,
    queue_json LONGTEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_playflow_host FOREIGN KEY (host_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_playflow_track FOREIGN KEY (current_track_id) REFERENCES tracks (id) ON DELETE SET NULL,
    INDEX idx_playflow_token (token),
    INDEX idx_playflow_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS playflow_members (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    device_token VARCHAR(64) NOT NULL,
    display_name VARCHAR(100) NOT NULL,
    avatar_url VARCHAR(255) NULL,
    is_host TINYINT(1) NOT NULL DEFAULT 0,
    is_synced TINYINT(1) NOT NULL DEFAULT 1,
    last_seen_ms BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_playflow_member_session FOREIGN KEY (session_id) REFERENCES playflow_sessions (id) ON DELETE CASCADE,
    CONSTRAINT fk_playflow_member_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
    UNIQUE KEY uk_session_device (session_id, device_token),
    INDEX idx_session_members (session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS playflow_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id INT UNSIGNED NOT NULL,
    event_type VARCHAR(32) NOT NULL,
    payload_json MEDIUMTEXT NOT NULL,
    server_time_ms BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_playflow_event_session FOREIGN KEY (session_id) REFERENCES playflow_sessions (id) ON DELETE CASCADE,
    INDEX idx_session_events (session_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
