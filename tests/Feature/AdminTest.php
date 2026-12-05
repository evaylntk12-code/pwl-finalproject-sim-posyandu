<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\ExaminationPhoto;
use App\Models\Toddler;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Menguji role super admin: hanya melihat data lapangan (tanpa hak tulis),
 * boleh melihat foto dan laporan, dan tidak bisa mengelola data milik role lain.
 */
class AdminTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function akun(string $role): User
    {
        $this->urut++;

        return User::create([
            'name'                 => 'Akun ' . $role . ' ' . $this->urut,
            'email'                => $role . $this->urut . '@uji.test',
            'password'             => 'password',
            'role'                 => $role,
            'must_change_password' => false,
        ]);
    }

    private function balita(): Toddler
    {
        $wali = $this->akun(User::ROLE_ORANG_TUA);

        return Toddler::create([
            'user_id'    => $wali->id,
            'name'       => 'Balita ' . $wali->id,
            'birth_date' => now()->subMonths(10)->toDateString(),
            'gender'     => 'P',
        ]);
    }

    private function pemeriksaan(Toddler $balita): Examination
    {
        return Examination::create([
            'toddler_id'         => $balita->id,
            'examination_date'   => now()->toDateString(),
            'weight'             => 9.5,
            'height'             => 74,
            'head_circumference' => 45,
            'arm_circumference'  => 14,
            'nutrition_status'   => 'Gizi Kurang',
        ]);
    }

    public function test_dashboard_admin_menampilkan_ringkasan(): void
    {
        $balita = $this->balita();
        $this->pemeriksaan($balita);
        $this->akun(User::ROLE_BIDAN);
        $this->akun(User::ROLE_KADER);

        $this->actingAs($this->akun(User::ROLE_ADMIN))
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Halo, Super Admin!')
            ->assertSee($balita->name)
            ->assertSee('Akun bidan')
            ->assertSee('Akun kader');
    }

    public function test_admin_tidak_bisa_menulis_data_lapangan(): void
    {
        $admin   = $this->akun(User::ROLE_ADMIN);
        $balita  = $this->balita();
        $periksa = $this->pemeriksaan($balita);

        // Route tulis ada di area kader dan bidan, jadi ditolak middleware (403)
        $this->actingAs($admin)->post('/kader/balita', ['name' => 'X'])->assertForbidden();
        $this->actingAs($admin)->delete("/kader/balita/{$balita->id}")->assertForbidden();
        $this->actingAs($admin)->post('/kader/pemeriksaan', ['toddler_id' => $balita->id])->assertForbidden();
        $this->actingAs($admin)->put("/kader/pemeriksaan/{$periksa->id}", [])->assertForbidden();
        $this->actingAs($admin)->delete("/kader/pemeriksaan/{$periksa->id}")->assertForbidden();
        $this->actingAs($admin)->post('/kader/jadwal', [])->assertForbidden();
        $this->actingAs($admin)->post('/bidan/imunisasi', ['toddler_id' => $balita->id])->assertForbidden();

        // Di area admin route tulis data lapangan memang tidak ada
        $this->actingAs($admin)->post('/admin/balita', ['name' => 'X'])->assertStatus(405);
        $this->actingAs($admin)->get('/admin/balita/tambah')->assertNotFound();

        $this->assertSame(1, Toddler::count());
        $this->assertSame(1, Examination::count());
    }

    public function test_halaman_lihat_admin_tidak_menampilkan_tombol_tulis(): void
    {
        $this->pemeriksaan($this->balita());
        $admin = $this->akun(User::ROLE_ADMIN);

        $this->actingAs($admin)->get('/admin/balita')->assertOk()->assertDontSee('+ Tambah Balita');
        $this->actingAs($admin)->get('/admin/pemeriksaan')->assertOk()->assertDontSee('+ Tambah Pemeriksaan');
        $this->actingAs($admin)->get('/admin/jadwal')
            ->assertOk()
            ->assertDontSee('+ Tambah Jadwal')
            ->assertDontSee('+ Jadwalkan Imunisasi');
    }

    public function test_admin_bisa_melihat_foto_dan_mengunduh_laporan(): void
    {
        $balita  = $this->balita();
        $periksa = $this->pemeriksaan($balita);

        Storage::disk('local')->put('pemeriksaan/uji.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $foto = ExaminationPhoto::create(['examination_id' => $periksa->id, 'path' => 'pemeriksaan/uji.png']);

        $admin = $this->akun(User::ROLE_ADMIN);

        $this->actingAs($admin)->get("/foto-pemeriksaan/{$foto->id}")->assertOk();
        $this->actingAs($admin)->get('/admin/pemeriksaan')->assertOk()->assertSee("/foto-pemeriksaan/{$foto->id}", false);
        $this->actingAs($admin)->get('/admin/laporan')->assertOk()->assertSee('Cetak Excel');
        $this->actingAs($admin)->get('/admin/laporan/excel?tab=pemeriksaan')->assertOk();
    }

    public function test_admin_ikut_di_menu_dan_label_navbar(): void
    {
        $this->actingAs($this->akun(User::ROLE_ADMIN))
            ->get('/admin/dashboard')
            ->assertSee('Super Admin')
            ->assertSee('Akun Bidan')
            ->assertSee('Akun Kader')
            ->assertDontSee('Tambah Balita');
    }

    public function test_seeder_membuat_satu_akun_admin(): void
    {
        $this->seed();

        $this->assertSame(1, User::where('role', User::ROLE_ADMIN)->count());

        $this->post('/login', ['email' => 'admin@email.com', 'password' => 'password'])
            ->assertRedirect('/admin/dashboard');
    }
}