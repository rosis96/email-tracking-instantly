<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class AuthMiddleware
{
    public static function handle(Request $request, ?array $user): ?Response
    {
        if ($user === null) {
            if ($request->isAjax()) {
                return Response::json(['error' => 'Your session has ended. Please sign in again.'], 401);
            }
            if ($request->method === 'GET') {
                Session::set('_intended', $request->path . ($request->query ? '?' . http_build_query($request->query) : ''));
            }
            return Response::redirect('/login');
        }
        if (!empty($user['must_change_password']) && !in_array($request->path, ['/account/password', '/logout'], true)) {
            if ($request->isAjax()) {
                return Response::json(['error' => 'You must change your temporary password first.'], 403);
            }
            return Response::redirect('/account/password');
        }
        return null;
    }
}
