-- ════════════════════════════════════════════════════════════════════
-- 0008_password_resets — enlaces para cambiar una contraseña olvidada
-- ────────────────────────────────────────────────────────────────────
-- Del enlace solo se guarda un resumen: quien lea esta tabla no puede usarlo
-- (el correo que lo lleva se vacía de la bandeja en cuanto sale).
-- `user_id` NULL es la contraseña del panel. `mark` resume el correo y la
-- contraseña que había al pedirlo: si cambia cualquiera de los dos, el
-- enlace deja de servir.
--
-- `outbox.expires_at`: hay correos (como este) que no tiene sentido enviar
-- pasado un tiempo.
-- ════════════════════════════════════════════════════════════════════

CREATE TABLE IF NOT EXISTS password_resets (
    id          {{AUTO_PK}},
    user_id     {{BIGINT}},
    token_hash  VARCHAR(64) NOT NULL,
    mark        VARCHAR(64) NOT NULL,
    expires_at  TIMESTAMP NULL DEFAULT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT {{NOW}},
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
){{TABLE_OPTIONS}};
CREATE UNIQUE INDEX idx_password_resets_token ON password_resets(token_hash);
CREATE INDEX idx_password_resets_expires ON password_resets(expires_at);

ALTER TABLE outbox ADD COLUMN expires_at TIMESTAMP NULL DEFAULT NULL;
