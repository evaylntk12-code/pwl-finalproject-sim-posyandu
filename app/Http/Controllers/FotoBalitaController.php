<?php

namespace App\Http\Controllers;

use App\Models\Toddler;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Menyajikan foto balita dari penyimpanan privat. File tidak punya URL publik,
 * jadi hanya bisa dibuka lewat route ini setelah login dan lolos pengecekan hak akses.
 */
class FotoBalitaController extends Controller
{
    public function tampil(Request $request, Toddler $balita)
    {
        $user = $request->user();

        // Admin, kader, dan bidan boleh melihat semua balita. Orang tua hanya anaknya sendiri.
        $boleh = $user->hasRole(User::ROLE_ADMIN, User::ROLE_KADER, User::ROLE_BIDAN)
            || ($user->hasRole(User::ROLE_ORANG_TUA) && $balita->user_id === $user->id);

        abort_unless($boleh, 403, 'Anda tidak berhak melihat foto ini.');

        $disk = Storage::disk('local');
        abort_if(! $balita->photo || ! $disk->exists($balita->photo), 404);

        return $disk->response($balita->photo, null, [
            'Cache-Control'          => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}