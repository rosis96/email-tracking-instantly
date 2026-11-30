<?php
declare(strict_types=1);

namespace App\Core;

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\InstallMiddleware;
use App\Services\AuthenticationService;
use App\Services\PermissionService;

final class App
{
    public static function run(): void
    {
        $request = new Request();
        try {
            $response = self::handle($request);
        } catch (\Throwable $e) {
            $response = self::handleException($e, $request);
        }
        $response->send();
    }

    public static function handle(Request $request): Response
    {
        Session::start();

        $install = InstallMiddleware::handle($request);
        if ($install) {
            return $install;
        }

        $router = new Router();
        (require BASE_PATH . '/routes/web.php')($router);
        (require BASE_PATH . '/routes/ajax.php')($router);

        [$route, $params, $mismatch] = $router->match($request->method, $request->path);
        if (!$route) {
            throw new HttpException($mismatch ? 405 : 404, $mismatch ? 'Method not allowed.' : '');
        }
        $request->params = $params;
        $options = $route['options'];

        if (!in_array($request->method, ['GET', 'HEAD'], true)) {
            CsrfMiddleware::handle($request);
        }

        $user = null;
        if (InstallMiddleware::isInstalled()) {
            $user = AuthenticationService::currentUser();
        }
        View::$shared['currentUser'] = $user;
        View::$shared['request'] = $request;

        if (($options['auth'] ?? true) === true) {
            $guard = AuthMiddleware::handle($request, $user);
            if ($guard) {
                return $guard;
            }
            if (!empty($options['ability']) && !PermissionService::can($user, $options['ability'], null)) {
                throw new HttpException(403);
            }
        }

        [$class, $method] = $route['handler'];
        $controller = new $class($request, $user);
        $result = $controller->$method(...array_values(array_map(
            static fn($v) => ctype_digit((string)$v) ? (int)$v : $v,
            $params
        )));
        if ($result instanceof Response) {
            return $result;
        }
        if (is_array($result)) {
            return Response::json($result);
        }
        return Response::html((string)$result);
    }

    public static function handleException(\Throwable $e, Request $request): Response
    {
        $ajax = $request->isAjax();
        if ($e instanceof ValidationException) {
            if ($ajax) {
                return Response::json(['error' => $e->getMessage(), 'errors' => $e->errors], 422);
            }
            Session::flashInput($request->body, $e->errors);
            Session::flash('error', $e->getMessage() . (count($e->errors) ? ' ' . implode(' ', array_slice(array_values($e->errors), 0, 3)) : ''));
            return Response::back('/');
        }
        if ($e instanceof HttpException) {
            if ($ajax) {
                return Response::json(['error' => $e->getMessage()], $e->status);
            }
            return self::errorPage($e->status, $e->getMessage());
        }
        Logger::exception($e);
        $dbDown = $e instanceof \PDOException && in_array((int)$e->getCode(), [2002, 2006, 1045, 1049, 2003], true)
            || ($e instanceof \PDOException && preg_match('/SQLSTATE\[(HY000|08)/', $e->getMessage()) && str_contains($e->getMessage(), 'connect'));
        $message = $dbDown
            ? 'The database is not reachable right now. Check that MySQL/MariaDB is running and that config/database.php is correct. Details were written to the application log.'
            : 'An unexpected error occurred. The details were written to storage/logs.';
        if (Config::get('app.debug')) {
            $message .= ' [' . get_class($e) . ': ' . Logger::scrub($e->getMessage()) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . ']';
        }
        if ($ajax) {
            return Response::json(['error' => $message], $dbDown ? 503 : 500);
        }
        return self::errorPage($dbDown ? 503 : 500, $message);
    }

    public static function errorPage(int $status, string $message): Response
    {
        $titles = [403 => 'Access denied', 404 => 'Not found', 405 => 'Method not allowed', 419 => 'Form expired', 429 => 'Too many requests', 500 => 'Something went wrong', 503 => 'Database unavailable'];
        try {
            $layout = (View::$shared['currentUser'] ?? null) ? 'app' : 'auth';
            $html = View::render('errors/error', [
                'status' => $status,
                'title' => $titles[$status] ?? 'Error',
                'message' => $message,
                'pageTitle' => $titles[$status] ?? 'Error',
            ], $layout);
        } catch (\Throwable $inner) {
            Logger::exception($inner);
            $html = '<!doctype html><meta charset="utf-8"><title>Error</title><body style="font-family:sans-serif;padding:40px"><h1>'
                . e($titles[$status] ?? 'Error') . '</h1><p>' . e($message) . '</p></body>';
        }
        return Response::html($html, $status);
    }
}
