-- Sistema de usuarios (Fase 2 · Módulo 1).
-- Tablas: users, user_identities (preparada para OAuth), user_preferences,
-- user_privacy y login_throttles (limitación de intentos por IP/cuenta).

CREATE TABLE IF NOT EXISTS users (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username            VARCHAR(50)  NOT NULL,
    email               VARCHAR(190) NOT NULL,
    password_hash       VARCHAR(255) NOT NULL,
    display_name        VARCHAR(100) NOT NULL,
    avatar_path         VARCHAR(255) NULL DEFAULT NULL,
    use_gravatar        TINYINT(1)   NOT NULL DEFAULT 0,
    role                ENUM('admin', 'member', 'guest') NOT NULL DEFAULT 'member',
    email_verified      TINYINT(1)   NOT NULL DEFAULT 0,
    email_token         VARCHAR(64)  NULL DEFAULT NULL,
    email_token_expires DATETIME     NULL DEFAULT NULL,
    reset_token         VARCHAR(64)  NULL DEFAULT NULL,
    reset_expires       DATETIME     NULL DEFAULT NULL,
    last_login          DATETIME     NULL DEFAULT NULL,
    login_attempts      INT UNSIGNED NOT NULL DEFAULT 0,
    locked_until        DATETIME     NULL DEFAULT NULL,
    is_active           TINYINT(1)   NOT NULL DEFAULT 1,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_users_username (username),
    UNIQUE KEY uk_users_email (email),
    KEY idx_users_email_token (email_token),
    KEY idx_users_reset_token (reset_token),
    KEY idx_users_role_active (role, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_identities (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id          INT UNSIGNED NOT NULL,
    provider         VARCHAR(50)  NOT NULL,
    provider_user_id VARCHAR(190) NOT NULL,
    provider_email   VARCHAR(190) NULL DEFAULT NULL,
    metadata         JSON         NULL DEFAULT NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_user_identities_provider (provider, provider_user_id),
    KEY idx_user_identities_user (user_id),
    CONSTRAINT fk_user_identities_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_preferences (
    user_id             INT UNSIGNED NOT NULL,
    theme               VARCHAR(20)  NOT NULL DEFAULT 'dark',
    default_view        ENUM('visual', 'technical') NOT NULL DEFAULT 'visual',
    default_quality     INT UNSIGNED NOT NULL DEFAULT 320,
    show_technical_info TINYINT(1)   NOT NULL DEFAULT 1,
    language            VARCHAR(10)  NOT NULL DEFAULT 'es',
    volume              TINYINT UNSIGNED NOT NULL DEFAULT 80,
    shuffle             TINYINT(1)   NOT NULL DEFAULT 0,
    repeat_mode         ENUM('off', 'all', 'one') NOT NULL DEFAULT 'off',
    custom_columns      JSON         NULL DEFAULT NULL,
    updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_user_preferences_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_privacy (
    user_id        INT UNSIGNED NOT NULL,
    show_activity  TINYINT(1)   NOT NULL DEFAULT 1,
    allow_follow   TINYINT(1)   NOT NULL DEFAULT 1,
    show_listening TINYINT(1)   NOT NULL DEFAULT 1,
    show_stats     TINYINT(1)   NOT NULL DEFAULT 1,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_user_privacy_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_throttles (
    throttle_key VARCHAR(128) NOT NULL,
    attempts     INT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME     NULL DEFAULT NULL,
    updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (throttle_key),
    KEY idx_login_throttles_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
