<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Response;

/** CSV exports, generated on the server with a UTF-8 BOM (Excel friendly). */
final class ExportService
{
    /**
     * @param array<int, array{0:string,1:callable|string}> $columns [header, key-or-callback]
     */
    public static function csv(string $name, array $columns, iterable $rows): Response
    {
        $header = array_map(static fn($c) => $c[0], $columns);
        $gen = (static function () use ($columns, $rows) {
            foreach ($rows as $r) {
                $line = [];
                foreach ($columns as $c) {
                    $v = is_callable($c[1]) ? ($c[1])($r) : ($r[$c[1]] ?? '');
                    if (is_float($v)) {
                        $v = is_finite($v) ? round($v, 4) : '';
                    }
                    $line[] = $v;
                }
                yield $line;
            }
        })();
        AuditLogService::log('export.csv', 'export', null, null, ['name' => $name]);
        return Response::csv($name . '_' . gmdate('Ymd_His') . '.csv', $header, $gen);
    }

    /** Rate as a percentage number for CSV (1 decimal) or blank for N/A. */
    public static function pct(?float $v): string
    {
        return $v === null ? 'N/A' : number_format($v * 100, 1, '.', '');
    }
}
