-- Migración 0005: Crossfade personal, ajustes globales del sitio y privacidad granular.

ALTER TABLE user_preferences
    ADD COLUMN IF NOT EXISTS crossfade_sec TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER volume;
