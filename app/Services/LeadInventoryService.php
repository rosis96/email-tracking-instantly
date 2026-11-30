<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Num;

/**
 * Lead inventory maths (section 9.5). Pure functions.
 * Stages overlap, so they are never summed into an inventory total.
 */
final class LeadInventoryService
{
    public const STAGES = [
        'companies_sourced' => 'Companies sourced',
        'companies_icp_qualified' => 'Companies ICP-qualified',
        'contacts_sourced' => 'Contacts sourced',
        'emails_found' => 'Emails found',
        'leads_verified' => 'Verified',
        'leads_valid' => 'Valid',
        'leads_invalid' => 'Invalid',
        'leads_catch_all' => 'Catch-all',
        'duplicates_removed' => 'Duplicates removed',
        'leads_icp_qualified' => 'ICP-qualified leads',
        'leads_awaiting_enrichment' => 'Awaiting enrichment',
        'leads_enriched' => 'Enriched',
        'leads_quality_checked' => 'Quality-checked',
        'leads_approved' => 'Approved',
        'leads_uploaded' => 'Uploaded',
        'leads_assigned_to_sequences' => 'Assigned to sequences',
        'leads_started' => 'Started',
        'leads_active' => 'Active',
        'leads_completed' => 'Completed',
        'leads_paused' => 'Paused',
        'leads_stopped_by_reply' => 'Stopped by reply',
        'leads_reserve' => 'Reserve',
    ];

    /** Funnel used for bars and bottleneck detection, with the expected pass-through ratio from the previous stage. */
    public const FUNNEL = [
        'contacts_sourced' => null,
        'emails_found' => 0.75,
        'leads_verified' => 0.95,
        'leads_valid' => 0.80,
        'leads_enriched' => 0.90,
        'leads_approved' => 0.90,
        'leads_uploaded' => 1.0,
    ];

    /** [later, earlier, always-enforced]. Later stage may not exceed earlier stage. */
    public const ORDER_RULES = [
        ['leads_uploaded', 'leads_approved', true],
        ['leads_started', 'leads_uploaded', true],
        ['leads_assigned_to_sequences', 'leads_uploaded', true],
        ['leads_active', 'leads_started', true],
        ['leads_completed', 'leads_started', true],
        ['companies_icp_qualified', 'companies_sourced', false],
        ['emails_found', 'contacts_sourced', false],
        ['leads_verified', 'emails_found', false],
        ['leads_valid', 'leads_verified', false],
        ['leads_enriched', 'leads_valid', false],
        ['leads_quality_checked', 'leads_enriched', false],
        ['leads_approved', 'leads_valid', false],
    ];

    public static function metrics(array $b, ?int $required = null, ?int $planned = null, ?int $plannedDailyNewStarts = null): array
    {
        $i = static fn(string $k): int => (int)($b[$k] ?? 0);
        $required ??= (int)($b['required_leads'] ?? 0);
        $planned ??= $required;
        $requiredEnriched = (int)($b['required_enriched'] ?? $required);
        $plannedDailyNewStarts ??= isset($b['planned_daily_new_starts']) ? (int)$b['planned_daily_new_starts'] : null;

        $approved = $i('leads_approved');
        $pct = $required > 0 ? $approved / $required * 100 : null;
        $available = max(0, $approved - $i('leads_started'));
        $runway = ($plannedDailyNewStarts !== null && $plannedDailyNewStarts > 0) ? $available / $plannedDailyNewStarts : null;

        return [
            'prep_completion_pct' => $pct,
            'over_target' => $pct !== null && $pct > 100,
            'ready_not_uploaded' => max(0, $approved - $i('leads_uploaded')),
            'uploaded_not_started' => max(0, $i('leads_uploaded') - $i('leads_started')),
            'remaining_enrichment' => max(0, $requiredEnriched - $i('leads_enriched')),
            'remaining_lead_requirement' => max(0, $planned - $approved),
            'available_unstarted' => $available,
            'lead_runway_days' => $runway,
            'bottleneck' => self::bottleneck($b),
        ];
    }

    /**
     * Returns violations where a later stage exceeds an earlier one.
     * @return array<int, array{field:string, earlier:string, message:string}>
     */
    public static function validateStages(array $counts): array
    {
        $out = [];
        foreach (self::ORDER_RULES as [$later, $earlier, $always]) {
            $l = (int)($counts[$later] ?? 0);
            $e = (int)($counts[$earlier] ?? 0);
            if (!$always && $e === 0) {
                continue; // earlier stage not tracked for this batch
            }
            if ($l > $e) {
                $out[] = [
                    'field' => $later,
                    'earlier' => $earlier,
                    'message' => sprintf('%s (%s) cannot exceed %s (%s).', self::STAGES[$later], number_format($l), self::STAGES[$earlier], number_format($e)),
                ];
            }
        }
        $verified = (int)($counts['leads_verified'] ?? 0);
        $split = (int)($counts['leads_valid'] ?? 0) + (int)($counts['leads_invalid'] ?? 0) + (int)($counts['leads_catch_all'] ?? 0);
        if ($verified > 0 && $split > $verified) {
            $out[] = ['field' => 'leads_invalid', 'earlier' => 'leads_verified', 'message' => sprintf('Valid + invalid + catch-all (%s) cannot exceed verified (%s).', number_format($split), number_format($verified))];
        }
        return $out;
    }

