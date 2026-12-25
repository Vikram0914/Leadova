<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// MySQL 8 schema. This migration is the source of truth; db.sql is a planning/query reference.
return new class extends Migration {
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE workspaces (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE users (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE password_reset_tokens (
  email VARCHAR(254) NOT NULL,
  token VARCHAR(255) NOT NULL,
  created_at DATETIME(6) NULL,
  PRIMARY KEY (email)
) ENGINE=InnoDB;
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE business_categories (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  UNIQUE KEY uq_category_name (workspace_id, name),
  UNIQUE KEY uq_category_workspace_id (workspace_id, id),
  CONSTRAINT fk_category_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB;
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE integration_accounts (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE sources (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE businesses (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE business_sources (
  workspace_id BIGINT UNSIGNED NOT NULL,
  business_id BIGINT UNSIGNED NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (business_id, source_id),
  KEY idx_business_sources_source (workspace_id, source_id),
  CONSTRAINT fk_business_sources_business FOREIGN KEY (workspace_id, business_id) REFERENCES businesses(workspace_id, id) ON DELETE CASCADE,
  CONSTRAINT fk_business_sources_source FOREIGN KEY (workspace_id, source_id) REFERENCES sources(workspace_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE contacts (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE discovery_searches (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE discovery_runs (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE discovery_run_results (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE audits (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE findings (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE evidence (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE opportunities (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE opportunity_findings (
  workspace_id BIGINT UNSIGNED NOT NULL,
  opportunity_id BIGINT UNSIGNED NOT NULL,
  finding_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (opportunity_id, finding_id),
  KEY idx_opportunity_findings_finding (workspace_id, finding_id),
  CONSTRAINT fk_of_opportunity FOREIGN KEY (workspace_id, opportunity_id) REFERENCES opportunities(workspace_id, id) ON DELETE CASCADE,
  CONSTRAINT fk_of_finding FOREIGN KEY (workspace_id, finding_id) REFERENCES findings(workspace_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE opportunity_score_factors (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  opportunity_id BIGINT UNSIGNED NOT NULL,
  factor_key VARCHAR(80) NOT NULL,
  points SMALLINT NOT NULL,
  explanation VARCHAR(500) NOT NULL,
  UNIQUE KEY uq_score_factor (opportunity_id, factor_key),
  CONSTRAINT fk_score_opportunity FOREIGN KEY (workspace_id, opportunity_id) REFERENCES opportunities(workspace_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE activities (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE follow_ups (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE outreach_drafts (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE automation_rules (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE automation_executions (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE usage_records (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE notifications (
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
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE audit_logs (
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
SQL);

    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('usage_records');
        Schema::dropIfExists('automation_executions');
        Schema::dropIfExists('automation_rules');
        Schema::dropIfExists('outreach_drafts');
        Schema::dropIfExists('follow_ups');
        Schema::dropIfExists('activities');
        Schema::dropIfExists('opportunity_score_factors');
        Schema::dropIfExists('opportunity_findings');
        Schema::dropIfExists('opportunities');
        Schema::dropIfExists('evidence');
        Schema::dropIfExists('findings');
        Schema::dropIfExists('audits');
        Schema::dropIfExists('discovery_run_results');
        Schema::dropIfExists('discovery_runs');
        Schema::dropIfExists('discovery_searches');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('business_sources');
        Schema::dropIfExists('businesses');
        Schema::dropIfExists('sources');
        Schema::dropIfExists('integration_accounts');
        Schema::dropIfExists('business_categories');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
        Schema::dropIfExists('workspaces');
    }
};
