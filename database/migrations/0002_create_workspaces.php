<?php
declare(strict_types=1);

$ts = "created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";
$by = "created_by BIGINT UNSIGNED NULL,
  updated_by BIGINT UNSIGNED NULL";
$tail = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

return [
"CREATE TABLE IF NOT EXISTS workspaces (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  company_website VARCHAR(255) NULL,
  client_name VARCHAR(190) NULL,
  client_contact_email VARCHAR(190) NULL,
  description TEXT NULL,
  industry VARCHAR(120) NULL,
  timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Kathmandu',
  status ENUM('onboarding','preparing','warming_up','active','paused','completed','archived') NOT NULL DEFAULT 'onboarding',
  campaign_manager_id BIGINT UNSIGNED NULL,
  onboarding_date DATE NULL,
  service_start_date DATE NULL,
  billing_cycle_type ENUM('calendar_month','custom') NOT NULL DEFAULT 'calendar_month',
  billing_cycle_anchor_day TINYINT UNSIGNED NOT NULL DEFAULT 1,
  internal_meeting_target INT UNSIGNED NULL,
  meeting_source ENUM('aggregate','individual') NOT NULL DEFAULT 'aggregate',
  default_sending_weekdays VARCHAR(40) NOT NULL DEFAULT '[1,2,3,4,5]',
  notes TEXT NULL,
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  health_status VARCHAR(30) NULL,
  health_score DECIMAL(10,4) NULL,
  health_reason VARCHAR(500) NULL,
  projected_meetings DECIMAL(12,4) NULL,
  health_calculated_at DATETIME NULL,
  last_data_at DATE NULL,
  archived_at DATETIME NULL,
  $by,
  $ts,
  KEY idx_workspaces_status (status),
  KEY idx_workspaces_manager (campaign_manager_id),
  KEY idx_workspaces_demo (is_demo),
  CONSTRAINT fk_workspaces_manager FOREIGN KEY (campaign_manager_id) REFERENCES users(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS workspace_users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  $ts,
  UNIQUE KEY uq_workspace_users (workspace_id, user_id),
  KEY idx_workspace_users_user (user_id),
  CONSTRAINT fk_wu_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT,
  CONSTRAINT fk_wu_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS workspace_reporting_periods (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  label VARCHAR(80) NOT NULL,
  status ENUM('open','closed') NOT NULL DEFAULT 'open',
  $ts,
  UNIQUE KEY uq_wrp_workspace_start (workspace_id, period_start),
  KEY idx_wrp_dates (period_start, period_end),
  CONSTRAINT fk_wrp_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS workspace_targets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  reporting_period_id BIGINT UNSIGNED NOT NULL,
  meeting_commitment INT UNSIGNED NOT NULL,
  commitment_type ENUM('booked','attended','qualified') NOT NULL DEFAULT 'booked',
  internal_target INT UNSIGNED NULL,
  effective_from DATE NOT NULL,
  set_by BIGINT UNSIGNED NULL,
  reason TEXT NULL,
  $ts,
  KEY idx_wt_workspace (workspace_id),
  KEY idx_wt_period (reporting_period_id, id),
  CONSTRAINT fk_wt_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT,
  CONSTRAINT fk_wt_period FOREIGN KEY (reporting_period_id) REFERENCES workspace_reporting_periods(id) ON DELETE RESTRICT,
  CONSTRAINT fk_wt_user FOREIGN KEY (set_by) REFERENCES users(id) ON DELETE RESTRICT
) $tail",
];
