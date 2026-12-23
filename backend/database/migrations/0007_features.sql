-- ════════════════════════════════════════════════════════════════════
-- 0007_features — waterfall suelto con enlace para compartir
-- ────────────────────────────────────────────────────────────────────
-- perf_runs.kind        'full' (laboratorio) | 'waterfall' (solo waterfall)
-- perf_runs.share_token enlace público de solo lectura; NULL = no compartido
-- ════════════════════════════════════════════════════════════════════

ALTER TABLE perf_runs ADD COLUMN kind VARCHAR(16) NOT NULL DEFAULT 'full';
ALTER TABLE perf_runs ADD COLUMN share_token VARCHAR(64);
CREATE INDEX idx_perf_runs_kind ON perf_runs(kind, created_at);
CREATE INDEX idx_perf_runs_share ON perf_runs(share_token);
