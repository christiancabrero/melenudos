-- Crossfade personal (SQLite).
ALTER TABLE user_preferences ADD COLUMN crossfade_sec INTEGER NOT NULL DEFAULT 0;
