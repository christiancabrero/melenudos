-- Ajustes globales de la aplicación (SQLite).
CREATE TABLE IF NOT EXISTS settings (
    setting_key   TEXT NOT NULL PRIMARY KEY,
    setting_value TEXT NULL,
    updated_at    TEXT NOT NULL DEFAULT (datetime('now'))
);
