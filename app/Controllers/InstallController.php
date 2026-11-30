<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Database;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\InstallService;

/** Installer. Refuses to run once storage/installation/installed.lock exists (InstallMiddleware). */
final class InstallController extends Controller
{
    public function index(): Response
    {
        $checks = InstallService::environmentChecks();
        $envOk = InstallService::environmentOk();
        $created = $envOk ? InstallService::ensureConfig() : false;
        $cfg = Config::database();
        $connectError = null;
        $dbExists = false;
        if ($envOk && $cfg) {
            try {
                $server = InstallService::connectServer($cfg);
                $dbExists = (bool)$server->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ' . $server->quote((string)$cfg['database']))->fetchColumn();
            } catch (\Throwable $e) {
                // Never show the password; show which keys to edit.
                $connectError = preg_replace('/\(using password: (YES|NO)\)/', '', \App\Core\Logger::scrub($e->getMessage()));
            }
        }
        return $this->view('install/index', [
            'checks' => $checks, 'envOk' => $envOk, 'createdConfig' => $created, 'cfg' => $cfg,
            'connectError' => $connectError, 'dbExists' => $dbExists, 'pageTitle' => 'Install',
        ], 'install');
    }

    public function run(): Response
    {
        if (!InstallService::environmentOk()) {
            Session::flash('error', 'Fix the environment checks first.');
            return Response::redirect('/install');
        }
        $cfg = Config::database();
        if (!$cfg) {
            InstallService::ensureConfig();
            $cfg = Config::database();
        }
        try {
            $log = InstallService::installDatabase($cfg);
        } catch (\Throwable $e) {
            \App\Core\Logger::exception($e);
            Session::flash('error', 'Database setup failed: ' . \App\Core\Logger::scrub($e->getMessage()));
            return Response::redirect('/install');
        }
        Session::set('install_log', $log);
        return Response::redirect('/install/admin');
    }

    public function adminForm(): Response
    {
        $cfg = Config::database();
        try {
            Database::pdo();
            $hasSchema = (int)Database::value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'") > 0;
        } catch (\Throwable) {
            $hasSchema = false;
        }
        if (!$cfg || !$hasSchema) {
            return Response::redirect('/install');
        }
        $adminExists = InstallService::adminExists();
        return $this->view('install/admin', ['log' => Session::get('install_log', []), 'adminExists' => $adminExists, 'pageTitle' => 'Create administrator'], 'install');
    }

    public function adminStore(): Response
    {
        if (InstallService::adminExists()) {
            // Existing database: finishing only writes the lock.
            InstallService::writeLock();
            Session::flash('success', 'Installation finished. Sign in with your existing administrator account.');
            return Response::redirect('/login');
        }
        try {
            InstallService::createAdmin($this->request->str('name'), $this->request->str('email'), (string)$this->request->input('password', ''), (string)$this->request->input('password_confirm', ''));
        } catch (ValidationException $e) {
            Session::flashInput($this->request->body, $e->errors);
            Session::flash('error', implode(' ', $e->errors));
            return Response::redirect('/install/admin');
        }
        Session::forget('install_log');
        Session::flash('success', 'Administrator created. Sign in to continue.');
        return Response::redirect('/login');
    }
}
