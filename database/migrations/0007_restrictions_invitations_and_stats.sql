-- Restricciones granulares, enlaces de marketing / invitaciones y estadísticas (Fase 5 y 6).

CREATE TABLE IF NOT EXISTS invitation_links (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code        VARCHAR(64)  NOT NULL,
    label       VARCHAR(191) NOT NULL DEFAULT '',
    max_uses    INT UNSIGNED NOT NULL DEFAULT 0,
    used_count  INT UNSIGNED NOT NULL DEFAULT 0,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_by  INT UNSIGNED NULL DEFAULT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_invitation_code (code),
    KEY idx_invitation_active (is_active),
    CONSTRAINT fk_invitation_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Columna para registrar la campaña o enlace de invitación con el que se dio de alta cada usuario
ALTER TABLE users ADD COLUMN IF NOT EXISTS invitation_code VARCHAR(64) NULL DEFAULT NULL AFTER role;
