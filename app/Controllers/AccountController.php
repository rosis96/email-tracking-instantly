<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Response;
use App\Core\Validator;

final class AccountController extends Controller
{
    public function index(): Response
    {
        return $this->view('settings/account', ['pageTitle' => 'Preferences', 'prefs' => $this->user['prefs']]);
    }

    public function update(): Response
    {
        $d = Validator::validate($this->request->body, [
            'theme' => 'required|in:light,dark,system',
            'default_date_range' => 'required|in:today,yesterday,this_week,last_week,this_month,last_month,billing_cycle',
            'table_page_size' => 'required|in:25,50,100',
            'sidebar_collapsed' => 'bool',
        ]);
        $d['table_page_size'] = (int)$d['table_page_size'];
        Database::run('INSERT INTO user_preferences (user_id, theme, default_date_range, table_page_size, sidebar_collapsed) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE theme = VALUES(theme), default_date_range = VALUES(default_date_range), table_page_size = VALUES(table_page_size), sidebar_collapsed = VALUES(sidebar_collapsed)',
            [$this->user['id'], $d['theme'], $d['default_date_range'], $d['table_page_size'], $d['sidebar_collapsed']]);
        return $this->done('Preferences saved.', '/account');
    }
}
