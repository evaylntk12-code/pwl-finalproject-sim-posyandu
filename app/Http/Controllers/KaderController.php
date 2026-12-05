<?php

namespace App\Http\Controllers;

use App\Models\User;

/** Kelola akun Kader (khusus admin). Logikanya ada di AkunStafController. */
class KaderController extends AkunStafController
{
    protected function role(): string
    {
        return User::ROLE_KADER;
    }

    protected function label(): string
    {
        return 'Kader';
    }
}