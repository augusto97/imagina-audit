-- ════════════════════════════════════════════════════════════════════
-- 0007_features
-- ────────────────────────────────────────────────────────────────────
--   perf_runs.kind / share_token   solo waterfall, con enlace público
--   audits.monitor_id              informe hecho por la vigilancia
--   outbox                         correos y webhooks por enviar, con reintentos
--   monitors / monitor_runs        vigilancia periódica con antes y después
--   site_scans                     revisión de varias páginas de un sitio
--   proposals                      propuesta comercial a partir de un informe
--   guides                         guías de solución editadas por el admin
--
-- Las columnas TIMESTAMP se escriben siempre desde PHP, en UTC.
-- ════════════════════════════════════════════════════════════════════

ALTER TABLE perf_runs ADD COLUMN kind VARCHAR(16) NOT NULL DEFAULT 'full';
ALTER TABLE perf_runs ADD COLUMN share_token VARCHAR(64);
CREATE INDEX idx_perf_runs_kind ON perf_runs(kind, created_at);
CREATE INDEX idx_perf_runs_share ON perf_runs(share_token);

ALTER TABLE audits ADD COLUMN monitor_id {{BIGINT}};
CREATE INDEX idx_audits_monitor ON audits(monitor_id);

CREATE TABLE IF NOT EXISTS outbox (
    id              {{AUTO_PK}},
    kind            VARCHAR(16)  NOT NULL,
    target          VARCHAR(1024) NOT NULL,
    subject         VARCHAR(255),
    payload         {{TEXT_LONG}} NOT NULL,
    audit_id        VARCHAR(36),
    status          VARCHAR(16)  NOT NULL DEFAULT 'pending',
    attempts        {{INT}} NOT NULL DEFAULT 0,
    last_error      TEXT,
    next_attempt_at TIMESTAMP NULL DEFAULT NULL,
    sent_at         TIMESTAMP NULL DEFAULT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT {{NOW}}
){{TABLE_OPTIONS}};
CREATE INDEX idx_outbox_due   ON outbox(status, next_attempt_at);
CREATE INDEX idx_outbox_audit ON outbox(audit_id);

CREATE TABLE IF NOT EXISTS monitors (
    id              {{AUTO_PK}},
    name            VARCHAR(255) NOT NULL,
    url             VARCHAR(2048) NOT NULL,
    domain          VARCHAR(255) NOT NULL,
    lang            VARCHAR(8)   NOT NULL DEFAULT 'es',
    frequency       VARCHAR(16)  NOT NULL DEFAULT 'weekly',
    emails          TEXT,
    notify          VARCHAR(16)  NOT NULL DEFAULT 'changes',
    drop_points     {{INT}} NOT NULL DEFAULT 5,
    is_active       {{BOOL}} NOT NULL DEFAULT 1,
    share_token     VARCHAR(64),
    baseline_run_id {{BIGINT}},
    next_run_at     TIMESTAMP NULL DEFAULT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT {{NOW}}
){{TABLE_OPTIONS}};
CREATE INDEX idx_monitors_due   ON monitors(is_active, next_run_at);
CREATE INDEX idx_monitors_share ON monitors(share_token);

CREATE TABLE IF NOT EXISTS monitor_runs (
    id           {{AUTO_PK}},
    monitor_id   {{BIGINT}} NOT NULL,
    audit_id     VARCHAR(36) NOT NULL,
    status       VARCHAR(16) NOT NULL DEFAULT 'queued',
    score        {{INT}},
    level        VARCHAR(32),
    snapshot     {{BLOB}},
    changes      {{BLOB}},
    error        TEXT,
    finished_at  TIMESTAMP NULL DEFAULT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT {{NOW}},
    FOREIGN KEY (monitor_id) REFERENCES monitors(id) ON DELETE CASCADE
){{TABLE_OPTIONS}};
CREATE INDEX idx_monitor_runs_monitor ON monitor_runs(monitor_id, id);
CREATE INDEX idx_monitor_runs_audit   ON monitor_runs(audit_id);

CREATE TABLE IF NOT EXISTS site_scans (
    id           {{AUTO_PK}},
    url          VARCHAR(2048) NOT NULL,
    domain       VARCHAR(255)  NOT NULL,
    status       VARCHAR(16)   NOT NULL DEFAULT 'pending',
    max_pages    {{INT}} NOT NULL DEFAULT 25,
    pages_done   {{INT}} NOT NULL DEFAULT 0,
    pages_total  {{INT}} NOT NULL DEFAULT 0,
    attempts     {{INT}} NOT NULL DEFAULT 0,
    state        {{BLOB}},
    result       {{BLOB}},
    share_token  VARCHAR(64),
    error        TEXT,
    created_at   TIMESTAMP NOT NULL DEFAULT {{NOW}},
    updated_at   TIMESTAMP NULL DEFAULT NULL
){{TABLE_OPTIONS}};
CREATE INDEX idx_site_scans_created ON site_scans(created_at);
CREATE INDEX idx_site_scans_share   ON site_scans(share_token);

CREATE TABLE IF NOT EXISTS proposals (
    id           {{AUTO_PK}},
    audit_id     VARCHAR(36) NOT NULL,
    domain       VARCHAR(255) NOT NULL,
    token        VARCHAR(64),
    data         {{BLOB}} NOT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT {{NOW}},
    updated_at   TIMESTAMP NULL DEFAULT NULL
){{TABLE_OPTIONS}};
CREATE UNIQUE INDEX idx_proposals_audit ON proposals(audit_id);
CREATE INDEX idx_proposals_token ON proposals(token);

CREATE TABLE IF NOT EXISTS guides (
    metric_id   VARCHAR(128) NOT NULL,
    lang        VARCHAR(8)   NOT NULL,
    body        {{TEXT_LONG}} NOT NULL,
    updated_at  TIMESTAMP NOT NULL DEFAULT {{NOW}},
    PRIMARY KEY (metric_id, lang)
){{TABLE_OPTIONS}};
