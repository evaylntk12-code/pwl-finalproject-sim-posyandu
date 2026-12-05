<?php

use App\Http\Controllers\AkunController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BalitaController;
use App\Http\Controllers\BidanController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FotoBalitaController;
use App\Http\Controllers\FotoPemeriksaanController;
use App\Http\Controllers\ImunisasiController;
use App\Http\Controllers\JadwalController;
use App\Http\Controllers\KaderController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\OrangTuaController;
use App\Http\Controllers\PemeriksaanController;
use Illuminate\Support\Facades\Route;

// ---------- Halaman bersama ----------
Route::get('/', fn () => redirect()->route('login'));
Route::get('/login', [AuthController::class, 'login'])->name('login');
Route::post('/login', [AuthController::class, 'proses'])->name('login.proses');
Route::get('/lupa-sandi', [AuthController::class, 'lupa'])->name('lupa-sandi');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Foto balita (penyimpanan privat). Dipakai bersama oleh semua role, hak aksesnya dicek di controller:
// admin, kader, dan bidan semua balita, orang tua hanya anaknya sendiri.
Route::get('/foto-balita/{balita}', [FotoBalitaController::class, 'tampil'])
    ->middleware(['auth', 'sandi.diganti'])
    ->name('balita.foto');

// Foto pemeriksaan (penyimpanan privat), aturan hak lihatnya sama: orang tua hanya milik anaknya.
Route::get('/foto-pemeriksaan/{foto}', [FotoPemeriksaanController::class, 'tampil'])
    ->middleware(['auth', 'sandi.diganti'])
    ->name('pemeriksaan.foto');

/*
|--------------------------------------------------------------------------
| Pembatasan akses (RBAC) - lihat matriks hak akses di README.md
|--------------------------------------------------------------------------
| auth          : harus sudah login (belum login -> diarahkan ke halaman login)
| role:...      : role harus termasuk yang diizinkan (kalau tidak -> 403)
| sandi.diganti : akun dengan sandi sementara wajib ganti sandi dulu
|
| Empat area, masing-masing dengan awalan URL dan nama route sendiri:
|   /admin      -> admin.*   (super admin: kelola akun bidan dan kader, melihat semua data)
|   /kader      -> kader.*   (mengelola data lapangan dan akun orang tua)
|   /bidan      -> bidan.*   (mengelola imunisasi, memantau data)
|   /orang-tua  -> ortu.*    (melihat data anak sendiri)
*/

// ---------- Area Super Admin ----------
// Akun admin hanya dibuat lewat seeder (tidak ada route untuk membuat atau mengubah admin).
Route::middleware(['auth', 'role:admin', 'sandi.diganti'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'admin'])->name('dashboard');

    // Kelola akun petugas: bidan dan kader dibuat oleh admin. {akun} = id user dengan role yang sesuai.
    Route::resource('bidan', BidanController::class)
        ->except('show')
        ->parameters(['bidan' => 'akun']);
    Route::put('bidan/{akun}/reset-sandi', [BidanController::class, 'resetSandi'])->name('bidan.reset-sandi');

    Route::resource('kader', KaderController::class)
        ->except('show')
        ->parameters(['kader' => 'akun']);
    Route::put('kader/{akun}/reset-sandi', [KaderController::class, 'resetSandi'])->name('kader.reset-sandi');

    // Hanya lihat: semua data lapangan. Admin tidak punya route tulis untuk data ini.
    Route::get('balita', [BalitaController::class, 'index'])->name('balita.index');
    Route::get('pemeriksaan', [PemeriksaanController::class, 'index'])->name('pemeriksaan.index');
    Route::get('jadwal', [JadwalController::class, 'index'])->name('jadwal.index');

    // Laporan dan akun
    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    Route::get('/laporan/excel', [LaporanController::class, 'excel'])->name('laporan.excel');
    Route::get('/ganti-sandi', [AkunController::class, 'sandi'])->name('sandi');
    Route::put('/ganti-sandi', [AkunController::class, 'perbarui'])->name('sandi.perbarui');
});

// ---------- Area Kader Posyandu ----------
Route::middleware(['auth', 'role:kader', 'sandi.diganti'])->prefix('kader')->name('kader.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'kader'])->name('dashboard');

    // Data Balita & Wali
    Route::resource('balita', BalitaController::class)
        ->except('show')
        ->parameters(['balita' => 'balita']);
    Route::put('balita/{balita}/reset-sandi', [BalitaController::class, 'resetSandi'])->name('balita.reset-sandi');

    // Pemeriksaan
    Route::resource('pemeriksaan', PemeriksaanController::class)->except('show');

    // Jadwal Kegiatan
    Route::resource('jadwal', JadwalController::class)->except('show');
    Route::patch('jadwal/{jadwal}/selesai', [JadwalController::class, 'selesai'])->name('jadwal.selesai');

    // Imunisasi: kader hanya MELIHAT (daftarnya tampil di halaman jadwal). Tidak ada route tulis di sini.

    // Laporan dan akun
    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    Route::get('/laporan/excel', [LaporanController::class, 'excel'])->name('laporan.excel');
    Route::get('/ganti-sandi', [AkunController::class, 'sandi'])->name('sandi');
    Route::put('/ganti-sandi', [AkunController::class, 'perbarui'])->name('sandi.perbarui');
});

// ---------- Area Bidan ----------
Route::middleware(['auth', 'role:bidan', 'sandi.diganti'])->prefix('bidan')->name('bidan.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'bidan'])->name('dashboard');

    // Hanya lihat: data balita, pemeriksaan, jadwal kegiatan (daftar imunisasi tampil di halaman jadwal)
    Route::get('balita', [BalitaController::class, 'index'])->name('balita.index');
    Route::get('pemeriksaan', [PemeriksaanController::class, 'index'])->name('pemeriksaan.index');
    Route::get('jadwal', [JadwalController::class, 'index'])->name('jadwal.index');

    // Imunisasi: bidan memegang penuh (jenis vaksin, siapa penerimanya, dan kapan = keputusan medis)
    Route::resource('imunisasi', ImunisasiController::class)
        ->only(['create', 'store', 'edit', 'update', 'destroy'])
        ->parameters(['imunisasi' => 'imunisasi']);
    Route::patch('imunisasi/{imunisasi}/selesai', [ImunisasiController::class, 'selesai'])->name('imunisasi.selesai');

    // Laporan dan akun
    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    Route::get('/laporan/excel', [LaporanController::class, 'excel'])->name('laporan.excel');
    Route::get('/ganti-sandi', [AkunController::class, 'sandi'])->name('sandi');
    Route::put('/ganti-sandi', [AkunController::class, 'perbarui'])->name('sandi.perbarui');
});

// ---------- Area Orang Tua ----------
Route::middleware(['auth', 'role:orang_tua', 'sandi.diganti'])->prefix('orang-tua')->name('ortu.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'ortu'])->name('dashboard');
    Route::get('/riwayat', [OrangTuaController::class, 'riwayat'])->name('riwayat');
    Route::get('/ganti-sandi', [AkunController::class, 'sandi'])->name('sandi');
    Route::put('/ganti-sandi', [AkunController::class, 'perbarui'])->name('sandi.perbarui');
});