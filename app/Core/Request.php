<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    public string $method;
    public string $path;
    public array $query;
    public array $body;
    public array $params = [];
    private ?array $json = null;

    public function __construct()
    {
        $this->query = $_GET;
        $this->body = $_POST;
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method === 'POST' && isset($_POST['_method'])) {
            $override = strtoupper((string)$_POST['_method']);
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $override;
            }
        }
        $this->method = $method;

        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $uri = rawurldecode($uri);
        $base = base_path_prefix();
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        if (str_starts_with($uri, '/index.php')) {
            $uri = substr($uri, strlen('/index.php'));
        }
        $uri = '/' . trim($uri, '/');
        $this->path = $uri;

        if ($this->isJsonBody()) {
            $raw = file_get_contents('php://input') ?: '';
            $decoded = json_decode($raw, true);
            $this->json = is_array($decoded) ? $decoded : [];
            $this->body = array_merge($this->body, $this->json);
        }
    }

    public function isJsonBody(): bool
    {
        return str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json');
    }

    public function isAjax(): bool
    {
        return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
            || str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || str_starts_with($this->path, '/api/');
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function all(): array
    {
        return array_merge($this->query, $this->body);
    }

    public function only(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            if (array_key_exists($k, $this->body)) {
                $out[$k] = $this->body[$k];
            }
        }
        return $out;
    }

    public function int(string $key, int $default = 0): int
    {
        $v = $this->input($key);
        return is_numeric($v) ? (int)$v : $default;
    }

    public function intOrNull(string $key): ?int
    {
        $v = $this->input($key);
        return is_numeric($v) && (int)$v > 0 ? (int)$v : null;
    }

    public function str(string $key, string $default = ''): string
    {
        $v = $this->input($key);
        return is_scalar($v) ? trim((string)$v) : $default;
    }

    public function ip(): string
    {
        return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    public function csrfToken(): ?string
    {
        return $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($this->body['_csrf'] ?? null);
    }

    public function param(string $key): ?string
    {
        return $this->params[$key] ?? null;
    }
}
