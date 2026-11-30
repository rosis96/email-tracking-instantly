<?php
declare(strict_types=1);

$ts = "created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";
$by = "created_by BIGINT UNSIGNED NULL,
  updated_by BIGINT UNSIGNED NULL";
$tail = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

return [
"CREATE TABLE IF NOT EXISTS campaigns (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(190) NOT NULL,
  external_campaign_name VARCHAR(190) NULL,
  external_url VARCHAR(500) NULL,
  type ENUM('primary','backup','test','follow_up','reactivation') NOT NULL DEFAULT 'primary',
  objective VARCHAR(255) NULL,
  target_industry VARCHAR(120) NULL,
  target_segment VARCHAR(120) NULL,
  target_geography VARCHAR(120) NULL,
  target_decision_makers VARCHAR(255) NULL,
  icp_description TEXT NULL,
  offer TEXT NULL,
  messaging_strategy VARCHAR(255) NULL,
  manager_id BIGINT UNSIGNED NULL,
  priority ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
  status ENUM('draft','planning','lead_sourcing','verification','enrichment','copy_preparation','ready_to_launch','scheduled','active','paused','under_review','completed','cancelled','archived') NOT NULL DEFAULT 'draft',
  health_status VARCHAR(30) NULL,
  health_score DECIMAL(10,4) NULL,
  health_reason VARCHAR(500) NULL,
  projected_meetings DECIMAL(12,4) NULL,
  health_calculated_at DATETIME NULL,
  preparation_start_date DATE NULL,
  lead_prep_deadline DATE NULL,
  planned_launch_date DATE NULL,
  actual_launch_date DATE NULL,
  planned_end_date DATE NULL,
  actual_end_date DATE NULL,
  sending_weekdays VARCHAR(40) NOT NULL DEFAULT '[1,2,3,4,5]',
  timezone VARCHAR(64) NULL,
  expectation_mode ENUM('default','linear','lag') NOT NULL DEFAULT 'default',
  manual_meeting_target DECIMAL(10,2) NULL,
  first_review_date DATE NULL,
  backup_decision_date DATE NULL,
  notes TEXT NULL,
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  archived_at DATETIME NULL,
  $by,
  $ts,
  KEY idx_campaigns_workspace (workspace_id),
  KEY idx_campaigns_status (status),
  KEY idx_campaigns_type (type),
  KEY idx_campaigns_manager (manager_id),
  KEY idx_campaigns_planned_start (planned_launch_date),
  KEY idx_campaigns_planned_end (planned_end_date),
  KEY idx_campaigns_ws_status (workspace_id, status),
  KEY idx_campaigns_demo (is_demo),
  CONSTRAINT fk_campaigns_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT,
  CONSTRAINT fk_campaigns_manager FOREIGN KEY (manager_id) REFERENCES users(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS campaign_users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  $ts,
  UNIQUE KEY uq_campaign_users (campaign_id, user_id),
  KEY idx_campaign_users_user (user_id),
  CONSTRAINT fk_cu_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cu_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS campaign_status_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id BIGINT UNSIGNED NOT NULL,
  from_status VARCHAR(40) NULL,
  to_status VARCHAR(40) NOT NULL,
  changed_by BIGINT UNSIGNED NULL,
  reason TEXT NULL,
  changed_at DATETIME NOT NULL,
  $ts,
  KEY idx_csh_campaign (campaign_id, changed_at),
  CONSTRAINT fk_csh_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE RESTRICT,
  CONSTRAINT fk_csh_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS campaign_sending_exclusions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id BIGINT UNSIGNED NOT NULL,
  exclusion_date DATE NOT NULL,
  reason VARCHAR(255) NULL,
  type ENUM('holiday','pause','other') NOT NULL DEFAULT 'pause',
  created_by BIGINT UNSIGNED NULL,
  $ts,
  UNIQUE KEY uq_cse_campaign_date (campaign_id, exclusion_date),
  CONSTRAINT fk_cse_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS campaign_review_dates (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id BIGINT UNSIGNED NOT NULL,
  review_date DATE NOT NULL,
  note VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NULL,
  $ts,
  KEY idx_crd_campaign (campaign_id, review_date),
  CONSTRAINT fk_crd_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE RESTRICT
) $tail",
];
