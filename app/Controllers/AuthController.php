<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\AuditLogService;
use App\Services\AuthenticationService;

final class AuthController extends Controller
{
    public function loginForm(): Response
    {
        if ($this->user) {
            return Response::redirect('/');
        }
        return $this->view('auth/login', ['pageTitle' => 'Sign in'], 'auth');
    }

    public function login(): Response
    {
        $email = $this->request->str('email');
        try {
            AuthenticationService::attempt($email, (string)$this->request->input('password', ''), $this->request->ip());
        } catch (ValidationException $e) {
            Session::flashInput(['email' => $email]);
            Session::flash('error', $e->getMessage());
            return Response::redirect('/login');
        }
        $to = Session::get('_intended', '/');
        Session::forget('_intended');
        return Response::redirect(is_string($to) && str_starts_with($to, '/') && !str_starts_with($to, '//') ? $to : '/');
    }

    public function logout(): Response
    {
        AuthenticationService::logout();
        Session::start();
        Session::flash('success', 'You have been signed out.');
        return Response::redirect('/login');
    }

    public function passwordForm(): Response
    {
        return $this->view('auth/password', ['pageTitle' => 'Change password', 'forced' => (int)$this->user['must_change_password'] === 1], 'auth');
    }

    public function passwordUpdate(): Response
    {
        $row = Database::one('SELECT password_hash FROM users WHERE id = ?', [$this->user['id']]);
        $current = (string)$this->request->input('current_password', '');
        $new = (string)$this->request->input('password', '');
        $errors = [];
        if (!password_verify($current, (string)$row['password_hash'])) {
            $errors['current_password'] = 'Your current password is incorrect.';
        }
        $errors += AuthenticationService::validatePassword($new, (string)$this->request->input('password_confirm', ''));
        if (!$errors && password_verify($new, (string)$row['password_hash'])) {
            $errors['password'] = 'Choose a password different from the current one.';
        }
        if ($errors) {
            Session::flashInput([], $errors);
            Session::flash('error', implode(' ', $errors));
            return Response::redirect('/account/password');
        }
        Database::transaction(function () use ($new) {
            Database::update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT), 'must_change_password' => 0, 'updated_by' => $this->user['id']], ['id' => $this->user['id']]);
            AuditLogService::log('user.password_change', 'user', (int)$this->user['id'], null, ['password' => 'changed']);
        });
        Session::regenerate();
        Session::flash('success', 'Password changed.');
        return Response::redirect('/');
    }
}
