-- Leadova database planning reference and application query catalog.
-- Laravel migrations in backend/database/migrations are the live schema source of truth.
-- Do not import this file into a Laravel-managed database.
-- Target: MySQL 8.0.16+ (InnoDB, utf8mb4). Store UTC timestamps; render in workspace timezone.
-- Import: mysql -u USER -p < db.sql
-- CREATE TABLE statements are executable. Query examples below are commented and use
-- named Laravel/PDO bindings (:name); bind values, never concatenate user input.
-- This file creates structure only. It does not create users, demo data, or credentials.

CREATE DATABASE IF NOT EXISTS leadova CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE leadova;

CREATE TABLE IF NOT EXISTS workspaces (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Kolkata',
  daily_digest BOOLEAN NOT NULL DEFAULT TRUE,
  overdue_alerts BOOLEAN NOT NULL DEFAULT TRUE,
  require_outreach_approval BOOLEAN NOT NULL DEFAULT TRUE,
  session_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  retention_days SMALLINT UNSIGNED NOT NULL DEFAULT 365,
  monthly_budget DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  CONSTRAINT chk_workspace_budget CHECK (monthly_budget >= 0),
  CONSTRAINT chk_workspace_session CHECK (session_minutes BETWEEN 5 AND 1440),
  CONSTRAINT chk_workspace_retention CHECK (retention_days >= 1)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  email VARCHAR(254) NOT NULL,
  mobile VARCHAR(32) NULL,
  password_hash VARCHAR(255) NOT NULL,
  remember_token VARCHAR(100) NULL,
  role ENUM('admin','staff') NOT NULL DEFAULT 'staff',
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  joined_at DATE NOT NULL,
  last_login_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  UNIQUE KEY uq_users_workspace_email (workspace_id, email),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_workspace_id (workspace_id, id),
  KEY idx_users_team (workspace_id, status, role, name),
  CONSTRAINT fk_users_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  email VARCHAR(254) NOT NULL PRIMARY KEY,
  token VARCHAR(255) NOT NULL,
  created_at DATETIME(6) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS business_categories (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  UNIQUE KEY uq_category_name (workspace_id, name),
  UNIQUE KEY uq_category_workspace_id (workspace_id, id),
  CONSTRAINT fk_category_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS integration_accounts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  provider_key VARCHAR(60) NOT NULL,
  name VARCHAR(120) NOT NULL,
  purpose VARCHAR(255) NOT NULL,
  status ENUM('connected','demo','error','disabled') NOT NULL DEFAULT 'demo',
  unit_cost DECIMAL(12,4) NOT NULL DEFAULT 0.0000,
  last_checked_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  UNIQUE KEY uq_integration_provider (workspace_id, provider_key),
  UNIQUE KEY uq_integration_workspace_id (workspace_id, id),
  CONSTRAINT chk_integration_cost CHECK (unit_cost >= 0),
  CONSTRAINT fk_integration_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sources (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(100) NOT NULL,
  source_url VARCHAR(2048) NULL,
  external_reference VARCHAR(255) NULL,
  retrieved_at DATETIME(6) NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UNIQUE KEY uq_sources_workspace_id (workspace_id, id),
  KEY idx_sources_provider (workspace_id, provider, retrieved_at),
  CONSTRAINT fk_sources_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS businesses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  category_id BIGINT UNSIGNED NULL,
  owner_id BIGINT UNSIGNED NULL,
  name VARCHAR(200) NOT NULL,
  canonical_key VARCHAR(255) NULL COMMENT 'Normalized provider/place identity for deduplication',
  industry VARCHAR(120) NOT NULL,
  area VARCHAR(120) NOT NULL,
  city VARCHAR(120) NOT NULL,
  state VARCHAR(120) NOT NULL DEFAULT 'Tamil Nadu',
  country VARCHAR(120) NOT NULL DEFAULT 'India',
  pin VARCHAR(12) NULL,
  website VARCHAR(2048) NULL,
  website_condition ENUM('needs-review','listed','not-listed','unverified') NOT NULL DEFAULT 'unverified',
  last_discovered_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  UNIQUE KEY uq_business_workspace_id (workspace_id, id),
  UNIQUE KEY uq_business_canonical (workspace_id, canonical_key),
  KEY idx_business_directory (workspace_id, city, industry, name, id),
  KEY idx_business_owner (workspace_id, owner_id, updated_at),
  FULLTEXT KEY ft_business_search (name, industry, area, city),
  CONSTRAINT fk_business_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_business_category FOREIGN KEY (workspace_id, category_id) REFERENCES business_categories(workspace_id, id) ON DELETE RESTRICT,
  CONSTRAINT fk_business_owner FOREIGN KEY (workspace_id, owner_id) REFERENCES users(workspace_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS business_sources (
  workspace_id BIGINT UNSIGNED NOT NULL,
  business_id BIGINT UNSIGNED NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (business_id, source_id),
  KEY idx_business_sources_source (workspace_id, source_id),
  CONSTRAINT fk_business_sources_business FOREIGN KEY (workspace_id, business_id) REFERENCES businesses(workspace_id, id) ON DELETE CASCADE,
  CONSTRAINT fk_business_sources_source FOREIGN KEY (workspace_id, source_id) REFERENCES sources(workspace_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS contacts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  business_id BIGINT UNSIGNED NOT NULL,
  source_id BIGINT UNSIGNED NULL,
  channel ENUM('phone','email','website-form') NOT NULL,
  value VARCHAR(2048) NOT NULL,
  verified BOOLEAN NOT NULL DEFAULT FALSE,
  verified_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  KEY idx_contacts_business (workspace_id, business_id, channel),
  CONSTRAINT fk_contact_business FOREIGN KEY (workspace_id, business_id) REFERENCES businesses(workspace_id, id) ON DELETE CASCADE,
  CONSTRAINT fk_contact_source FOREIGN KEY (workspace_id, source_id) REFERENCES sources(workspace_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS discovery_searches (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  name VARCHAR(160) NOT NULL,
  search_type ENUM('manual','scheduled') NOT NULL,
  country VARCHAR(120) NOT NULL,
  state VARCHAR(120) NOT NULL,
  city VARCHAR(120) NOT NULL,
  area VARCHAR(120) NULL,
  pin VARCHAR(12) NULL,
  category VARCHAR(120) NULL,
  keywords VARCHAR(255) NULL,
  service ENUM('any','website','seo','business-profile','google-ads','meta-ads') NOT NULL DEFAULT 'any',
  provider_key VARCHAR(60) NOT NULL,
  result_limit SMALLINT UNSIGNED NOT NULL,
  frequency ENUM('daily','weekly','monthly') NULL,
  enabled BOOLEAN NOT NULL DEFAULT TRUE,
  next_run_at DATETIME(6) NULL,
  last_run_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  UNIQUE KEY uq_search_workspace_id (workspace_id, id),
  KEY idx_search_schedule (workspace_id, search_type, enabled, next_run_at),
  CONSTRAINT chk_search_limit CHECK (result_limit BETWEEN 1 AND 500),
  CONSTRAINT chk_search_frequency CHECK ((search_type = 'manual' AND frequency IS NULL) OR (search_type = 'scheduled' AND frequency IS NOT NULL)),
  CONSTRAINT fk_search_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_search_creator FOREIGN KEY (workspace_id, created_by) REFERENCES users(workspace_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS discovery_runs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  search_id BIGINT UNSIGNED NOT NULL,
  status ENUM('queued','running','partial','complete','failed') NOT NULL DEFAULT 'queued',
  result_count INT UNSIGNED NOT NULL DEFAULT 0,
  qualified_count INT UNSIGNED NOT NULL DEFAULT 0,
  error_message TEXT NULL,
  started_at DATETIME(6) NULL,
  completed_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UNIQUE KEY uq_run_workspace_id (workspace_id, id),
  KEY idx_runs_history (workspace_id, created_at DESC, id DESC),
  KEY idx_runs_search (workspace_id, search_id, created_at DESC),
  CONSTRAINT chk_run_counts CHECK (qualified_count <= result_count),
  CONSTRAINT fk_run_search FOREIGN KEY (workspace_id, search_id) REFERENCES discovery_searches(workspace_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS discovery_run_results (
  workspace_id BIGINT UNSIGNED NOT NULL,
  run_id BIGINT UNSIGNED NOT NULL,
  business_id BIGINT UNSIGNED NOT NULL,
  is_qualified BOOLEAN NOT NULL DEFAULT FALSE,
  discovered_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (run_id, business_id),
  KEY idx_results_business (workspace_id, business_id),
  CONSTRAINT fk_result_run FOREIGN KEY (workspace_id, run_id) REFERENCES discovery_runs(workspace_id, id) ON DELETE CASCADE,
  CONSTRAINT fk_result_business FOREIGN KEY (workspace_id, business_id) REFERENCES businesses(workspace_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audits (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  business_id BIGINT UNSIGNED NOT NULL,
  service ENUM('website','seo','business-profile','google-ads','meta-ads') NOT NULL,
  status ENUM('queued','running','complete','partial','failed') NOT NULL DEFAULT 'queued',
  summary TEXT NULL,
  audited_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UNIQUE KEY uq_audit_workspace_id (workspace_id, id),
  KEY idx_audit_business (workspace_id, business_id, created_at DESC, id DESC),
  KEY idx_audit_service (workspace_id, service, created_at DESC),
  CONSTRAINT fk_audit_business FOREIGN KEY (workspace_id, business_id) REFERENCES businesses(workspace_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS findings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  audit_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  severity ENUM('critical','high','medium','low','info') NOT NULL,
  recommendation TEXT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UNIQUE KEY uq_finding_workspace_id (workspace_id, id),
  KEY idx_finding_audit (workspace_id, audit_id, severity),
  CONSTRAINT fk_finding_audit FOREIGN KEY (workspace_id, audit_id) REFERENCES audits(workspace_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS evidence (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  finding_id BIGINT UNSIGNED NOT NULL,
  source_id BIGINT UNSIGNED NULL,
  summary TEXT NOT NULL,
  observation_state ENUM('observed','not-found-in-check','unable-to-verify') NOT NULL,
  confidence ENUM('high','medium','low') NOT NULL,
  observed_at DATETIME(6) NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY idx_evidence_finding (workspace_id, finding_id),
  KEY idx_evidence_freshness (workspace_id, observed_at),
  CONSTRAINT fk_evidence_finding FOREIGN KEY (workspace_id, finding_id) REFERENCES findings(workspace_id, id) ON DELETE CASCADE,
  CONSTRAINT fk_evidence_source FOREIGN KEY (workspace_id, source_id) REFERENCES sources(workspace_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS opportunities (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  business_id BIGINT UNSIGNED NOT NULL,
  service ENUM('website','seo','business-profile','google-ads','meta-ads') NOT NULL,
  score TINYINT UNSIGNED NOT NULL DEFAULT 0,
  confidence ENUM('high','medium','low') NOT NULL DEFAULT 'low',
  status ENUM('new','qualified','contacted','interested','negotiation','converted','lost') NOT NULL DEFAULT 'new',
  owner_id BIGINT UNSIGNED NULL,
  analyzed_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  UNIQUE KEY uq_opportunity_workspace_id (workspace_id, id),
  UNIQUE KEY uq_opportunity_business_service (business_id, service),
  KEY idx_opportunity_list (workspace_id, status, service, score DESC, id DESC),
  KEY idx_opportunity_owner (workspace_id, owner_id, status),
  CONSTRAINT chk_opportunity_score CHECK (score <= 100),
  CONSTRAINT fk_opportunity_business FOREIGN KEY (workspace_id, business_id) REFERENCES businesses(workspace_id, id) ON DELETE CASCADE,
  CONSTRAINT fk_opportunity_owner FOREIGN KEY (workspace_id, owner_id) REFERENCES users(workspace_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS opportunity_findings (
  workspace_id BIGINT UNSIGNED NOT NULL,
  opportunity_id BIGINT UNSIGNED NOT NULL,
  finding_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (opportunity_id, finding_id),
  KEY idx_opportunity_findings_finding (workspace_id, finding_id),
  CONSTRAINT fk_of_opportunity FOREIGN KEY (workspace_id, opportunity_id) REFERENCES opportunities(workspace_id, id) ON DELETE CASCADE,
  CONSTRAINT fk_of_finding FOREIGN KEY (workspace_id, finding_id) REFERENCES findings(workspace_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS opportunity_score_factors (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  opportunity_id BIGINT UNSIGNED NOT NULL,
  factor_key VARCHAR(80) NOT NULL,
  points SMALLINT NOT NULL,
  explanation VARCHAR(500) NOT NULL,
  UNIQUE KEY uq_score_factor (opportunity_id, factor_key),
  CONSTRAINT fk_score_opportunity FOREIGN KEY (workspace_id, opportunity_id) REFERENCES opportunities(workspace_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activities (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  business_id BIGINT UNSIGNED NOT NULL,
  opportunity_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  kind ENUM('note','call','email','assignment','stage','follow-up','draft','system') NOT NULL,
  summary TEXT NOT NULL,
  metadata JSON NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY idx_activity_business (workspace_id, business_id, created_at DESC, id DESC),
  KEY idx_activity_user (workspace_id, user_id, created_at DESC),
  CONSTRAINT fk_activity_business FOREIGN KEY (workspace_id, business_id) REFERENCES businesses(workspace_id, id) ON DELETE CASCADE,
  CONSTRAINT fk_activity_opportunity FOREIGN KEY (workspace_id, opportunity_id) REFERENCES opportunities(workspace_id, id) ON DELETE RESTRICT,
  CONSTRAINT fk_activity_user FOREIGN KEY (workspace_id, user_id) REFERENCES users(workspace_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS follow_ups (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  business_id BIGINT UNSIGNED NOT NULL,
  opportunity_id BIGINT UNSIGNED NULL,
  owner_id BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  title VARCHAR(255) NOT NULL,
  notes TEXT NULL,
  due_at DATETIME(6) NOT NULL,
  completed_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  KEY idx_followup_queue (workspace_id, owner_id, completed_at, due_at, id),
  KEY idx_followup_calendar (workspace_id, due_at, completed_at),
  KEY idx_followup_business (workspace_id, business_id, due_at),
  CONSTRAINT fk_followup_business FOREIGN KEY (workspace_id, business_id) REFERENCES businesses(workspace_id, id) ON DELETE CASCADE,
  CONSTRAINT fk_followup_opportunity FOREIGN KEY (workspace_id, opportunity_id) REFERENCES opportunities(workspace_id, id) ON DELETE RESTRICT,
  CONSTRAINT fk_followup_owner FOREIGN KEY (workspace_id, owner_id) REFERENCES users(workspace_id, id) ON DELETE RESTRICT,
  CONSTRAINT fk_followup_creator FOREIGN KEY (workspace_id, created_by) REFERENCES users(workspace_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS outreach_drafts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  business_id BIGINT UNSIGNED NOT NULL,
  opportunity_id BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  approved_by BIGINT UNSIGNED NULL,
  channel ENUM('email','whatsapp') NOT NULL,
  language ENUM('english','tamil') NOT NULL DEFAULT 'english',
  subject VARCHAR(255) NULL,
  body TEXT NOT NULL,
  approval_status ENUM('draft','pending','approved','rejected') NOT NULL DEFAULT 'draft',
  approved_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  KEY idx_draft_opportunity (workspace_id, opportunity_id, updated_at DESC),
  KEY idx_draft_approval (workspace_id, approval_status, updated_at DESC),
  CONSTRAINT fk_draft_business FOREIGN KEY (workspace_id, business_id) REFERENCES businesses(workspace_id, id) ON DELETE CASCADE,
  CONSTRAINT fk_draft_opportunity FOREIGN KEY (workspace_id, opportunity_id) REFERENCES opportunities(workspace_id, id) ON DELETE CASCADE,
  CONSTRAINT fk_draft_creator FOREIGN KEY (workspace_id, created_by) REFERENCES users(workspace_id, id) ON DELETE RESTRICT,
  CONSTRAINT fk_draft_approver FOREIGN KEY (workspace_id, approved_by) REFERENCES users(workspace_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS automation_rules (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  trigger_key VARCHAR(100) NOT NULL,
  action_key VARCHAR(100) NOT NULL,
  configuration JSON NULL,
  enabled BOOLEAN NOT NULL DEFAULT TRUE,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  UNIQUE KEY uq_rule_workspace_id (workspace_id, id),
  KEY idx_rule_enabled (workspace_id, enabled),
  CONSTRAINT fk_rule_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_rule_creator FOREIGN KEY (workspace_id, created_by) REFERENCES users(workspace_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS automation_executions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  rule_id BIGINT UNSIGNED NOT NULL,
  status ENUM('queued','running','success','error') NOT NULL DEFAULT 'queued',
  result_detail TEXT NULL,
  error_message TEXT NULL,
  started_at DATETIME(6) NULL,
  completed_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY idx_execution_history (workspace_id, created_at DESC, id DESC),
  CONSTRAINT fk_execution_rule FOREIGN KEY (workspace_id, rule_id) REFERENCES automation_rules(workspace_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS usage_records (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  integration_id BIGINT UNSIGNED NOT NULL,
  discovery_run_id BIGINT UNSIGNED NULL,
  audit_id BIGINT UNSIGNED NULL,
  opportunity_id BIGINT UNSIGNED NULL,
  requests INT UNSIGNED NOT NULL,
  unit_cost DECIMAL(12,4) NOT NULL,
  total_cost DECIMAL(16,4) GENERATED ALWAYS AS (requests * unit_cost) STORED,
  recorded_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY idx_usage_period (workspace_id, recorded_at, integration_id),
  KEY idx_usage_discovery (workspace_id, discovery_run_id),
  KEY idx_usage_audit (workspace_id, audit_id),
  KEY idx_usage_opportunity (workspace_id, opportunity_id),
  CONSTRAINT chk_usage_cost CHECK (unit_cost >= 0),
  CONSTRAINT fk_usage_integration FOREIGN KEY (workspace_id, integration_id) REFERENCES integration_accounts(workspace_id, id) ON DELETE RESTRICT,
  CONSTRAINT fk_usage_run FOREIGN KEY (workspace_id, discovery_run_id) REFERENCES discovery_runs(workspace_id, id) ON DELETE RESTRICT,
  CONSTRAINT fk_usage_audit FOREIGN KEY (workspace_id, audit_id) REFERENCES audits(workspace_id, id) ON DELETE RESTRICT,
  CONSTRAINT fk_usage_opportunity FOREIGN KEY (workspace_id, opportunity_id) REFERENCES opportunities(workspace_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  type VARCHAR(60) NOT NULL,
  title VARCHAR(200) NOT NULL,
  body TEXT NULL,
  target_path VARCHAR(1024) NULL,
  read_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY idx_notification_inbox (workspace_id, user_id, read_at, created_at DESC),
  CONSTRAINT fk_notification_user FOREIGN KEY (workspace_id, user_id) REFERENCES users(workspace_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  actor_user_id BIGINT UNSIGNED NULL,
  action VARCHAR(120) NOT NULL,
  entity_type VARCHAR(80) NOT NULL,
  entity_id BIGINT UNSIGNED NULL,
  detail JSON NULL,
  result ENUM('success','error') NOT NULL DEFAULT 'success',
  ip_address VARBINARY(16) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY idx_audit_log_history (workspace_id, created_at DESC, id DESC),
  KEY idx_audit_log_actor (workspace_id, actor_user_id, created_at DESC),
  CONSTRAINT fk_audit_log_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_audit_log_actor FOREIGN KEY (workspace_id, actor_user_id) REFERENCES users(workspace_id, id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- APPLICATION QUERY CATALOG
-- Run these from the backend with bound parameters. Enforce admin/staff permissions
-- in application middleware and scope every request by authenticated workspace_id.
-- Use transactions for multi-table writes. OFFSET is zero-based; bind validated
-- integers for LIMIT/OFFSET. Counts and pages must share the same WHERE clause.

/* Q01: Sign in lookup. Verify password_hash and active status in application code.
SELECT id, workspace_id, name, email, mobile, password_hash, role, status
FROM users WHERE workspace_id = :workspace_id AND email = :email LIMIT 1;

Q02: Use Laravel's Password broker for reset token issuance and verification.
It stores a hashed token in password_reset_tokens and controls expiry/throttling.
Do not reveal whether an email exists in the public response.
Q03: Update last login.
UPDATE users SET last_login_at = UTC_TIMESTAMP(6)
WHERE workspace_id = :workspace_id AND id = :user_id AND status = 'active';

Q04: Team search, sort and pagination. Whitelist sort column in application code.
SELECT id, name, email, mobile, role, status, joined_at, last_login_at
FROM users WHERE workspace_id = :workspace_id
  AND (:status IS NULL OR status = :status)
  AND (:role IS NULL OR role = :role)
  AND (:search IS NULL OR name LIKE CONCAT('%', :search, '%')
       OR email LIKE CONCAT('%', :search, '%') OR mobile LIKE CONCAT('%', :search, '%'))
ORDER BY name ASC, id ASC LIMIT :limit OFFSET :offset;
SELECT COUNT(*) AS total FROM users WHERE workspace_id = :workspace_id
  AND (:status IS NULL OR status = :status)
  AND (:role IS NULL OR role = :role)
  AND (:search IS NULL OR name LIKE CONCAT('%', :search, '%')
       OR email LIKE CONCAT('%', :search, '%') OR mobile LIKE CONCAT('%', :search, '%'));

Q05: Add staff. Hash and confirm password in application code; do not store confirmation.
INSERT INTO users (workspace_id, name, email, mobile, password_hash, role, status, joined_at)
VALUES (:workspace_id, :name, :email, :mobile, :password_hash, :role, :status, UTC_DATE());
Q06: View staff and their activity.
SELECT id, name, email, mobile, role, status, joined_at, last_login_at
FROM users WHERE workspace_id = :workspace_id AND id = :user_id;
SELECT a.id, a.kind, a.summary, a.created_at, a.business_id, b.name AS business_name,
       a.opportunity_id FROM activities a JOIN businesses b ON b.id = a.business_id
WHERE a.workspace_id = :workspace_id AND a.user_id = :user_id
ORDER BY a.created_at DESC, a.id DESC LIMIT :limit OFFSET :offset;
Q07: Edit staff (password optional; update password_hash separately if supplied).
UPDATE users SET name = :name, email = :email, mobile = :mobile,
  role = :role, status = :status
WHERE workspace_id = :workspace_id AND id = :user_id;
UPDATE users SET password_hash = :password_hash
WHERE workspace_id = :workspace_id AND id = :user_id;

Q08: Business directory. For other sorts, whitelist ORDER BY in application code.
SELECT b.id, b.name, b.industry, b.area, b.city, b.pin, b.website,
       b.website_condition, b.owner_id, u.name AS owner_name,
       COUNT(DISTINCT o.id) AS opportunity_count,
       COUNT(DISTINCT c.id) AS contact_count
FROM businesses b LEFT JOIN users u ON u.id = b.owner_id AND u.workspace_id = b.workspace_id
LEFT JOIN opportunities o ON o.business_id = b.id AND o.workspace_id = b.workspace_id
LEFT JOIN contacts c ON c.business_id = b.id AND c.workspace_id = b.workspace_id
WHERE b.workspace_id = :workspace_id
  AND (:search IS NULL OR b.name LIKE CONCAT('%', :search, '%')
       OR b.industry LIKE CONCAT('%', :search, '%') OR b.area LIKE CONCAT('%', :search, '%'))
  AND (:industry IS NULL OR b.industry = :industry)
  AND (:city IS NULL OR b.city = :city)
  AND (:condition IS NULL OR b.website_condition = :condition)
GROUP BY b.id, b.name, b.industry, b.area, b.city, b.pin, b.website,
         b.website_condition, b.owner_id, u.name
ORDER BY b.name ASC, b.id ASC LIMIT :limit OFFSET :offset;
SELECT COUNT(*) AS total FROM businesses b WHERE b.workspace_id = :workspace_id
  AND (:search IS NULL OR b.name LIKE CONCAT('%', :search, '%')
       OR b.industry LIKE CONCAT('%', :search, '%') OR b.area LIKE CONCAT('%', :search, '%'))
  AND (:industry IS NULL OR b.industry = :industry)
  AND (:city IS NULL OR b.city = :city)
  AND (:condition IS NULL OR b.website_condition = :condition);
Q09: Search business selector for follow-up form.
SELECT id, name, area, city FROM businesses
WHERE workspace_id = :workspace_id AND name LIKE CONCAT('%', :search, '%')
ORDER BY name LIMIT 20;
Q10: Business detail; load contacts, sources, audits, opportunities separately.
SELECT b.*, u.name AS owner_name FROM businesses b
LEFT JOIN users u ON u.workspace_id = b.workspace_id AND u.id = b.owner_id
WHERE b.workspace_id = :workspace_id AND b.id = :business_id;
SELECT c.id, c.channel, c.value, c.verified, c.verified_at, s.provider, s.source_url
FROM contacts c LEFT JOIN sources s ON s.id = c.source_id AND s.workspace_id = c.workspace_id
WHERE c.workspace_id = :workspace_id AND c.business_id = :business_id ORDER BY c.id;
SELECT s.id, s.provider, s.source_url, s.retrieved_at FROM business_sources bs
JOIN sources s ON s.id = bs.source_id AND s.workspace_id = bs.workspace_id
WHERE bs.workspace_id = :workspace_id AND bs.business_id = :business_id;
Q11: Upsert discovered business using a non-null canonical_key when available.
INSERT INTO businesses (workspace_id, canonical_key, name, industry, area, city,
  state, country, pin, website, website_condition, last_discovered_at)
VALUES (:workspace_id, :canonical_key, :name, :industry, :area, :city,
  :state, :country, :pin, :website, :website_condition, UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE name = VALUES(name), industry = VALUES(industry),
  area = VALUES(area), city = VALUES(city), website = VALUES(website),
  website_condition = VALUES(website_condition), last_discovered_at = UTC_TIMESTAMP(6);
Q12: Edit business and assign owner (owner belongs to same workspace via FK).
UPDATE businesses SET name = :name, industry = :industry, area = :area,
  city = :city, pin = :pin, website = :website,
  website_condition = :website_condition, owner_id = :owner_id
WHERE workspace_id = :workspace_id AND id = :business_id;
Q13: Create contact and attach provenance.
INSERT INTO contacts (workspace_id, business_id, source_id, channel, value, verified, verified_at)
VALUES (:workspace_id, :business_id, :source_id, :channel, :value, :verified, :verified_at);

Q14: Create manual/scheduled search. Manual frequency/next_run_at are NULL.
INSERT INTO discovery_searches (workspace_id, created_by, name, search_type,
 country, state, city, area, pin, category, keywords, service, provider_key,
 result_limit, frequency, enabled, next_run_at)
VALUES (:workspace_id, :created_by, :name, :search_type,
 :country, :state, :city, :area, :pin, :category, :keywords, :service, :provider_key,
 :result_limit, :frequency, :enabled, :next_run_at);
Q15: Queue a run; update state as worker progresses.
INSERT INTO discovery_runs (workspace_id, search_id, status) VALUES (:workspace_id, :search_id, 'queued');
UPDATE discovery_runs SET status = 'running', started_at = UTC_TIMESTAMP(6)
WHERE workspace_id = :workspace_id AND id = :run_id AND status = 'queued';
UPDATE discovery_runs SET status = :status, result_count = :result_count,
 qualified_count = :qualified_count, error_message = :error_message,
 completed_at = UTC_TIMESTAMP(6)
WHERE workspace_id = :workspace_id AND id = :run_id AND status = 'running';
Q16: Add result idempotently; finalize counts from result rows inside same transaction.
INSERT INTO discovery_run_results (workspace_id, run_id, business_id, is_qualified)
VALUES (:workspace_id, :run_id, :business_id, :is_qualified)
ON DUPLICATE KEY UPDATE is_qualified = VALUES(is_qualified);
UPDATE discovery_runs r SET
 result_count = (SELECT COUNT(*) FROM discovery_run_results x WHERE x.run_id = r.id),
 qualified_count = (SELECT COUNT(*) FROM discovery_run_results x WHERE x.run_id = r.id AND x.is_qualified = TRUE)
WHERE r.workspace_id = :workspace_id AND r.id = :run_id;
Q17: Discovery history and result review.
SELECT r.*, s.name, s.search_type, s.provider_key, u.name AS creator_name
FROM discovery_runs r JOIN discovery_searches s ON s.id = r.search_id
LEFT JOIN users u ON u.id = s.created_by AND u.workspace_id = s.workspace_id
WHERE r.workspace_id = :workspace_id AND (:status IS NULL OR r.status = :status)
ORDER BY r.created_at DESC, r.id DESC LIMIT :limit OFFSET :offset;
SELECT b.id, b.name, b.industry, b.area, b.city, x.is_qualified
FROM discovery_run_results x JOIN businesses b ON b.id = x.business_id
WHERE x.workspace_id = :workspace_id AND x.run_id = :run_id
ORDER BY b.name LIMIT :limit OFFSET :offset;
Q18: Scheduled searches list, edit, pause/resume, and due work.
SELECT * FROM discovery_searches WHERE workspace_id = :workspace_id
 AND search_type = 'scheduled' ORDER BY enabled DESC, next_run_at, id;
UPDATE discovery_searches SET name = :name, country = :country, state = :state,
 city = :city, area = :area, pin = :pin, category = :category,
 keywords = :keywords, service = :service, provider_key = :provider_key,
 result_limit = :result_limit, frequency = :frequency, next_run_at = :next_run_at
WHERE workspace_id = :workspace_id AND id = :search_id AND search_type = 'scheduled';
UPDATE discovery_searches SET enabled = :enabled
WHERE workspace_id = :workspace_id AND id = :search_id AND search_type = 'scheduled';
SELECT id FROM discovery_searches WHERE search_type = 'scheduled' AND enabled = TRUE
 AND next_run_at <= UTC_TIMESTAMP(6) ORDER BY next_run_at LIMIT :batch_size FOR UPDATE SKIP LOCKED;

Q19: Create audit, findings, evidence and link findings to opportunities in a transaction.
INSERT INTO audits (workspace_id, business_id, service, status, audited_at, summary)
VALUES (:workspace_id, :business_id, :service, :status, :audited_at, :summary);
INSERT INTO findings (workspace_id, audit_id, title, severity, recommendation)
VALUES (:workspace_id, :audit_id, :title, :severity, :recommendation);
INSERT INTO evidence (workspace_id, finding_id, source_id, summary,
 observation_state, confidence, observed_at)
VALUES (:workspace_id, :finding_id, :source_id, :summary,
 :observation_state, :confidence, :observed_at);
INSERT INTO opportunity_findings (workspace_id, opportunity_id, finding_id)
VALUES (:workspace_id, :opportunity_id, :finding_id);
Q20: Intelligence report list with pagination.
SELECT a.id, a.business_id, b.name AS business_name, a.service, a.status,
 a.audited_at, a.created_at, COUNT(f.id) AS finding_count
FROM audits a JOIN businesses b ON b.id = a.business_id AND b.workspace_id = a.workspace_id
LEFT JOIN findings f ON f.audit_id = a.id AND f.workspace_id = a.workspace_id
WHERE a.workspace_id = :workspace_id
 AND (:service IS NULL OR a.service = :service)
 AND (:status IS NULL OR a.status = :status)
GROUP BY a.id, a.business_id, b.name, a.service, a.status, a.audited_at, a.created_at
ORDER BY a.created_at DESC, a.id DESC LIMIT :limit OFFSET :offset;
SELECT COUNT(*) AS total FROM audits a WHERE a.workspace_id = :workspace_id
 AND (:service IS NULL OR a.service = :service)
 AND (:status IS NULL OR a.status = :status);
Q21: Report detail with finding evidence, source, confidence and freshness.
SELECT f.id AS finding_id, f.title, f.severity, f.recommendation,
 e.id AS evidence_id, e.summary AS evidence_summary, e.observation_state,
 e.confidence, e.observed_at, s.provider, s.source_url, s.retrieved_at
FROM findings f LEFT JOIN evidence e ON e.finding_id = f.id AND e.workspace_id = f.workspace_id
LEFT JOIN sources s ON s.id = e.source_id AND s.workspace_id = e.workspace_id
WHERE f.workspace_id = :workspace_id AND f.audit_id = :audit_id
ORDER BY FIELD(f.severity,'critical','high','medium','low','info'), f.id, e.id;
Q22: Business audit pagination.
SELECT id, service, status, summary, audited_at, created_at FROM audits
WHERE workspace_id = :workspace_id AND business_id = :business_id
ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset;
SELECT COUNT(*) AS total FROM audits
WHERE workspace_id = :workspace_id AND business_id = :business_id;

Q23: Opportunity list: default :status = 'new'; NULL means all statuses.
SELECT o.id, o.business_id, b.name AS business_name, o.service, o.score,
 o.confidence, o.status, o.owner_id, u.name AS owner_name, o.analyzed_at
FROM opportunities o JOIN businesses b ON b.id = o.business_id AND b.workspace_id = o.workspace_id
LEFT JOIN users u ON u.id = o.owner_id AND u.workspace_id = o.workspace_id
WHERE o.workspace_id = :workspace_id
 AND (:status IS NULL OR o.status = :status)
 AND (:service IS NULL OR o.service = :service)
 AND (:owner_id IS NULL OR o.owner_id = :owner_id)
 AND (:min_score IS NULL OR o.score >= :min_score)
 AND (:search IS NULL OR b.name LIKE CONCAT('%', :search, '%'))
ORDER BY o.score DESC, o.id DESC LIMIT :limit OFFSET :offset;
SELECT COUNT(*) AS total FROM opportunities o
JOIN businesses b ON b.id = o.business_id AND b.workspace_id = o.workspace_id
WHERE o.workspace_id = :workspace_id
 AND (:status IS NULL OR o.status = :status)
 AND (:service IS NULL OR o.service = :service)
 AND (:owner_id IS NULL OR o.owner_id = :owner_id)
 AND (:min_score IS NULL OR o.score >= :min_score)
 AND (:search IS NULL OR b.name LIKE CONCAT('%', :search, '%'));
Q24: Opportunity detail, score factors, findings; also use Q10 contacts.
SELECT o.*, b.name AS business_name, b.area, b.city, b.website,
 u.name AS owner_name FROM opportunities o
JOIN businesses b ON b.id = o.business_id AND b.workspace_id = o.workspace_id
LEFT JOIN users u ON u.id = o.owner_id AND u.workspace_id = o.workspace_id
WHERE o.workspace_id = :workspace_id AND o.id = :opportunity_id;
SELECT factor_key, points, explanation FROM opportunity_score_factors
WHERE workspace_id = :workspace_id AND opportunity_id = :opportunity_id ORDER BY id;
SELECT f.id, f.title, f.severity, f.recommendation FROM opportunity_findings x
JOIN findings f ON f.id = x.finding_id AND f.workspace_id = x.workspace_id
WHERE x.workspace_id = :workspace_id AND x.opportunity_id = :opportunity_id;
Q25: Create or refresh one service opportunity per business.
INSERT INTO opportunities (workspace_id, business_id, service, score, confidence, analyzed_at)
VALUES (:workspace_id, :business_id, :service, :score, :confidence, UTC_TIMESTAMP(6))
ON DUPLICATE KEY UPDATE score = VALUES(score), confidence = VALUES(confidence),
 analyzed_at = UTC_TIMESTAMP(6);
Q26: Stage transition and assignment. Wrap each update plus activity insert in a transaction.
UPDATE opportunities SET status = :new_status
WHERE workspace_id = :workspace_id AND id = :opportunity_id AND status = :expected_status;
UPDATE opportunities SET owner_id = :owner_id
WHERE workspace_id = :workspace_id AND id = :opportunity_id;
INSERT INTO activities (workspace_id, business_id, opportunity_id, user_id, kind, summary, metadata)
VALUES (:workspace_id, :business_id, :opportunity_id, :actor_id,
 :kind, :summary, :metadata_json);
Q27: Pipeline stage counts and values.
SELECT status, COUNT(*) AS opportunity_count, AVG(score) AS average_score
FROM opportunities WHERE workspace_id = :workspace_id GROUP BY status;

Q28: Follow-up queue. Status is computed: completed, overdue, or upcoming.
SELECT f.*, b.name AS business_name, u.name AS owner_name,
 CASE WHEN f.completed_at IS NOT NULL THEN 'completed'
      WHEN f.due_at < UTC_TIMESTAMP(6) THEN 'overdue' ELSE 'upcoming' END AS status
FROM follow_ups f JOIN businesses b ON b.id = f.business_id AND b.workspace_id = f.workspace_id
JOIN users u ON u.id = f.owner_id AND u.workspace_id = f.workspace_id
WHERE f.workspace_id = :workspace_id
 AND (:owner_id IS NULL OR f.owner_id = :owner_id)
 AND (:business_id IS NULL OR f.business_id = :business_id)
 AND (:status IS NULL OR
      (:status = 'completed' AND f.completed_at IS NOT NULL) OR
      (:status = 'overdue' AND f.completed_at IS NULL AND f.due_at < UTC_TIMESTAMP(6)) OR
      (:status = 'upcoming' AND f.completed_at IS NULL AND f.due_at >= UTC_TIMESTAMP(6)))
ORDER BY f.due_at ASC, f.id ASC LIMIT :limit OFFSET :offset;
Q29: Calendar range and follow-up detail.
SELECT f.*, b.name AS business_name FROM follow_ups f
JOIN businesses b ON b.id = f.business_id AND b.workspace_id = f.workspace_id
WHERE f.workspace_id = :workspace_id AND f.due_at >= :from_utc AND f.due_at < :to_utc
ORDER BY f.due_at, f.id;
SELECT * FROM follow_ups WHERE workspace_id = :workspace_id AND id = :follow_up_id;
Q30: Create, edit notes/status, reschedule, complete and reopen.
INSERT INTO follow_ups (workspace_id, business_id, opportunity_id, owner_id,
 created_by, title, notes, due_at)
VALUES (:workspace_id, :business_id, :opportunity_id, :owner_id,
 :actor_id, :title, :notes, :due_at);
UPDATE follow_ups SET title = :title, notes = :notes, owner_id = :owner_id,
 due_at = :due_at, completed_at = :completed_at
WHERE workspace_id = :workspace_id AND id = :follow_up_id;
UPDATE follow_ups SET due_at = :new_due_at, completed_at = NULL
WHERE workspace_id = :workspace_id AND id = :follow_up_id;
UPDATE follow_ups SET completed_at = UTC_TIMESTAMP(6)
WHERE workspace_id = :workspace_id AND id = :follow_up_id AND completed_at IS NULL;
UPDATE follow_ups SET completed_at = NULL
WHERE workspace_id = :workspace_id AND id = :follow_up_id;

Q31: Outreach drafts, editing, and human approval. Editing resets approval.
SELECT * FROM outreach_drafts WHERE workspace_id = :workspace_id
 AND opportunity_id = :opportunity_id ORDER BY updated_at DESC;
INSERT INTO outreach_drafts (workspace_id, business_id, opportunity_id,
 created_by, channel, language, subject, body)
VALUES (:workspace_id, :business_id, :opportunity_id,
 :actor_id, :channel, :language, :subject, :body);
UPDATE outreach_drafts SET subject = :subject, body = :body,
 approval_status = 'draft', approved_by = NULL, approved_at = NULL
WHERE workspace_id = :workspace_id AND id = :draft_id;
UPDATE outreach_drafts SET approval_status = 'pending'
WHERE workspace_id = :workspace_id AND id = :draft_id AND approval_status = 'draft';
UPDATE outreach_drafts SET approval_status = :decision, approved_by = :admin_id,
 approved_at = CASE WHEN :decision = 'approved' THEN UTC_TIMESTAMP(6) ELSE NULL END
WHERE workspace_id = :workspace_id AND id = :draft_id AND approval_status = 'pending';

Q32: Automation rules and executions.
SELECT * FROM automation_rules WHERE workspace_id = :workspace_id ORDER BY name;
INSERT INTO automation_rules (workspace_id, name, trigger_key, action_key,
 configuration, enabled, created_by)
VALUES (:workspace_id, :name, :trigger_key, :action_key,
 :configuration_json, :enabled, :actor_id);
UPDATE automation_rules SET enabled = :enabled
WHERE workspace_id = :workspace_id AND id = :rule_id;
INSERT INTO automation_executions (workspace_id, rule_id, status)
VALUES (:workspace_id, :rule_id, 'queued');
UPDATE automation_executions SET status = :status, result_detail = :result_detail,
 error_message = :error_message, completed_at = UTC_TIMESTAMP(6)
WHERE workspace_id = :workspace_id AND id = :execution_id;
SELECT e.*, r.name AS rule_name FROM automation_executions e
JOIN automation_rules r ON r.id = e.rule_id AND r.workspace_id = e.workspace_id
WHERE e.workspace_id = :workspace_id ORDER BY e.created_at DESC, e.id DESC
LIMIT :limit OFFSET :offset;

Q33: Integration status and usage recording.
SELECT i.id, i.provider_key, i.name, i.purpose, i.status, i.unit_cost,
 COALESCE(SUM(u.requests),0) AS requests
FROM integration_accounts i LEFT JOIN usage_records u
 ON u.integration_id = i.id AND u.workspace_id = i.workspace_id
WHERE i.workspace_id = :workspace_id
GROUP BY i.id, i.provider_key, i.name, i.purpose, i.status, i.unit_cost;
UPDATE integration_accounts SET status = :status, last_checked_at = UTC_TIMESTAMP(6)
WHERE workspace_id = :workspace_id AND id = :integration_id;
INSERT INTO usage_records (workspace_id, integration_id, discovery_run_id,
 audit_id, opportunity_id, requests, unit_cost, recorded_at)
VALUES (:workspace_id, :integration_id, :run_id,
 :audit_id, :opportunity_id, :requests, :unit_cost, UTC_TIMESTAMP(6));
Q34: Monthly usage, provider costs, budget; display currency from configuration.
SELECT i.provider_key, SUM(u.requests) AS requests, SUM(u.total_cost) AS cost
FROM usage_records u JOIN integration_accounts i
 ON i.id = u.integration_id AND i.workspace_id = u.workspace_id
WHERE u.workspace_id = :workspace_id AND u.recorded_at >= :month_start_utc
 AND u.recorded_at < :next_month_start_utc GROUP BY i.provider_key;
SELECT monthly_budget FROM workspaces WHERE id = :workspace_id;
Q35: Cost per discovery, audit, and qualified opportunity.
SELECT COUNT(DISTINCT r.id) AS discoveries,
 COALESCE(SUM(u.total_cost),0) / NULLIF(COUNT(DISTINCT r.id),0) AS cost_per_discovery
FROM discovery_runs r LEFT JOIN usage_records u ON u.discovery_run_id = r.id
WHERE r.workspace_id = :workspace_id AND r.created_at >= :from_utc AND r.created_at < :to_utc;
SELECT a.id, COALESCE(SUM(u.total_cost),0) AS audit_cost FROM audits a
LEFT JOIN usage_records u ON u.audit_id = a.id AND u.workspace_id = a.workspace_id
WHERE a.workspace_id = :workspace_id GROUP BY a.id;
SELECT COUNT(DISTINCT o.id) AS qualified_opportunities,
 COALESCE(SUM(u.total_cost),0) / NULLIF(COUNT(DISTINCT o.id),0) AS cost_per_qualified
FROM opportunities o LEFT JOIN usage_records u ON u.opportunity_id = o.id
WHERE o.workspace_id = :workspace_id AND o.status IN
 ('qualified','contacted','interested','negotiation','converted');

Q36: Workspace settings and budget (admin only).
SELECT * FROM workspaces WHERE id = :workspace_id;
UPDATE workspaces SET name = :name, timezone = :timezone,
 daily_digest = :daily_digest, overdue_alerts = :overdue_alerts,
 require_outreach_approval = :require_approval, session_minutes = :session_minutes,
 retention_days = :retention_days, monthly_budget = :monthly_budget
WHERE id = :workspace_id;
Q37: Notifications dropdown, unread count, mark read.
SELECT id, type, title, body, target_path, read_at, created_at FROM notifications
WHERE workspace_id = :workspace_id AND user_id = :user_id
ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset;
SELECT COUNT(*) AS unread_count FROM notifications
WHERE workspace_id = :workspace_id AND user_id = :user_id AND read_at IS NULL;
UPDATE notifications SET read_at = UTC_TIMESTAMP(6)
WHERE workspace_id = :workspace_id AND user_id = :user_id
 AND id = :notification_id AND read_at IS NULL;
Q38: Audit log insert and paginated read. Keep writes append-only.
INSERT INTO audit_logs (workspace_id, actor_user_id, action, entity_type,
 entity_id, detail, result, ip_address)
VALUES (:workspace_id, :actor_id, :action, :entity_type,
 :entity_id, :detail_json, :result, INET6_ATON(:ip_address));
SELECT l.*, u.name AS actor_name FROM audit_logs l
LEFT JOIN users u ON u.id = l.actor_user_id AND u.workspace_id = l.workspace_id
WHERE l.workspace_id = :workspace_id
 AND (:actor_id IS NULL OR l.actor_user_id = :actor_id)
 AND (:result IS NULL OR l.result = :result)
ORDER BY l.created_at DESC, l.id DESC LIMIT :limit OFFSET :offset;
SELECT COUNT(*) AS total FROM audit_logs l WHERE l.workspace_id = :workspace_id
 AND (:actor_id IS NULL OR l.actor_user_id = :actor_id)
 AND (:result IS NULL OR l.result = :result);
Q39: Paginated business activity history.
SELECT a.id, a.kind, a.summary, a.metadata, a.created_at,
 u.name AS actor_name, a.opportunity_id FROM activities a
LEFT JOIN users u ON u.id = a.user_id AND u.workspace_id = a.workspace_id
WHERE a.workspace_id = :workspace_id AND a.business_id = :business_id
ORDER BY a.created_at DESC, a.id DESC LIMIT :limit OFFSET :offset;
SELECT COUNT(*) AS total FROM activities
WHERE workspace_id = :workspace_id AND business_id = :business_id;

Q40: Overview KPIs, discovery trend, service mix, pipeline, industry/location mix.
SELECT COUNT(*) AS businesses FROM businesses WHERE workspace_id = :workspace_id;
SELECT COUNT(*) AS opportunities, SUM(status = 'new') AS new_opportunities,
 SUM(status = 'converted') AS converted FROM opportunities WHERE workspace_id = :workspace_id;
SELECT COUNT(*) AS overdue_follow_ups FROM follow_ups WHERE workspace_id = :workspace_id
 AND completed_at IS NULL AND due_at < UTC_TIMESTAMP(6);
SELECT DATE(created_at) AS day, COUNT(*) AS runs, SUM(result_count) AS discoveries
FROM discovery_runs WHERE workspace_id = :workspace_id
 AND created_at >= :from_utc AND created_at < :to_utc
GROUP BY DATE(created_at) ORDER BY day;
SELECT service, COUNT(*) AS opportunity_count FROM opportunities
WHERE workspace_id = :workspace_id GROUP BY service;
SELECT status, COUNT(*) AS opportunity_count FROM opportunities
WHERE workspace_id = :workspace_id GROUP BY status;
SELECT industry, COUNT(*) AS business_count FROM businesses
WHERE workspace_id = :workspace_id GROUP BY industry ORDER BY business_count DESC;
SELECT area, COUNT(*) AS business_count FROM businesses
WHERE workspace_id = :workspace_id GROUP BY area ORDER BY business_count DESC;
SELECT r.id, s.name, r.status, r.result_count, r.created_at FROM discovery_runs r
JOIN discovery_searches s ON s.id = r.search_id WHERE r.workspace_id = :workspace_id
ORDER BY r.created_at DESC, r.id DESC LIMIT 5;
SELECT f.id, f.title, f.due_at, b.name AS business_name FROM follow_ups f
JOIN businesses b ON b.id = f.business_id WHERE f.workspace_id = :workspace_id
 AND f.completed_at IS NULL ORDER BY f.due_at, f.id LIMIT 5;

Q41: Category options.
SELECT id, name FROM business_categories WHERE workspace_id = :workspace_id
 AND is_active = TRUE ORDER BY name;
INSERT INTO business_categories (workspace_id, name) VALUES (:workspace_id, :name);

Q42: Retention maintenance (schedule only after backup and policy review).
DELETE FROM notifications WHERE workspace_id = :workspace_id
 AND read_at IS NOT NULL AND created_at < :cutoff_utc;
-- Archive audit logs externally before any retention deletion.
*/

