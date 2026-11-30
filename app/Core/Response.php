<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = [],
        public ?\Closure $stream = null,
    ) {
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        return new self((string)$json, $status, ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    public static function redirect(string $to, int $status = 302): self
    {
        if (!preg_match('#^https?://#', $to)) {
            $to = url($to);
        }
        return new self('', $status, ['Location' => $to]);
    }

    public static function back(string $fallback = '/'): self
    {
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($ref !== '' && $host !== '' && parse_url($ref, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
            return new self('', 302, ['Location' => $ref]);
        }
        return self::redirect($fallback);
    }

    /** Streams a CSV with UTF-8 BOM so Excel opens it correctly. */
    public static function csv(string $filename, array $header, iterable $rows): self
    {
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
        return new self('', 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-store',
        ], static function () use ($header, $rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, ',', '"', '\\');
            foreach ($rows as $row) {
                $clean = array_map(static function ($v) {
                    $s = (string)($v ?? '');
                    // Neutralise spreadsheet formula injection.
                    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@'], true) && !is_numeric($s)) {
                        $s = "'" . $s;
                    }
                    return $s;
                }, array_values($row));
                fputcsv($out, $clean, ',', '"', '\\');
            }
            fclose($out);
        });
    }

    public static function download(string $path, string $filename, string $type = 'application/octet-stream'): self
    {
        return new self('', 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"',
            'Content-Length' => (string)filesize($path),
            'Cache-Control' => 'no-store',
        ], static function () use ($path): void {
            readfile($path);
        });
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            header('Referrer-Policy: same-origin');
            foreach ($this->headers as $k => $v) {
                header($k . ': ' . $v);
            }
        }
        if ($this->stream) {
            ($this->stream)();
            return;
        }
        echo $this->body;
    }
}