    /** Stage with the biggest drop against the expected funnel flow, or null. */
    public static function bottleneck(array $b): ?array
    {
        $prevKey = null;
        $worst = null;
        foreach (self::FUNNEL as $key => $expected) {
            if ($prevKey !== null && $expected !== null) {
                $prev = (int)($b[$prevKey] ?? 0);
                if ($prev > 0) {
                    $ratio = (int)($b[$key] ?? 0) / $prev;
                    $score = $ratio / $expected;
                    if ($score < 0.9 && ($worst === null || $score < $worst['score'])) {
                        $worst = ['stage' => $key, 'label' => self::STAGES[$key], 'from' => $prevKey, 'ratio' => $ratio, 'expected' => $expected, 'score' => $score];
                    }
                }
            }
            $prevKey = $key;
        }
        return $worst;
    }

    /** Applies deltas to counts (lead_preparation_updates). Clamps at 0. */
    public static function applyDeltas(array $counts, array $deltas): array
    {
        foreach ($deltas as $k => $d) {
            if (array_key_exists($k, self::STAGES) && is_numeric($d)) {
                $counts[$k] = max(0, (int)($counts[$k] ?? 0) + (int)$d);
            }
        }
        return $counts;
    }

    /** Lead allocation guard: allocated across campaigns may not exceed approved, unless intentional reuse. */
    public static function allocationExceeds(int $approved, int $alreadyAllocated, int $requested): bool
    {
        return $alreadyAllocated + $requested > $approved;
    }

    public static function runwayLabel(?float $days): string
    {
        return $days === null ? 'N/A' : number_format($days, 1) . ' sending days';
    }

    public static function pct(?float $v): string
    {
        return $v === null ? 'N/A' : number_format($v, 1) . '%';
    }

    public static function safe(?float $v): ?float
    {
        return $v === null ? null : Num::clampMin0($v);
    }

    // ---------------------------------------------------------------- DB

    public const STATUSES = ['sourcing', 'verifying', 'enriching', 'qc', 'approved', 'uploaded', 'in_use', 'exhausted', 'archived'];

    public static function saveBatch(?int $id, array $input, array $user): int
    {
        $rules = [
            'workspace_id' => 'required|int|min:1', 'campaign_id' => 'int|min:1', 'batch_name' => 'required|string|max:190',
            'industry' => 'string|max:120', 'geography' => 'string|max:120', 'lead_source' => 'string|max:120',
            'assigned_user_id' => 'int|min:1', 'status' => 'required|in:' . implode(',', self::STATUSES), 'preparation_deadline' => 'date',
            'required_leads' => 'int|min:0', 'required_enriched' => 'int|min:0', 'planned_daily_new_starts' => 'int|min:0', 'notes' => 'string|max:5000',
            'is_correction' => 'bool', 'correction_reason' => 'string|max:1000',
        ];
        foreach (array_keys(self::STAGES) as $s) {
            $rules[$s] = 'int|min:0';
        }
        $data = \App\Core\Validator::validate($input, $rules);
        $isCorrection = (bool)$data['is_correction'];
        $reason = $data['correction_reason'];
        unset($data['is_correction'], $data['correction_reason']);
        foreach (array_keys(self::STAGES) as $s) {
            $data[$s] = (int)($data[$s] ?? 0);
        }
        foreach (['required_leads', 'required_enriched'] as $k) {
            $data[$k] = (int)($data[$k] ?? 0);
        }
        $violations = self::validateStages($data);
        if ($violations && (!$isCorrection || trim((string)$reason) === '')) {
            $errs = [];
            foreach ($violations as $v) {
                $errs[$v['field']] = $v['message'];
            }
            throw new \App\Core\ValidationException($errs, 'A later stage exceeds an earlier one. Tick "correction" and give a reason if this is intentional.');
        }
        if ($data['campaign_id'] && (int)\App\Core\Database::value('SELECT workspace_id FROM campaigns WHERE id = ?', [$data['campaign_id']]) !== (int)$data['workspace_id']) {
            throw \App\Core\ValidationException::one('campaign_id', 'The campaign belongs to a different workspace.');
        }
        $id = \App\Core\Database::transaction(function () use ($id, $data, $user, $isCorrection, $reason, $violations) {
            if ($id) {
                $old = \App\Core\Database::one('SELECT * FROM lead_batches WHERE id = ? FOR UPDATE', [$id]);
                if (!$old) {
                    throw new \App\Core\HttpException(404);
                }
                $countsOnly = !PermissionService::can($user, 'leads.create', (int)$old['workspace_id']);
                PermissionService::authorize($user, 'leads.update', (int)$old['workspace_id']);
                if ($countsOnly) {
                    // Team members may update counts only.
                    $data = array_intersect_key($data, self::STAGES + ['status' => 1, 'notes' => 1]);
                }
                unset($data['workspace_id']);
                $deltas = [];
                foreach (array_keys(self::STAGES) as $s) {
                    if (isset($data[$s]) && (int)$data[$s] !== (int)$old[$s]) {
                        $deltas[$s] = (int)$data[$s] - (int)$old[$s];
                    }
                }
                \App\Core\Database::update('lead_batches', $data + ['updated_by' => $user['id']], ['id' => $id]);
                if ($deltas) {
                    \App\Core\Database::insert('lead_preparation_updates', ['lead_batch_id' => $id, 'update_date' => \App\Helpers\Dates::today(), 'field_deltas' => json_encode($deltas),
                        'is_correction' => $isCorrection && $violations ? 1 : 0, 'reason' => $reason, 'submitted_by' => $user['id']]);
                    AuditLogService::log('leads.count_change', 'lead_batch', $id, array_intersect_key($old, $deltas), array_intersect_key($data, $deltas), $reason, (int)$old['workspace_id']);
                }
                AuditLogService::log('leads.edit', 'lead_batch', $id, $old, array_diff_key($data, self::STAGES), null, (int)$old['workspace_id']);
                return $id;
            }
            PermissionService::authorize($user, 'leads.create', (int)$data['workspace_id']);
            $data['created_by'] = $user['id'];
            $data['is_demo'] = (int)\App\Core\Database::value('SELECT is_demo FROM workspaces WHERE id = ?', [$data['workspace_id']]);
            $newId = \App\Core\Database::insert('lead_batches', $data);
            AuditLogService::log('leads.create', 'lead_batch', $newId, null, $data, null, (int)$data['workspace_id']);
            return $newId;
        });
        $wid = (int)\App\Core\Database::value('SELECT workspace_id FROM lead_batches WHERE id = ?', [$id]);
        CalendarService::regenerate($wid);
        CampaignHealthService::touch($wid);
        return $id;
    }

