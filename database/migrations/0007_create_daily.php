<?php
declare(strict_types=1);

$ts = "created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";
$tail = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$intCols = '';
foreach ([
    'companies_sourced', 'contacts_sourced', 'leads_verified', 'valid_leads', 'leads_icp_qualified', 'leads_enriched',
    'leads_quality_checked', 'leads_uploaded',
    'unique_leads_contacted', 'sequences_started', 'leads_completed_sequence', 'first_touch_emails', 'follow_up_emails',
    'total_emails_sent', 'bounced_emails', 'unique_leads_bounced',
    'unique_leads_replied', 'positive_replies', 'neutral_replies', 'negative_replies', 'ooo_replies', 'unsubscribes',
    'positive_awaiting_followup',
    'meetings_booked', 'meetings_attended', 'no_shows', 'meetings_cancelled', 'meetings_rescheduled', 'meetings_qualified',
    'meetings_unqualified',
] as $c) {
    $intCols .= "  $c INT UNSIGNED NULL,\n";
}
$textCols = '';
foreach (['deliverability_issues', 'infrastructure_issues', 'lead_quality_issues', 'messaging_issues', 'observations', 'actions_taken', 'next_actions'] as $c) {
    $textCols .= "  $c TEXT NULL,\n";
}

return [
"CREATE TABLE IF NOT EXISTS daily_campaign_metrics (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id BIGINT UNSIGNED NOT NULL,
  workspace_id BIGINT UNSIGNED NOT NULL,
  reporting_date DATE NOT NULL,
$intCols$textCols  entry_mode ENUM('daily','snapshot') NOT NULL DEFAULT 'daily',
  submitted_by BIGINT UNSIGNED NULL,
  updated_by BIGINT UNSIGNED NULL,
  correction_reason TEXT NULL,
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  $ts,
  UNIQUE KEY uq_dcm_campaign_date (campaign_id, reporting_date),
  KEY idx_dcm_workspace_date (workspace_id, reporting_date),
  KEY idx_dcm_date (reporting_date),
  KEY idx_dcm_submitted_by (submitted_by),
  CONSTRAINT fk_dcm_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE RESTRICT,
  CONSTRAINT fk_dcm_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE RESTRICT,
  CONSTRAINT fk_dcm_user FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE RESTRICT
) $tail",

"CREATE TABLE IF NOT EXISTS daily_metric_snapshots (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id BIGINT UNSIGNED NOT NULL,
  snapshot_date DATE NOT NULL,
  cumulative_values LONGTEXT NOT NULL,
  derived_delta LONGTEXT NOT NULL,
  previous_snapshot_id BIGINT UNSIGNED NULL,
  negative_correction_reason TEXT NULL,
  submitted_by BIGINT UNSIGNED NULL,
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  $ts,
  KEY idx_dms_campaign_date (campaign_id, snapshot_date, id),
  CONSTRAINT fk_dms_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE RESTRICT,
  CONSTRAINT fk_dms_prev FOREIGN KEY (previous_snapshot_id) REFERENCES daily_metric_snapshots(id) ON DELETE RESTRICT,
  CONSTRAINT fk_dms_user FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE RESTRICT
) $tail",
];
