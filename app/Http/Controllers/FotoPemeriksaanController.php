<?php

namespace App\Http\Controllers;

use App\Models\ExaminationPhoto;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Menyajikan foto pemeriksaan dari penyimpanan privat. File tidak punya URL publik,
 * jadi hanya bisa dibuka lewat route ini setelah login dan lolos pengecekan hak akses.
 */
class FotoPemeriksaanController extends Controller
{
    public function tampil(Request $request, ExaminationPhoto $foto)
    {
        $user = $request->user();

        // Admin, kader, dan bidan boleh melihat semua. Orang tua hanya foto pemeriksaan anaknya sendiri.
        $boleh = $user->hasRole(User::ROLE_ADMIN, User::ROLE_KADER, User::ROLE_BIDAN)
            || ($user->hasRole(User::ROLE_ORANG_TUA)
                && $foto->examination->toddler->user_id === $user->id);

        abort_unless($boleh, 403, 'Anda tidak berhak melihat foto ini.');

        $disk = Storage::disk('local');
        abort_if(! $disk->exists($foto->path), 404);

        return $disk->response($foto->path, null, [
            'Cache-Control'          => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}