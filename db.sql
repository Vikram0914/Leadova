-- Leadova MySQL 8.4 schema snapshot generated from Laravel migrations.
-- Migrations SHA-256: d6eec843d872b4847e454a84bf722f16d6b73c8b5ee229686404ae238c687177
-- Tables: 55 (including Laravel infrastructure and migrations).
-- Source of truth: backend/database/migrations. Regenerate after migration changes.
-- No application data or credentials are included.
-- Do not import this file into a Laravel-managed database; run php artisan migrate.

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activities` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `opportunity_id` bigint unsigned DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `kind` enum('note','call','email','assignment','stage','follow-up','draft','system') NOT NULL,
  `summary` text NOT NULL,
  `metadata` json DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  KEY `idx_activity_business` (`workspace_id`,`business_id`,`created_at` DESC,`id` DESC),
  KEY `idx_activity_user` (`workspace_id`,`user_id`,`created_at` DESC),
  KEY `fk_activity_opportunity` (`workspace_id`,`opportunity_id`),
  CONSTRAINT `fk_activity_business` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `fk_activity_opportunity` FOREIGN KEY (`workspace_id`, `opportunity_id`) REFERENCES `opportunities` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_activity_user` FOREIGN KEY (`workspace_id`, `user_id`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ai_interpretations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `opportunity_id` bigint unsigned NOT NULL,
  `requested_by` bigint unsigned NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued',
  `model` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `schema_version` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'selection-v1',
  `evidence_ids` json DEFAULT NULL,
  `next_action` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `explanation` text COLLATE utf8mb4_unicode_ci,
  `score_snapshot` tinyint unsigned DEFAULT NULL,
  `score_rule_version` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `input_tokens` int unsigned NOT NULL DEFAULT '0',
  `output_tokens` int unsigned NOT NULL DEFAULT '0',
  `error_code` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime(6) NOT NULL,
  `completed_at` datetime(6) DEFAULT NULL,
  `evidence_refs` json DEFAULT NULL,
  `input_price_per_1000` decimal(12,6) DEFAULT NULL,
  `output_price_per_1000` decimal(12,6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ai_interpretation_opportunity` (`workspace_id`,`opportunity_id`,`created_at`),
  KEY `idx_ai_interpretation_daily` (`workspace_id`,`created_at`),
  KEY `ai_interpretations_workspace_id_business_id_foreign` (`workspace_id`,`business_id`),
  KEY `ai_interpretations_requested_by_foreign` (`requested_by`),
  CONSTRAINT `ai_interpretations_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `ai_interpretations_workspace_id_business_id_foreign` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `ai_interpretations_workspace_id_opportunity_id_foreign` FOREIGN KEY (`workspace_id`, `opportunity_id`) REFERENCES `opportunities` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `actor_user_id` bigint unsigned DEFAULT NULL,
  `action` varchar(120) NOT NULL,
  `entity_type` varchar(80) NOT NULL,
  `entity_id` bigint unsigned DEFAULT NULL,
  `detail` json DEFAULT NULL,
  `result` enum('success','error') NOT NULL DEFAULT 'success',
  `ip_address` varbinary(16) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  KEY `idx_audit_log_history` (`workspace_id`,`created_at` DESC,`id` DESC),
  KEY `idx_audit_log_actor` (`workspace_id`,`actor_user_id`,`created_at` DESC),
  CONSTRAINT `fk_audit_log_actor` FOREIGN KEY (`workspace_id`, `actor_user_id`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_audit_log_workspace` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `audits` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `service` enum('website','seo','business-profile','google-ads','meta-ads') NOT NULL,
  `status` enum('queued','running','complete','partial','failed') NOT NULL DEFAULT 'queued',
  `summary` text,
  `audited_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `error_code` varchar(80) DEFAULT NULL,
  `error_message` text,
  `started_at` datetime(6) DEFAULT NULL,
  `completed_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_audit_workspace_id` (`workspace_id`,`id`),
  KEY `idx_audit_business` (`workspace_id`,`business_id`,`created_at` DESC,`id` DESC),
  KEY `idx_audit_service` (`workspace_id`,`service`,`created_at` DESC),
  CONSTRAINT `fk_audit_business` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `automation_executions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `rule_id` bigint unsigned NOT NULL,
  `status` enum('queued','running','success','error') NOT NULL DEFAULT 'queued',
  `result_detail` text,
  `error_message` text,
  `started_at` datetime(6) DEFAULT NULL,
  `completed_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `event_key` varchar(180) DEFAULT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `next_attempt_at` datetime(6) DEFAULT NULL,
  `event_payload` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_automation_event` (`rule_id`,`event_key`),
  KEY `idx_execution_history` (`workspace_id`,`created_at` DESC,`id` DESC),
  KEY `fk_execution_rule` (`workspace_id`,`rule_id`),
  CONSTRAINT `fk_execution_rule` FOREIGN KEY (`workspace_id`, `rule_id`) REFERENCES `automation_rules` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `automation_rules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `name` varchar(160) NOT NULL,
  `trigger_key` varchar(100) NOT NULL,
  `action_key` varchar(100) NOT NULL,
  `configuration` json DEFAULT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rule_workspace_id` (`workspace_id`,`id`),
  KEY `idx_rule_enabled` (`workspace_id`,`enabled`),
  KEY `fk_rule_creator` (`workspace_id`,`created_by`),
  CONSTRAINT `fk_rule_creator` FOREIGN KEY (`workspace_id`, `created_by`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_rule_workspace` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `browser_inspections` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `requested_by` bigint unsigned NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued',
  `page_limit` tinyint unsigned NOT NULL,
  `pages_inspected` tinyint unsigned NOT NULL DEFAULT '0',
  `blocked_requests` smallint unsigned NOT NULL DEFAULT '0',
  `error_code` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_message` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `started_at` datetime(6) DEFAULT NULL,
  `completed_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_browser_business` (`workspace_id`,`business_id`,`created_at`),
  KEY `browser_inspections_requested_by_foreign` (`requested_by`),
  CONSTRAINT `browser_inspections_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `browser_inspections_workspace_id_business_id_foreign` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `browser_page_observations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `inspection_id` bigint unsigned NOT NULL,
  `url` varchar(2048) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `headings` json NOT NULL,
  `visible_text` text COLLATE utf8mb4_unicode_ci,
  `links` json NOT NULL,
  `contact_forms` smallint unsigned NOT NULL DEFAULT '0',
  `viewport` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `retrieved_at` datetime(6) NOT NULL,
  `created_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `browser_page_observations_inspection_id_foreign` (`inspection_id`),
  CONSTRAINT `browser_page_observations_inspection_id_foreign` FOREIGN KEY (`inspection_id`) REFERENCES `browser_inspections` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_aliases` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `provider_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `external_id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_alias_identity` (`workspace_id`,`provider_key`,`external_id`),
  KEY `fk_alias_business` (`workspace_id`,`business_id`),
  CONSTRAINT `fk_alias_business` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_category_name` (`workspace_id`,`name`),
  UNIQUE KEY `uq_category_workspace_id` (`workspace_id`,`id`),
  CONSTRAINT `fk_category_workspace` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_enrichments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `provider_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued',
  `result` json DEFAULT NULL,
  `error_code` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `source_url` varchar(2048) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `license_reference` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `retrieved_at` datetime(6) DEFAULT NULL,
  `expires_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_business_enrichments` (`workspace_id`,`business_id`,`provider_key`,`created_at`),
  CONSTRAINT `fk_enrichment_business` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_field_observations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `source_id` bigint unsigned DEFAULT NULL,
  `field_name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `field_value` text COLLATE utf8mb4_unicode_ci,
  `correction_state` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unreviewed',
  `retrieved_at` datetime(6) NOT NULL,
  `retention_expires_at` datetime(6) DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_field_observation` (`workspace_id`,`business_id`,`field_name`),
  KEY `business_field_observations_workspace_id_source_id_foreign` (`workspace_id`,`source_id`),
  CONSTRAINT `business_field_observations_workspace_id_business_id_foreign` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `business_field_observations_workspace_id_source_id_foreign` FOREIGN KEY (`workspace_id`, `source_id`) REFERENCES `sources` (`workspace_id`, `id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_intent_signals` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `created_by` bigint unsigned NOT NULL,
  `signal_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_url` varchar(2048) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_name` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `license_reference` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `observed_on` date NOT NULL,
  `evidence_note` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `confidence` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_intent_business_date` (`workspace_id`,`business_id`,`observed_on`),
  KEY `business_intent_signals_created_by_foreign` (`created_by`),
  CONSTRAINT `business_intent_signals_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `business_intent_signals_workspace_id_business_id_foreign` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_merge_reviews` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `candidate_business_id` bigint unsigned NOT NULL,
  `existing_business_id` bigint unsigned NOT NULL,
  `status` enum('pending','merged','separate') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `match_evidence` json DEFAULT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` datetime(6) DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_merge_review_queue` (`workspace_id`,`status`,`created_at`),
  KEY `fk_merge_candidate` (`workspace_id`,`candidate_business_id`),
  KEY `fk_merge_existing` (`workspace_id`,`existing_business_id`),
  KEY `fk_merge_reviewer` (`workspace_id`,`reviewed_by`),
  CONSTRAINT `fk_merge_candidate` FOREIGN KEY (`workspace_id`, `candidate_business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_merge_existing` FOREIGN KEY (`workspace_id`, `existing_business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_merge_reviewer` FOREIGN KEY (`workspace_id`, `reviewed_by`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `business_sources` (
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `source_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`business_id`,`source_id`),
  KEY `idx_business_sources_source` (`workspace_id`,`source_id`),
  KEY `fk_business_sources_business` (`workspace_id`,`business_id`),
  CONSTRAINT `fk_business_sources_business` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `fk_business_sources_source` FOREIGN KEY (`workspace_id`, `source_id`) REFERENCES `sources` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `businesses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `category_id` bigint unsigned DEFAULT NULL,
  `owner_id` bigint unsigned DEFAULT NULL,
  `name` varchar(200) NOT NULL,
  `canonical_key` varchar(255) DEFAULT NULL COMMENT 'Normalized provider/place identity for deduplication',
  `industry` varchar(120) NOT NULL,
  `area` varchar(120) NOT NULL,
  `city` varchar(120) NOT NULL,
  `state` varchar(120) NOT NULL DEFAULT 'Tamil Nadu',
  `country` varchar(120) NOT NULL DEFAULT 'India',
  `pin` varchar(12) DEFAULT NULL,
  `website` varchar(2048) DEFAULT NULL,
  `website_condition` enum('needs-review','listed','not-listed','unverified') NOT NULL DEFAULT 'unverified',
  `last_discovered_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  `data_state` varchar(20) NOT NULL DEFAULT 'active',
  `full_address` varchar(2048) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_business_workspace_id` (`workspace_id`,`id`),
  UNIQUE KEY `uq_business_canonical` (`workspace_id`,`canonical_key`),
  KEY `idx_business_directory` (`workspace_id`,`city`,`industry`,`name`,`id`),
  KEY `idx_business_owner` (`workspace_id`,`owner_id`,`updated_at`),
  KEY `fk_business_category` (`workspace_id`,`category_id`),
  FULLTEXT KEY `ft_business_search` (`name`,`industry`,`area`,`city`),
  CONSTRAINT `fk_business_category` FOREIGN KEY (`workspace_id`, `category_id`) REFERENCES `business_categories` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_business_owner` FOREIGN KEY (`workspace_id`, `owner_id`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_business_workspace` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_verification_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `contact_id` bigint unsigned NOT NULL,
  `actor_user_id` bigint unsigned NOT NULL,
  `decision` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `method` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `note` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_contact_verification` (`workspace_id`,`contact_id`,`created_at`),
  KEY `contact_verification_events_workspace_id_business_id_foreign` (`workspace_id`,`business_id`),
  KEY `contact_verification_events_contact_id_foreign` (`contact_id`),
  KEY `contact_verification_events_actor_user_id_foreign` (`actor_user_id`),
  CONSTRAINT `contact_verification_events_actor_user_id_foreign` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `contact_verification_events_contact_id_foreign` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `contact_verification_events_workspace_id_business_id_foreign` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `contacts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `source_id` bigint unsigned DEFAULT NULL,
  `channel` enum('phone','email','website-form','social') NOT NULL,
  `value` varchar(2048) NOT NULL,
  `verified` tinyint(1) NOT NULL DEFAULT '0',
  `verified_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  `correction_state` varchar(20) NOT NULL DEFAULT 'unreviewed',
  `retrieved_at` datetime(6) DEFAULT NULL,
  `retention_expires_at` datetime(6) DEFAULT NULL,
  `verified_by` bigint unsigned DEFAULT NULL,
  `verification_method` varchar(40) DEFAULT NULL,
  `verification_note` text,
  PRIMARY KEY (`id`),
  KEY `idx_contacts_business` (`workspace_id`,`business_id`,`channel`),
  KEY `fk_contact_source` (`workspace_id`,`source_id`),
  CONSTRAINT `fk_contact_business` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `fk_contact_source` FOREIGN KEY (`workspace_id`, `source_id`) REFERENCES `sources` (`workspace_id`, `id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cost_reservations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned DEFAULT NULL,
  `run_id` bigint unsigned DEFAULT NULL,
  `kind` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subject_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subject_id` bigint unsigned NOT NULL,
  `reserved_units` int unsigned NOT NULL,
  `actual_units` int unsigned DEFAULT NULL,
  `reserved_cost` decimal(12,4) NOT NULL DEFAULT '0.0000',
  `actual_cost` decimal(12,4) DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'reserved',
  `created_at` datetime(6) NOT NULL,
  `finished_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cost_subject` (`workspace_id`,`kind`,`subject_type`,`subject_id`),
  KEY `idx_cost_period` (`workspace_id`,`kind`,`created_at`),
  KEY `idx_cost_business` (`workspace_id`,`business_id`,`kind`),
  KEY `cost_reservations_business_id_foreign` (`business_id`),
  KEY `cost_reservations_run_id_foreign` (`run_id`),
  CONSTRAINT `cost_reservations_business_id_foreign` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cost_reservations_run_id_foreign` FOREIGN KEY (`run_id`) REFERENCES `discovery_runs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cost_reservations_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `discovery_candidates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `run_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned DEFAULT NULL,
  `provider_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `external_id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `area` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `city` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `source_url` varchar(2048) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'staged',
  `error_code` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `retrieved_at` datetime(6) NOT NULL,
  `retention_expires_at` datetime(6) NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `provider_payload` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_candidate_per_run` (`workspace_id`,`run_id`,`provider_key`,`external_id`),
  KEY `idx_candidate_status` (`workspace_id`,`run_id`,`status`),
  KEY `discovery_candidates_business_id_foreign` (`business_id`),
  CONSTRAINT `discovery_candidates_business_id_foreign` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `discovery_candidates_workspace_id_run_id_foreign` FOREIGN KEY (`workspace_id`, `run_id`) REFERENCES `discovery_runs` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `discovery_run_results` (
  `workspace_id` bigint unsigned NOT NULL,
  `run_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `is_qualified` tinyint(1) NOT NULL DEFAULT '0',
  `discovered_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`run_id`,`business_id`),
  KEY `idx_results_business` (`workspace_id`,`business_id`),
  KEY `fk_result_run` (`workspace_id`,`run_id`),
  CONSTRAINT `fk_result_business` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `fk_result_run` FOREIGN KEY (`workspace_id`, `run_id`) REFERENCES `discovery_runs` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `discovery_runs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `search_id` bigint unsigned NOT NULL,
  `status` enum('queued','running','partial','complete','failed','budget_blocked') NOT NULL DEFAULT 'queued',
  `result_count` int unsigned NOT NULL DEFAULT '0',
  `qualified_count` int unsigned NOT NULL DEFAULT '0',
  `error_message` text,
  `started_at` datetime(6) DEFAULT NULL,
  `completed_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `scheduled_for` datetime(6) DEFAULT NULL,
  `processed_count` int unsigned NOT NULL DEFAULT '0',
  `provider_count` int unsigned DEFAULT NULL,
  `error_code` varchar(80) DEFAULT NULL,
  `progress_at` datetime(6) DEFAULT NULL,
  `provider_finished_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_run_workspace_id` (`workspace_id`,`id`),
  UNIQUE KEY `uq_run_due_window` (`search_id`,`scheduled_for`),
  KEY `idx_runs_history` (`workspace_id`,`created_at` DESC,`id` DESC),
  KEY `idx_runs_search` (`workspace_id`,`search_id`,`created_at` DESC),
  CONSTRAINT `fk_run_search` FOREIGN KEY (`workspace_id`, `search_id`) REFERENCES `discovery_searches` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `chk_run_counts` CHECK ((`qualified_count` <= `result_count`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `discovery_searches` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `name` varchar(160) NOT NULL,
  `search_type` enum('manual','scheduled') NOT NULL,
  `country` varchar(120) NOT NULL,
  `state` varchar(120) NOT NULL,
  `city` varchar(120) NOT NULL,
  `area` varchar(120) DEFAULT NULL,
  `pin` varchar(12) DEFAULT NULL,
  `category` varchar(120) DEFAULT NULL,
  `keywords` varchar(255) DEFAULT NULL,
  `service` enum('any','website','seo','business-profile','google-ads','meta-ads') NOT NULL DEFAULT 'any',
  `provider_key` varchar(60) NOT NULL,
  `result_limit` smallint unsigned NOT NULL,
  `frequency` enum('daily','weekly','monthly') DEFAULT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT '1',
  `next_run_at` datetime(6) DEFAULT NULL,
  `last_run_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_search_workspace_id` (`workspace_id`,`id`),
  KEY `idx_search_schedule` (`workspace_id`,`search_type`,`enabled`,`next_run_at`),
  KEY `fk_search_creator` (`workspace_id`,`created_by`),
  CONSTRAINT `fk_search_creator` FOREIGN KEY (`workspace_id`, `created_by`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_search_workspace` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_search_frequency` CHECK ((((`search_type` = _utf8mb4'manual') and (`frequency` is null)) or ((`search_type` = _utf8mb4'scheduled') and (`frequency` is not null)))),
  CONSTRAINT `chk_search_limit` CHECK ((`result_limit` between 1 and 500))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `evidence` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `finding_id` bigint unsigned NOT NULL,
  `source_id` bigint unsigned DEFAULT NULL,
  `summary` text NOT NULL,
  `observation_state` enum('observed','not-found-in-check','unable-to-verify') NOT NULL,
  `confidence` enum('high','medium','low') NOT NULL,
  `observed_at` datetime(6) NOT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `fresh_until` datetime(6) DEFAULT NULL,
  `detail` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_evidence_finding` (`workspace_id`,`finding_id`),
  KEY `idx_evidence_freshness` (`workspace_id`,`observed_at`),
  KEY `fk_evidence_source` (`workspace_id`,`source_id`),
  CONSTRAINT `fk_evidence_finding` FOREIGN KEY (`workspace_id`, `finding_id`) REFERENCES `findings` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `fk_evidence_source` FOREIGN KEY (`workspace_id`, `source_id`) REFERENCES `sources` (`workspace_id`, `id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `findings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `audit_id` bigint unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `severity` enum('critical','high','medium','low','info') NOT NULL,
  `recommendation` text,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `finding_key` varchar(100) DEFAULT NULL,
  `review_state` enum('unreviewed','confirmed','rejected') NOT NULL DEFAULT 'unreviewed',
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` datetime(6) DEFAULT NULL,
  `review_note` text,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_finding_workspace_id` (`workspace_id`,`id`),
  KEY `idx_finding_audit` (`workspace_id`,`audit_id`,`severity`),
  KEY `idx_finding_review` (`workspace_id`,`audit_id`,`review_state`),
  CONSTRAINT `fk_finding_audit` FOREIGN KEY (`workspace_id`, `audit_id`) REFERENCES `audits` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `follow_ups` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `opportunity_id` bigint unsigned DEFAULT NULL,
  `owner_id` bigint unsigned NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `notes` text,
  `due_at` datetime(6) NOT NULL,
  `completed_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  KEY `idx_followup_queue` (`workspace_id`,`owner_id`,`completed_at`,`due_at`,`id`),
  KEY `idx_followup_calendar` (`workspace_id`,`due_at`,`completed_at`),
  KEY `idx_followup_business` (`workspace_id`,`business_id`,`due_at`),
  KEY `fk_followup_opportunity` (`workspace_id`,`opportunity_id`),
  KEY `fk_followup_creator` (`workspace_id`,`created_by`),
  CONSTRAINT `fk_followup_business` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `fk_followup_creator` FOREIGN KEY (`workspace_id`, `created_by`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_followup_opportunity` FOREIGN KEY (`workspace_id`, `opportunity_id`) REFERENCES `opportunities` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_followup_owner` FOREIGN KEY (`workspace_id`, `owner_id`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `integration_accounts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `provider_key` varchar(60) NOT NULL,
  `name` varchar(120) NOT NULL,
  `purpose` varchar(255) NOT NULL,
  `status` enum('connected','demo','error','disabled') NOT NULL DEFAULT 'demo',
  `unit_cost` decimal(12,4) NOT NULL DEFAULT '0.0000',
  `last_checked_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  `encrypted_api_key` text,
  `model_name` varchar(100) DEFAULT NULL,
  `daily_request_cap` smallint unsigned DEFAULT NULL,
  `input_price_per_1000` decimal(12,6) DEFAULT NULL,
  `output_price_per_1000` decimal(12,6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_integration_provider` (`workspace_id`,`provider_key`),
  UNIQUE KEY `uq_integration_workspace_id` (`workspace_id`,`id`),
  CONSTRAINT `fk_integration_workspace` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_integration_cost` CHECK ((`unit_cost` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `job_attempts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `job_type` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subject_type` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `subject_id` bigint unsigned DEFAULT NULL,
  `attempt` smallint unsigned NOT NULL,
  `status` enum('started','success','failed') COLLATE utf8mb4_unicode_ci NOT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `started_at` datetime(6) NOT NULL,
  `finished_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_job_attempts` (`workspace_id`,`job_type`,`started_at`),
  CONSTRAINT `job_attempts_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext COLLATE utf8mb4_unicode_ci,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` tinyint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lead_reviews` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `opportunity_id` bigint unsigned NOT NULL,
  `contact_id` bigint unsigned DEFAULT NULL,
  `finding_id` bigint unsigned DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `rule_version` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'lead-v1',
  `criteria` json NOT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `review_note` text COLLATE utf8mb4_unicode_ci,
  `reviewed_at` datetime(6) DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `lead_reviews_workspace_id_opportunity_id_unique` (`workspace_id`,`opportunity_id`),
  KEY `lead_reviews_workspace_id_status_created_at_index` (`workspace_id`,`status`,`created_at`),
  KEY `lead_reviews_workspace_id_business_id_foreign` (`workspace_id`,`business_id`),
  KEY `lead_reviews_contact_id_foreign` (`contact_id`),
  KEY `lead_reviews_finding_id_foreign` (`finding_id`),
  KEY `lead_reviews_reviewed_by_foreign` (`reviewed_by`),
  CONSTRAINT `lead_reviews_contact_id_foreign` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `lead_reviews_finding_id_foreign` FOREIGN KEY (`finding_id`) REFERENCES `findings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `lead_reviews_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `lead_reviews_workspace_id_business_id_foreign` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `lead_reviews_workspace_id_opportunity_id_foreign` FOREIGN KEY (`workspace_id`, `opportunity_id`) REFERENCES `opportunities` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification_preferences` (
  `workspace_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `due_follow_ups` tinyint(1) NOT NULL DEFAULT '1',
  `run_results` tinyint(1) NOT NULL DEFAULT '1',
  `assignments` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`workspace_id`,`user_id`),
  CONSTRAINT `fk_notification_pref_user` FOREIGN KEY (`workspace_id`, `user_id`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `type` varchar(60) NOT NULL,
  `title` varchar(200) NOT NULL,
  `body` text,
  `target_path` varchar(1024) DEFAULT NULL,
  `read_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `dedupe_key` varchar(190) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notification_dedupe` (`workspace_id`,`user_id`,`dedupe_key`),
  KEY `idx_notification_inbox` (`workspace_id`,`user_id`,`read_at`,`created_at` DESC),
  CONSTRAINT `fk_notification_user` FOREIGN KEY (`workspace_id`, `user_id`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `opportunities` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `service` enum('website','seo','business-profile','google-ads','meta-ads') NOT NULL,
  `score` tinyint unsigned NOT NULL DEFAULT '0',
  `confidence` enum('high','medium','low') NOT NULL DEFAULT 'low',
  `status` enum('new','qualified','contacted','interested','negotiation','converted','lost') NOT NULL DEFAULT 'new',
  `owner_id` bigint unsigned DEFAULT NULL,
  `analyzed_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  `review_state` enum('unreviewed','confirmed','rejected') NOT NULL DEFAULT 'unreviewed',
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` datetime(6) DEFAULT NULL,
  `review_note` text,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_opportunity_workspace_id` (`workspace_id`,`id`),
  UNIQUE KEY `uq_opportunity_business_service` (`business_id`,`service`),
  KEY `idx_opportunity_list` (`workspace_id`,`status`,`service`,`score` DESC,`id` DESC),
  KEY `idx_opportunity_owner` (`workspace_id`,`owner_id`,`status`),
  KEY `fk_opportunity_business` (`workspace_id`,`business_id`),
  CONSTRAINT `fk_opportunity_business` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `fk_opportunity_owner` FOREIGN KEY (`workspace_id`, `owner_id`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `chk_opportunity_score` CHECK ((`score` <= 100))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `opportunity_findings` (
  `workspace_id` bigint unsigned NOT NULL,
  `opportunity_id` bigint unsigned NOT NULL,
  `finding_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`opportunity_id`,`finding_id`),
  KEY `idx_opportunity_findings_finding` (`workspace_id`,`finding_id`),
  KEY `fk_of_opportunity` (`workspace_id`,`opportunity_id`),
  CONSTRAINT `fk_of_finding` FOREIGN KEY (`workspace_id`, `finding_id`) REFERENCES `findings` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `fk_of_opportunity` FOREIGN KEY (`workspace_id`, `opportunity_id`) REFERENCES `opportunities` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `opportunity_score_factors` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `opportunity_id` bigint unsigned NOT NULL,
  `factor_key` varchar(80) NOT NULL,
  `points` smallint NOT NULL,
  `explanation` varchar(500) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_score_factor` (`opportunity_id`,`factor_key`),
  KEY `fk_score_opportunity` (`workspace_id`,`opportunity_id`),
  CONSTRAINT `fk_score_opportunity` FOREIGN KEY (`workspace_id`, `opportunity_id`) REFERENCES `opportunities` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `opportunity_score_history` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `opportunity_id` bigint unsigned NOT NULL,
  `score_rule_version_id` bigint unsigned NOT NULL,
  `score` tinyint unsigned NOT NULL,
  `confidence` enum('high','medium','low') COLLATE utf8mb4_unicode_ci NOT NULL,
  `factors` json NOT NULL,
  `calculated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_score_history_opp` (`workspace_id`,`opportunity_id`,`calculated_at`),
  KEY `fk_score_history_rule` (`workspace_id`,`score_rule_version_id`),
  CONSTRAINT `fk_score_history_opp` FOREIGN KEY (`workspace_id`, `opportunity_id`) REFERENCES `opportunities` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `fk_score_history_rule` FOREIGN KEY (`workspace_id`, `score_rule_version_id`) REFERENCES `score_rule_versions` (`workspace_id`, `id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `outreach_drafts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned NOT NULL,
  `opportunity_id` bigint unsigned NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `channel` enum('email','whatsapp') NOT NULL,
  `language` enum('english','tamil') NOT NULL DEFAULT 'english',
  `subject` varchar(255) DEFAULT NULL,
  `body` text NOT NULL,
  `approval_status` enum('draft','pending','approved','rejected') NOT NULL DEFAULT 'draft',
  `approved_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  KEY `idx_draft_opportunity` (`workspace_id`,`opportunity_id`,`updated_at` DESC),
  KEY `idx_draft_approval` (`workspace_id`,`approval_status`,`updated_at` DESC),
  KEY `fk_draft_business` (`workspace_id`,`business_id`),
  KEY `fk_draft_creator` (`workspace_id`,`created_by`),
  KEY `fk_draft_approver` (`workspace_id`,`approved_by`),
  CONSTRAINT `fk_draft_approver` FOREIGN KEY (`workspace_id`, `approved_by`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_draft_business` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE CASCADE,
  CONSTRAINT `fk_draft_creator` FOREIGN KEY (`workspace_id`, `created_by`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_draft_opportunity` FOREIGN KEY (`workspace_id`, `opportunity_id`) REFERENCES `opportunities` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(254) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personal_access_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tokenable_id` bigint unsigned NOT NULL,
  `name` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `abilities` text COLLATE utf8mb4_unicode_ci,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `provider_invoices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `recorded_by` bigint unsigned NOT NULL,
  `provider_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `period_start` date NOT NULL,
  `invoice_reference` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_currency` char(3) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_amount` decimal(12,4) NOT NULL,
  `conversion_to_inr` decimal(16,8) NOT NULL,
  `amount_inr` decimal(12,4) NOT NULL,
  `source_note` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_provider_invoice` (`workspace_id`,`provider_key`,`period_start`,`invoice_reference`),
  KEY `idx_invoice_period` (`workspace_id`,`period_start`),
  KEY `provider_invoices_recorded_by_foreign` (`recorded_by`),
  CONSTRAINT `provider_invoices_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `provider_invoices_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `provider_limits` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `integration_id` bigint unsigned NOT NULL,
  `monthly_request_cap` int unsigned DEFAULT NULL,
  `monthly_cost_cap` decimal(12,2) DEFAULT NULL,
  `pause_when_exceeded` tinyint(1) NOT NULL DEFAULT '1',
  `monthly_credit_cap` int unsigned DEFAULT NULL,
  `daily_request_cap` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `provider_limits_workspace_id_integration_id_unique` (`workspace_id`,`integration_id`),
  CONSTRAINT `fk_provider_limit_integration` FOREIGN KEY (`workspace_id`, `integration_id`) REFERENCES `integration_accounts` (`workspace_id`, `id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `provider_request_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `integration_id` bigint unsigned NOT NULL,
  `provider_request_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `http_status` smallint unsigned DEFAULT NULL,
  `latency_ms` int unsigned DEFAULT NULL,
  `estimated_cost` decimal(12,4) NOT NULL DEFAULT '0.0000',
  `requested_at` datetime(6) NOT NULL,
  `credits` int unsigned NOT NULL DEFAULT '0',
  `discovery_run_id` bigint unsigned DEFAULT NULL,
  `request_kind` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `billing_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'reserved',
  `unit_cost` decimal(12,4) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_provider_requests` (`workspace_id`,`integration_id`,`requested_at`),
  KEY `idx_provider_log_run` (`workspace_id`,`discovery_run_id`),
  CONSTRAINT `fk_provider_request_integration` FOREIGN KEY (`workspace_id`, `integration_id`) REFERENCES `integration_accounts` (`workspace_id`, `id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `score_rule_versions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `version` int unsigned NOT NULL,
  `weights` json NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '0',
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `score_rule_versions_workspace_id_version_unique` (`workspace_id`,`version`),
  UNIQUE KEY `score_rule_versions_workspace_id_id_unique` (`workspace_id`,`id`),
  KEY `fk_score_rule_creator` (`workspace_id`,`created_by`),
  CONSTRAINT `fk_score_rule_creator` FOREIGN KEY (`workspace_id`, `created_by`) REFERENCES `users` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `score_rule_versions_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sessions` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `source_storage_approvals` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `source_host` varchar(253) COLLATE utf8mb4_unicode_ci NOT NULL,
  `license_reference` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `allowed_fields` json NOT NULL,
  `retention_days` smallint unsigned NOT NULL,
  `review_note` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `approved_by` bigint unsigned NOT NULL,
  `approved_at` datetime(6) NOT NULL,
  `expires_at` datetime(6) NOT NULL,
  `provider_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'operator-licensed',
  `terms_url` varchar(2048) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_storage_approval_provider` (`workspace_id`,`provider_key`,`source_host`,`license_reference`),
  KEY `source_storage_approvals_approved_by_foreign` (`approved_by`),
  KEY `idx_storage_approval_workspace` (`workspace_id`),
  CONSTRAINT `source_storage_approvals_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `source_storage_approvals_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sources` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `provider` varchar(100) NOT NULL,
  `source_url` varchar(2048) DEFAULT NULL,
  `external_reference` varchar(255) DEFAULT NULL,
  `retrieved_at` datetime(6) NOT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `retention_expires_at` datetime(6) DEFAULT NULL,
  `license_reference` varchar(255) DEFAULT NULL,
  `website_listed` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sources_workspace_id` (`workspace_id`,`id`),
  KEY `idx_sources_provider` (`workspace_id`,`provider`,`retrieved_at`),
  CONSTRAINT `fk_sources_workspace` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `suppression_records` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `business_id` bigint unsigned DEFAULT NULL,
  `channel` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `normalized_value` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `suppressed_at` datetime(6) NOT NULL,
  `created_at` timestamp(6) NULL DEFAULT NULL,
  `updated_at` timestamp(6) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_suppression_target` (`workspace_id`,`channel`,`normalized_value`),
  KEY `fk_suppression_business` (`workspace_id`,`business_id`),
  CONSTRAINT `fk_suppression_business` FOREIGN KEY (`workspace_id`, `business_id`) REFERENCES `businesses` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `suppression_records_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `usage_records` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `integration_id` bigint unsigned NOT NULL,
  `discovery_run_id` bigint unsigned DEFAULT NULL,
  `audit_id` bigint unsigned DEFAULT NULL,
  `opportunity_id` bigint unsigned DEFAULT NULL,
  `requests` int unsigned NOT NULL,
  `unit_cost` decimal(12,4) NOT NULL,
  `total_cost` decimal(16,4) GENERATED ALWAYS AS ((`requests` * `unit_cost`)) STORED,
  `recorded_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `credits` int unsigned NOT NULL DEFAULT '0',
  `cost_basis` varchar(30) NOT NULL DEFAULT 'estimated',
  PRIMARY KEY (`id`),
  KEY `idx_usage_period` (`workspace_id`,`recorded_at`,`integration_id`),
  KEY `idx_usage_discovery` (`workspace_id`,`discovery_run_id`),
  KEY `idx_usage_audit` (`workspace_id`,`audit_id`),
  KEY `idx_usage_opportunity` (`workspace_id`,`opportunity_id`),
  KEY `fk_usage_integration` (`workspace_id`,`integration_id`),
  CONSTRAINT `fk_usage_audit` FOREIGN KEY (`workspace_id`, `audit_id`) REFERENCES `audits` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_usage_integration` FOREIGN KEY (`workspace_id`, `integration_id`) REFERENCES `integration_accounts` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_usage_opportunity` FOREIGN KEY (`workspace_id`, `opportunity_id`) REFERENCES `opportunities` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_usage_run` FOREIGN KEY (`workspace_id`, `discovery_run_id`) REFERENCES `discovery_runs` (`workspace_id`, `id`) ON DELETE RESTRICT,
  CONSTRAINT `chk_usage_cost` CHECK ((`unit_cost` >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `name` varchar(160) NOT NULL,
  `email` varchar(254) NOT NULL,
  `mobile` varchar(32) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `role` enum('admin','staff') NOT NULL DEFAULT 'staff',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `joined_at` date NOT NULL,
  `last_login_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_workspace_email` (`workspace_id`,`email`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_workspace_id` (`workspace_id`,`id`),
  KEY `idx_users_team` (`workspace_id`,`status`,`role`,`name`),
  CONSTRAINT `fk_users_workspace` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `workspaces` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(160) NOT NULL,
  `timezone` varchar(64) NOT NULL DEFAULT 'Asia/Kolkata',
  `daily_digest` tinyint(1) NOT NULL DEFAULT '1',
  `overdue_alerts` tinyint(1) NOT NULL DEFAULT '1',
  `require_outreach_approval` tinyint(1) NOT NULL DEFAULT '1',
  `session_minutes` smallint unsigned NOT NULL DEFAULT '60',
  `retention_days` smallint unsigned NOT NULL DEFAULT '365',
  `monthly_budget` decimal(12,2) NOT NULL DEFAULT '0.00',
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  CONSTRAINT `chk_workspace_budget` CHECK ((`monthly_budget` >= 0)),
  CONSTRAINT `chk_workspace_retention` CHECK ((`retention_days` >= 1)),
  CONSTRAINT `chk_workspace_session` CHECK ((`session_minutes` between 5 and 1440))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;
