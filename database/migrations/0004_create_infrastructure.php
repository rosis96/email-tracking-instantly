<?php
declare(strict_types=1);

$ts = "created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";
$by = "created_by BIGINT UNSIGNED NULL,
  updated_by BIGINT UNSIGNED NULL";
$tail = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

return [
"CREATE TABLE IF NOT EXISTS sending_batches (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  batch_name VARCHAR(190) NOT NULL,
  email_provider VARCHAR(120) NULL,
  infrastructure_provider VARCHAR(120) NULL,
  domains_count INT UNSIGNED NOT NULL DEFAULT 0,
  accounts_count INT UNSIGNED NOT NULL DEFAULT 0,
  connected_count INT UNSIGNED NOT NULL DEFAULT 0,
  disconnected_count INT UNSIGNED NOT NULL DEFAULT 0,
  active_count INT UNSIGNED NOT NULL DEFAULT 0,
  warming_count INT UNSIGNED NOT NULL DEFAULT 0,
  paused_count INT UNSIGNED NOT NULL DEFAULT 0,
  attention_count INT UNSIGNED NOT NULL DEFAULT 0,
  warmup_start_date DATE NULL,
  planned_warmup_end_date DATE NULL,
  actual_warmup_end_date DATE NULL,
  readiness_confirmed_at DATETIME NULL,
  readiness_confirmed_by BIGINT UNSIGNED NULL,
  planned_campaign_start_date DATE NULL,
  daily_limit_per_account INT UNSIGNED NOT NULL DEFAULT 30,
  current_daily_limit INT UNSIGNED NOT NULL DEFAULT 0,
  sending_weekdays VARCHAR(40) NOT NULL DEFAULT '[1,2,3,4,5]',
  status ENUM('planned','purchased','connecting','warming_up','warmup_completed','ready_to_send','active','paused','disconnected','archived') NOT NULL DEFAULT 'planned',
  responsible_user_id BIGINT UNSIGNED NULL,
  notes TEXT NULL,
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  archived_at DATETIME NULL,
  $by,
  $ts,
  KEY idx_sb_workspace (workspace_id),
  KEY idx_sb_status (status),
  KEY idx_sb_warmup_end (planned_warmup_end_date),
  KEY idx_sb_demo (is_demo),
  CONSTRAINT fk_sb_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT,
  CONSTRAINT fk_sb_confirmed_by FOREIGN KEY (readiness_confirmed_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_sb_responsible FOREIGN KEY (responsible_user_id) REFERENCES users(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS sending_batch_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  batch_id BIGINT UNSIGNED NOT NULL,
  effective_date DATE NOT NULL,
  snapshot LONGTEXT NOT NULL,
  changed_by BIGINT UNSIGNED NULL,
  reason TEXT NULL,
  $ts,
  KEY idx_sbh_batch (batch_id, effective_date),
  CONSTRAINT fk_sbh_batch FOREIGN KEY (batch_id) REFERENCES sending_batches(id) ON DELETE RESTRICT,
  CONSTRAINT fk_sbh_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS campaign_sending_allocations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id BIGINT UNSIGNED NOT NULL,
  batch_id BIGINT UNSIGNED NOT NULL,
  accounts_allocated INT UNSIGNED NOT NULL DEFAULT 0,
  daily_slots INT UNSIGNED NOT NULL DEFAULT 0,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  is_backup_reservation TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('planned','active','released') NOT NULL DEFAULT 'planned',
  override_reason TEXT NULL,
  notes VARCHAR(255) NULL,
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  $by,
  $ts,
  KEY idx_csa_campaign (campaign_id),
  KEY idx_csa_batch (batch_id, start_date, end_date),
  KEY idx_csa_status (status),
  CONSTRAINT fk_csa_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE RESTRICT,
  CONSTRAINT fk_csa_batch FOREIGN KEY (batch_id) REFERENCES sending_batches(id) ON DELETE RESTRICT
) $tail",
];
