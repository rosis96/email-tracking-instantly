<?php
declare(strict_types=1);

// Front controller. All requests (except files in public/) are routed here.
require __DIR__ . '/app/bootstrap.php';

App\Core\App::run();
