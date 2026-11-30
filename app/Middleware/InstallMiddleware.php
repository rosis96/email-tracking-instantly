<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

final class InstallMiddleware
{
    public static function lockFile(): string
    {
        return BASE_PATH . '/storage/installation/installed.lock';
    }

    public static function isInstalled(): bool
    {
        return is_file(self::lockFile());
    }

    /** Before installation only /install routes run; after installation /install is refused. */
    public static function handle(Request $request): ?Response
    {
        $isInstallRoute = $request->path === '/install' || str_starts_with($request->path, '/install/');
        if (!self::isInstalled()) {
            if (!$isInstallRoute) {
                return Response::redirect('/install');
            }
            return null;
        }
        if ($isInstallRoute) {
            throw new HttpException(404, 'The application is already installed. The installer is disabled.');
        }
        return null;
    }
}
