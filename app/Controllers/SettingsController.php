<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Helpers\Dates;
use App\Services\AuditLogService;
use App\Services\BackupService;
use App\Services\DemoDataService;
use App\Services\SettingsService;

final class SettingsController extends Controller
{
    public function index(): Response
    {
        $lookups = [];
        foreach (Database::all('SELECT * FROM lookup_options ORDER BY `group`, sort_order, value') as $l) {
            $lookups[$l['group']][] = $l;
        }
        return $this->view('settings/index', [
            'pageTitle' => 'Settings',
            'schema' => SettingsService::schema(),
            'values' => SettingsService::all(),
            'lookups' => $lookups,
            'backups' => BackupService::list(),
            'demoCount' => (int)Database::value('SELECT COUNT(*) FROM workspaces WHERE is_demo = 1'),
            'tab' => (string)($this->request->query['tab'] ?? 'General'),
        ]);
    }

    public function update(): Response
    {
        $schema = SettingsService::schema();
        $group = (string)$this->request->input('_group', '');
        if (!isset($schema[$group])) {
            throw new HttpException(422, 'Unknown settings group.');
        }
        $errors = [];
        $new = [];
        foreach ($schema[$group] as $key => $def) {
            $field = str_replace('.', '__', $key);
            $raw = $this->request->body[$field] ?? null;
            [$label, $type] = $def;
            switch ($type) {
                case 'int':
                    if (!is_numeric($raw) || (int)$raw < 0 || floor((float)$raw) != (float)$raw) {
                        $errors[$field] = "$label must be a whole number ≥ 0.";
                    } else {
                        $new[$key] = (int)$raw;
                    }
                    break;
                case 'number':
                    if (!is_numeric($raw) || (float)$raw <= 0) {
                        $errors[$field] = "$label must be greater than 0.";
                    } else {
                        $new[$key] = (float)$raw;
                    }
                    break;
                case 'rate':
                    if (!is_numeric($raw) || (float)$raw < 0 || (float)$raw > 100) {
                        $errors[$field] = "$label must be between 0 and 100%.";
                    } else {
                        $new[$key] = round((float)$raw / 100, 6);
                    }
                    break;
                case 'bool':
                    $new[$key] = in_array($raw, ['1', 'on', 1, true], true);
                    break;
                case 'weekdays':
                    $new[$key] = Dates::parseWeekdays(is_array($raw) ? $raw : [], []);
                    if (!$new[$key]) {
                        $errors[$field] = 'Choose at least one sending weekday.';
                    }
                    break;
                case 'timezone':
                    if (!in_array($raw, \DateTimeZone::listIdentifiers(), true)) {
                        $errors[$field] = 'Choose a valid timezone.';
                    } else {
                        $new[$key] = $raw;
                    }
                    break;
                case 'select':
                    if (!array_key_exists((string)$raw, $def[2])) {
                        $errors[$field] = "$label has an invalid value.";
                    } else {
                        $new[$key] = (string)$raw;
                    }
                    break;
                default:
                    $new[$key] = mb_substr(trim((string)$raw), 0, 190);
            }
        }
        if ($group === 'Health and thresholds' && !$errors) {
            if (!($new['health.on_track'] > $new['health.needs_attention'] && $new['health.needs_attention'] > $new['health.at_risk'])) {
                $errors['health__needs_attention'] = 'Thresholds must decrease: On Track > Needs Attention > At Risk.';
            }
        }
        if ($errors) {
            throw new ValidationException($errors);
        }
        $old = SettingsService::all();
        Database::transaction(function () use ($new, $old) {
            foreach ($new as $k => $v) {
                SettingsService::set($k, $v, (int)$this->user['id']);
            }
            AuditLogService::log('settings.change', 'settings', null, array_intersect_key($old, $new), $new);
        });
        Database::run('UPDATE workspaces SET health_calculated_at = NULL'); // thresholds may have changed
        return $this->done('Settings saved.', '/settings?tab=' . rawurlencode($group));
    }

    public function lookupStore(): Response
    {
        $d = Validator::validate($this->request->body, ['group' => 'required|in:infrastructure_provider,email_provider,lead_source,industry', 'value' => 'required|string|max:120']);
        if (Database::value('SELECT id FROM lookup_options WHERE `group` = ? AND value = ?', [$d['group'], $d['value']])) {
            throw ValidationException::one('value', 'That option already exists.');
        }
        $max = (int)Database::value('SELECT COALESCE(MAX(sort_order),0) FROM lookup_options WHERE `group` = ?', [$d['group']]);
        $id = Database::insert('lookup_options', ['group' => $d['group'], 'value' => $d['value'], 'sort_order' => $max + 10, 'is_active' => 1]);
        AuditLogService::log('settings.lookup_add', 'lookup_option', $id, null, $d);
        return $this->done('Option added.', '/settings?tab=Lookups');
    }

    public function lookupToggle(int $id): Response
    {
        $l = Database::find('lookup_options', $id);
        $this->notFoundUnless($l);
        Database::update('lookup_options', ['is_active' => (int)$l['is_active'] ? 0 : 1], ['id' => $id]);
        AuditLogService::log('settings.lookup_toggle', 'lookup_option', $id, ['is_active' => $l['is_active']], ['is_active' => (int)$l['is_active'] ? 0 : 1]);
        return $this->done((int)$l['is_active'] ? 'Option hidden.' : 'Option restored.', '/settings?tab=Lookups');
    }

    public function backupCreate(): Response
    {
        $r = BackupService::create((int)$this->user['id']);
        return $this->done(sprintf('Backup created: %s (%s, %s KB).', $r['file'], $r['method'], number_format($r['bytes'] / 1024, 1)), '/settings?tab=' . rawurlencode('Backup & data'));
    }

    public function backupDownload(string $name): Response
    {
        $path = BackupService::pathFor($name);
        $this->notFoundUnless($path);
        AuditLogService::log('database.backup_download', 'database', null, null, ['file' => $name]);
        return Response::download($path, $name, 'application/sql');
    }

    public function demoEnable(): Response
    {
        $n = DemoDataService::generate((int)$this->user['id']);
        SettingsService::set('demo.enabled', true, (int)$this->user['id']);
        AuditLogService::log('demo.enable', 'settings', null, null, ['workspaces' => $n]);
        return $this->done("Demo data created ($n fictional workspaces prefixed “DEMO —”).", '/');
    }

    public function demoRemove(): Response
    {
        $n = DemoDataService::remove();
        SettingsService::set('demo.enabled', false, (int)$this->user['id']);
        AuditLogService::log('demo.remove', 'settings', null, null, ['rows_deleted' => $n]);
        return $this->done("Removed $n demo rows. Real data was not touched.", '/settings?tab=' . rawurlencode('Demo data'));
    }
}