    /** Lead allocation to a campaign. Over-allocation is blocked unless an admin marks intentional reuse. */
    public static function allocate(array $input, array $user): int
    {
        $d = \App\Core\Validator::validate($input, [
            'lead_batch_id' => 'required|int|min:1', 'campaign_id' => 'required|int|min:1', 'leads_allocated' => 'required|int|min:1',
            'is_intentional_reuse' => 'bool', 'reuse_reason' => 'string|max:1000',
        ]);
        $batch = \App\Core\Database::find('lead_batches', (int)$d['lead_batch_id']);
        $campaign = \App\Core\Database::find('campaigns', (int)$d['campaign_id']);
        if (!$batch || !$campaign || (int)$batch['workspace_id'] !== (int)$campaign['workspace_id']) {
            throw \App\Core\ValidationException::one('campaign_id', 'Choose a campaign in the same workspace as the lead batch.');
        }
        PermissionService::authorize($user, 'leads.create', (int)$batch['workspace_id']);
        return \App\Core\Database::transaction(function () use ($d, $batch, $user, $campaign) {
            $already = (int)\App\Core\Database::value('SELECT COALESCE(SUM(leads_allocated),0) FROM lead_batch_allocations WHERE lead_batch_id = ? FOR UPDATE', [(int)$batch['id']]);
            $exceeds = self::allocationExceeds((int)$batch['leads_approved'], $already, (int)$d['leads_allocated']);
            if ($exceeds) {
                if (!$d['is_intentional_reuse']) {
                    throw \App\Core\ValidationException::one('leads_allocated', sprintf('Only %s approved leads are unallocated (%s approved, %s already allocated). An admin can mark intentional reuse.',
                        number_format(max(0, (int)$batch['leads_approved'] - $already)), number_format((int)$batch['leads_approved']), number_format($already)));
                }
                PermissionService::authorize($user, 'leads.reuse');
                if (trim((string)$d['reuse_reason']) === '') {
                    throw \App\Core\ValidationException::one('reuse_reason', 'Give a reason for intentional reuse.');
                }
            }
            $row = [
                'lead_batch_id' => (int)$batch['id'], 'campaign_id' => (int)$campaign['id'], 'leads_allocated' => (int)$d['leads_allocated'],
                'is_intentional_reuse' => $exceeds ? 1 : 0, 'reuse_reason' => $exceeds ? $d['reuse_reason'] : null, 'approved_by' => $exceeds ? $user['id'] : null,
                'created_by' => $user['id'], 'is_demo' => (int)$campaign['is_demo'],
            ];
            $id = \App\Core\Database::insert('lead_batch_allocations', $row);
            AuditLogService::log($exceeds ? 'leads.intentional_reuse' : 'leads.allocate', 'lead_batch', (int)$batch['id'], null, $row, $row['reuse_reason'], (int)$batch['workspace_id']);
            return $id;
        });
    }
}
