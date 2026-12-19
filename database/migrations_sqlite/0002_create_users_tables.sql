-- Sistema de usuarios (SQLite).
CREATE TABLE IF NOT EXISTS users (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    username            TEXT    NOT NULL UNIQUE,
    email               TEXT    NOT NULL UNIQUE,
    password_hash       TEXT    NOT NULL,
    display_name        TEXT    NOT NULL,
    avatar_path         TEXT    NULL DEFAULT NULL,
    use_gravatar        INTEGER NOT NULL DEFAULT 0,
    role                TEXT    NOT NULL DEFAULT 'member',
    email_verified      INTEGER NOT NULL DEFAULT 0,
    email_token         TEXT    NULL DEFAULT NULL,
    email_token_expires TEXT    NULL DEFAULT NULL,
    reset_token         TEXT    NULL DEFAULT NULL,
    reset_expires       TEXT    NULL DEFAULT NULL,
    last_login          TEXT    NULL DEFAULT NULL,
    login_attempts      INTEGER NOT NULL DEFAULT 0,
    locked_until        TEXT    NULL DEFAULT NULL,
    is_active           INTEGER NOT NULL DEFAULT 1,
    created_at          TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at          TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_users_email_token ON users (email_token);
CREATE INDEX IF NOT EXISTS idx_users_reset_token ON users (reset_token);
CREATE INDEX IF NOT EXISTS idx_users_role_active ON users (role, is_active);

CREATE TABLE IF NOT EXISTS user_identities (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id          INTEGER NOT NULL,
    provider         TEXT    NOT NULL,
    provider_user_id TEXT    NOT NULL,
    provider_email   TEXT    NULL DEFAULT NULL,
    metadata         TEXT    NULL DEFAULT NULL,
    created_at       TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at       TEXT    NOT NULL DEFAULT (datetime('now')),
    UNIQUE (provider, provider_user_id),
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_user_identities_user ON user_identities (user_id);

CREATE TABLE IF NOT EXISTS user_preferences (
    user_id             INTEGER PRIMARY KEY,
    theme               TEXT    NOT NULL DEFAULT 'dark',
    default_view        TEXT    NOT NULL DEFAULT 'visual',
    default_quality     INTEGER NOT NULL DEFAULT 320,
    show_technical_info INTEGER NOT NULL DEFAULT 1,
    language            TEXT    NOT NULL DEFAULT 'es',
    volume              INTEGER NOT NULL DEFAULT 80,
    shuffle             INTEGER NOT NULL DEFAULT 0,
    repeat_mode         TEXT    NOT NULL DEFAULT 'off',
    custom_columns      TEXT    NULL DEFAULT NULL,
    updated_at          TEXT    NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS user_privacy (
    user_id        INTEGER PRIMARY KEY,
    show_activity  INTEGER NOT NULL DEFAULT 1,
    allow_follow   INTEGER NOT NULL DEFAULT 1,
    show_listening INTEGER NOT NULL DEFAULT 1,
    show_stats     INTEGER NOT NULL DEFAULT 1,
    updated_at     TEXT    NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS login_throttles (
    throttle_key TEXT    NOT NULL PRIMARY KEY,
    attempts     INTEGER NOT NULL DEFAULT 0,
    locked_until TEXT    NULL DEFAULT NULL,
    updated_at   TEXT    NOT NULL DEFAULT (datetime('now'))
);
