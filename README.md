# SIM Posyandu Balita (Kelompok 3)

Sistem Informasi Manajemen Posyandu Balita berbasis Laravel 12.

## Cara menjalankan

1. `composer install`
2. Salin `.env.example` menjadi `.env`, lalu `php artisan key:generate`
3. Buat database kosong `posyandu_balita` di phpMyAdmin (MySQL XAMPP menyala)
4. `php artisan migrate:fresh --seed` (menghapus semua tabel, hanya untuk database pengembangan)
5. `php artisan serve`, lalu buka http://127.0.0.1:8000

## Akun demo (kata sandi: `password`)

| Role | Email |
|---|---|
| Super Admin | admin@email.com |
| Kader | kader@email.com |
| Bidan | bidan@email.com |
| Orang tua | wali1@email.com, wali2@email.com, wali3@email.com |

## Hak akses (RBAC)

| Fitur | Super Admin | Kader | Bidan | Orang tua |
|---|:---:|:---:|:---:|:---:|
| Akun bidan dan kader | **Kelola** | - | - | - |
| Balita, akun orang tua, pemeriksaan, foto, jadwal kegiatan | Lihat | **Kelola** | Lihat | Lihat milik anaknya |
| Imunisasi | Lihat | Lihat | **Kelola** | Lihat milik anaknya |
| Laporan (cetak PDF, unduh Excel) | Ya | Ya | Ya | - |

- Akun Super Admin hanya dari seeder. Bidan dan kader dibuat Super Admin. Akun orang tua dibuat otomatis oleh kader saat mendaftarkan balita.
- Role disimpan di `users.role` dan dijaga middleware `CekRole` di sisi server. Belum login diarahkan ke `/login`, role tidak sesuai mendapat 403.
- Foto disimpan di penyimpanan privat dan hanya bisa dibuka setelah login sesuai hak akses.

## Business workflow

**Workflow utama: siklus imunisasi** (`App\Services\ImunisasiService`)

```
Bidan menjadwalkan -> Terjadwal --(bidan menekan Selesai)--> Selesai (terkunci)
```

Saat **Selesai**, satu `DB::transaction` mengubah status dan membuat jadwal imunisasi berikutnya (bila diisi). Jika salah satu gagal, semuanya dibatalkan (rollback).

Business rule:
- Hanya Terjadwal -> Selesai yang valid. Selesai dua kali ditolak.
- Tidak boleh Selesai sebelum tanggalnya.
- Data Selesai terkunci (tidak bisa diubah, dihapus, atau dikembalikan).
- Jadwal berikutnya tidak dibuat ganda. Vaksin sejenis di tanggal yang sama untuk satu balita ditolak.
- Hanya bidan yang mengelola imunisasi.

**Workflow lain (juga memakai transaction):**
- Pendaftaran balita: akun orang tua dan data balita dibuat bersama (`users`, `toddlers`). Jika gagal, akun dan foto dibatalkan.
- Pemeriksaan: data dan maksimal 3 foto disimpan bersama (`examinations`, `examination_photos`). Pemeriksaan bulan lalu terkunci.

## Pengujian

`php artisan test` (mencakup hak akses, super admin, workflow, foto, dan laporan).