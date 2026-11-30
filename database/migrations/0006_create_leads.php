<?php
declare(strict_types=1);

$ts = "created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";
$by = "created_by BIGINT UNSIGNED NULL,
  updated_by BIGINT UNSIGNED NULL";
$tail = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$stageCols = '';
foreach (['companies_sourced', 'companies_icp_qualified', 'contacts_sourced', 'emails_found', 'leads_verified', 'leads_valid',
    'leads_invalid', 'leads_catch_all', 'duplicates_removed', 'leads_icp_qualified', 'leads_awaiting_enrichment', 'leads_enriched',
    'leads_quality_checked', 'leads_approved', 'leads_uploaded', 'leads_assigned_to_sequences', 'leads_started', 'leads_active',
    'leads_completed', 'leads_paused', 'leads_stopped_by_reply', 'leads_reserve'] as $c) {
    $stageCols .= "  $c INT UNSIGNED NOT NULL DEFAULT 0,\n";
}

return [
"CREATE TABLE IF NOT EXISTS lead_batches (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id BIGINT UNSIGNED NOT NULL,
  campaign_id BIGINT UNSIGNED NULL,
  batch_name VARCHAR(190) NOT NULL,
  industry VARCHAR(120) NULL,
  geography VARCHAR(120) NULL,
  lead_source VARCHAR(120) NULL,
  assigned_user_id BIGINT UNSIGNED NULL,
  status ENUM('sourcing','verifying','enriching','qc','approved','uploaded','in_use','exhausted','archived') NOT NULL DEFAULT 'sourcing',
  preparation_deadline DATE NULL,
  required_leads INT UNSIGNED NOT NULL DEFAULT 0,
  required_enriched INT UNSIGNED NOT NULL DEFAULT 0,
  planned_daily_new_starts INT UNSIGNED NULL,
$stageCols  notes TEXT NULL,
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  archived_at DATETIME NULL,
  $by,
  $ts,
  KEY idx_lb_workspace (workspace_id),
  KEY idx_lb_campaign (campaign_id),
  KEY idx_lb_status (status),
  KEY idx_lb_demo (is_demo),
  CONSTRAINT fk_lb_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT,
  CONSTRAINT fk_lb_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE RESTRICT,
  CONSTRAINT fk_lb_user FOREIGN KEY (assigned_user_id) REFERENCES users(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS lead_batch_allocations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_batch_id BIGINT UNSIGNED NOT NULL,
  campaign_id BIGINT UNSIGNED NOT NULL,
  leads_allocated INT UNSIGNED NOT NULL DEFAULT 0,
  is_intentional_reuse TINYINT(1) NOT NULL DEFAULT 0,
  reuse_reason TEXT NULL,
  approved_by BIGINT UNSIGNED NULL,
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  $by,
  $ts,
  KEY idx_lba_batch (lead_batch_id),
  KEY idx_lba_campaign (campaign_id),
  CONSTRAINT fk_lba_batch FOREIGN KEY (lead_batch_id) REFERENCES lead_batches(id) ON DELETE RESTRICT,
  CONSTRAINT fk_lba_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE RESTRICT,
  CONSTRAINT fk_lba_approved FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS lead_preparation_updates (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_batch_id BIGINT UNSIGNED NOT NULL,
  update_date DATE NOT NULL,
  field_deltas LONGTEXT NOT NULL,
  is_correction TINYINT(1) NOT NULL DEFAULT 0,
  reason TEXT NULL,
  submitted_by BIGINT UNSIGNED NULL,
  $ts,
  KEY idx_lpu_batch (lead_batch_id, update_date),
  CONSTRAINT fk_lpu_batch FOREIGN KEY (lead_batch_id) REFERENCES lead_batches(id) ON DELETE RESTRICT,
  CONSTRAINT fk_lpu_user FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS campaign_sequences (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(190) NOT NULL,
  external_ref VARCHAR(190) NULL,
  steps_count INT UNSIGNED NOT NULL DEFAULT 0,
  leads_assigned INT UNSIGNED NOT NULL DEFAULT 0,
  leads_started INT UNSIGNED NOT NULL DEFAULT 0,
  leads_awaiting INT UNSIGNED NOT NULL DEFAULT 0,
  leads_active INT UNSIGNED NOT NULL DEFAULT 0,
  leads_completed INT UNSIGNED NOT NULL DEFAULT 0,
  leads_stopped_by_reply INT UNSIGNED NOT NULL DEFAULT 0,
  planned_start_date DATE NULL,
  actual_start_date DATE NULL,
  planned_end_date DATE NULL,
  status ENUM('draft','ready','active','paused','completed') NOT NULL DEFAULT 'draft',
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  $by,
  $ts,
  KEY idx_cs_campaign (campaign_id),
  KEY idx_cs_status (status),
  CONSTRAINT fk_cs_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS campaign_sequence_steps (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sequence_id BIGINT UNSIGNED NOT NULL,
  step_number INT UNSIGNED NOT NULL,
  name VARCHAR(190) NULL,
  type ENUM('email','manual','other') NOT NULL DEFAULT 'email',
  delay_days INT UNSIGNED NOT NULL DEFAULT 0,
  planned_volume INT UNSIGNED NOT NULL DEFAULT 0,
  actual_sent INT UNSIGNED NOT NULL DEFAULT 0,
  replies INT UNSIGNED NOT NULL DEFAULT 0,
  positive_replies INT UNSIGNED NOT NULL DEFAULT 0,
  $ts,
  UNIQUE KEY uq_css_sequence_step (sequence_id, step_number),
  CONSTRAINT fk_css_sequence FOREIGN KEY (sequence_id) REFERENCES campaign_sequences(id) ON DELETE RESTRICT
) $tail",
];
