-- ════════════════════════════════════════════════════════════════════
-- 0006_score_revision — nota guardada = nota mostrada
-- ────────────────────────────────────────────────────────────────────
-- `score_rev` guarda con qué fórmula y configuración se calculó la nota de
-- cada fila. Cuando cambia (nueva versión o ajustes en /admin/scoring),
-- ScoreSync recalcula las filas atrasadas por tandas.
--
-- Además retira ajustes de la fórmula anterior y los umbrales/pesos que
-- quedaron guardados con el valor de fábrica viejo, para que las
-- instalaciones existentes tomen los nuevos. Lo que el admin cambió a mano
-- (cualquier otro valor) se respeta.
-- ════════════════════════════════════════════════════════════════════

ALTER TABLE audits ADD COLUMN score_rev VARCHAR(16);
CREATE INDEX idx_audits_score_rev ON audits(score_rev);

DELETE FROM settings WHERE `key` IN (
    'threshold_critical',
    'scoring_critical_cap_enabled', 'scoring_critical_cap_per_module',
    'scoring_critical_penalty_enabled', 'scoring_critical_penalties',
    'weight_wp_internal'
);
DELETE FROM settings WHERE `key` = 'threshold_warning' AND value = '60';
DELETE FROM settings WHERE `key` = 'weight_seo' AND value = '0.12';
DELETE FROM settings WHERE `key` = 'weight_page_health' AND value IN ('0.1', '0.10');
DELETE FROM settings WHERE `key` = 'weight_mobile' AND value = '0.06';
DELETE FROM settings WHERE `key` = 'weight_infrastructure' AND value = '0.08';

-- Textos de fábrica que prometían el informe en 30 segundos (tarda 1 o 2
-- minutos). Solo si siguen siendo los originales.
DELETE FROM settings WHERE `key` = 'home_seo_description' AND value LIKE 'Analiza tu sitio WordPress en 30 segundos%';
DELETE FROM settings WHERE `key` = 'home_hero_subheadline' AND value LIKE 'Descubre en 30 segundos qu%';
DELETE FROM settings WHERE `key` = 'home_form_microcopy' AND value LIKE '%Resultados en 30 seg%';
