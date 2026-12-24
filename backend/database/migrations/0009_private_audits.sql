-- ════════════════════════════════════════════════════════════════════
-- 0009_private_audits — los análisis de una cuenta borrada siguen siendo privados
-- ────────────────────────────────────────────────────────────────────
-- `user_id` NULL significa «lo pidió un visitante», y esos análisis sirven a
-- cualquiera (caché e historial público). Al borrar una cuenta, los suyos se
-- quedaban sin dueño y pasaban a contar como públicos.
-- ════════════════════════════════════════════════════════════════════

ALTER TABLE audits ADD COLUMN was_private {{BOOL}} NOT NULL DEFAULT 0;
