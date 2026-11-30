<?php
declare(strict_types=1);

use App\Controllers\ApiController;
use App\Core\Router;

// JSON endpoints. All require authentication; unauthorised requests get {error} JSON with 401/403.
return static function (Router $r): void {
    $r->get('/api/notifications', [ApiController::class, 'notifications']);
    $r->post('/api/notifications/read', [ApiController::class, 'notificationsRead']);
    $r->post('/api/preferences', [ApiController::class, 'preferences']);
    $r->get('/api/charts/{name}', [ApiController::class, 'chart']);
    $r->get('/api/capacity', [ApiController::class, 'capacity']);
    $r->post('/api/allocations/check', [ApiController::class, 'allocationCheck']);
    $r->post('/api/forecast/preview', [ApiController::class, 'forecastPreview']);
    $r->post('/api/forecast/reverse', [ApiController::class, 'reverse']);
    $r->get('/api/calendar', [ApiController::class, 'calendar']);
};
