<?php

namespace App\Http\Controllers;

use App\Models\User;

/** Kelola akun Bidan (khusus admin). Logikanya ada di AkunStafController. */
class BidanController extends AkunStafController
{
    protected function role(): string
    {
        return User::ROLE_BIDAN;
    }

    protected function label(): string
    {
        return 'Bidan';
    }
}