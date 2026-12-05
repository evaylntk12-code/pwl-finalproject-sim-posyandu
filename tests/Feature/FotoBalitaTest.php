<?php

namespace Tests\Feature;

use App\Models\Toddler;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Menguji foto balita: hanya kader yang mengunggah, penyimpanan privat,
 * dan hak melihat foto (kader dan bidan semua balita, orang tua hanya anaknya).
 */
class FotoBalitaTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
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

    /** Gambar PNG 1x1 asli, supaya lolos validasi image tanpa butuh ekstensi GD. */
    private function png(string $nama = 'foto.png'): UploadedFile
    {
        $isi = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($nama, $isi);
    }

    private function dataBalita(array $ubah = []): array
    {
        $this->urut++;

        return $ubah + [
            'name'          => 'Balita Uji ' . $this->urut,
            'birth_date'    => now()->subMonths(10)->toDateString(),
            'gender'        => 'L',
            'guardian_name' => 'Wali Uji ' . $this->urut,
            'email'         => 'wali' . $this->urut . '@uji.test',
            'password'      => 'rahasia123',
        ];
    }

    /** Balita yang sudah punya foto (dibuat lewat kader seperti pemakaian nyata). */
    private function balitaBerfoto(): Toddler
    {
        $this->actingAs($this->akun(User::ROLE_KADER))
            ->post('/kader/balita', $this->dataBalita(['photo' => $this->png()]))
            ->assertRedirect('/kader/balita');

        return Toddler::latest('id')->firstOrFail();
    }

    // ---------- Unggah: hanya kader ----------

    public function test_kader_menambah_balita_dengan_foto_di_penyimpanan_privat(): void
    {
        $balita = $this->balitaBerfoto();

        $this->assertNotNull($balita->photo);
        $this->assertStringStartsWith('balita/', $balita->photo);
        Storage::disk('local')->assertExists($balita->photo);
        Storage::disk('public')->assertMissing($balita->photo); // tidak ada di penyimpanan publik
    }

    public function test_foto_bersifat_opsional(): void
    {
        $this->actingAs($this->akun(User::ROLE_KADER))
            ->post('/kader/balita', $this->dataBalita())
            ->assertRedirect('/kader/balita');

        $this->assertNull(Toddler::firstOrFail()->photo);
    }

    public function test_file_yang_bukan_foto_jpg_png_ditolak(): void
    {
        $kader = $this->akun(User::ROLE_KADER);

        $ditolak = [
            'teks'          => UploadedFile::fake()->createWithContent('catatan.txt', 'bukan gambar'),
            'pdf'           => UploadedFile::fake()->create('dokumen.pdf', 50, 'application/pdf'),
            'svg'           => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'terlalu_besar' => UploadedFile::fake()->create('besar.png', 3000, 'image/png'),
        ];

        foreach ($ditolak as $nama => $file) {
            $this->actingAs($kader)
                ->post('/kader/balita', $this->dataBalita(['photo' => $file]))
                ->assertSessionHasErrors('photo');
        }

        $this->assertSame(0, Toddler::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_bidan_dan_orang_tua_tidak_bisa_mengubah_foto(): void
    {
        $balita = $this->balitaBerfoto();
        $data   = [
            'name'          => $balita->name,
            'birth_date'    => $balita->birth_date->toDateString(),
            'gender'        => $balita->gender,
            'guardian_name' => $balita->user->name,
            'email'         => $balita->user->email,
        ];
        $fotoAsli = $balita->photo;

        foreach ([User::ROLE_BIDAN, User::ROLE_ORANG_TUA] as $role) {
            $u = $this->akun($role);

            $this->actingAs($u)->put("/kader/balita/{$balita->id}", $data + ['photo' => $this->png()])->assertForbidden();
            $this->actingAs($u)->put("/kader/balita/{$balita->id}", $data + ['remove_photo' => 1])->assertForbidden();
            $this->actingAs($u)->delete("/kader/balita/{$balita->id}")->assertForbidden();
        }

        $this->assertSame($fotoAsli, $balita->fresh()->photo);
        Storage::disk('local')->assertExists($fotoAsli);
    }

    // ---------- Mengganti, menghapus, dan membersihkan file ----------

    public function test_mengganti_foto_menghapus_file_lama(): void
    {
        $balita = $this->balitaBerfoto();
        $lama   = $balita->photo;
        $data   = [
            'name'          => $balita->name,
            'birth_date'    => $balita->birth_date->toDateString(),
            'gender'        => $balita->gender,
            'guardian_name' => $balita->user->name,
            'email'         => $balita->user->email,
        ];

        $this->actingAs($this->akun(User::ROLE_KADER))
            ->put("/kader/balita/{$balita->id}", $data + ['photo' => $this->png('baru.png')])
            ->assertRedirect('/kader/balita');

        $baru = $balita->fresh()->photo;
        $this->assertNotSame($lama, $baru);
        Storage::disk('local')->assertExists($baru);
        Storage::disk('local')->assertMissing($lama);
    }

    public function test_ubah_data_tanpa_memilih_foto_mempertahankan_foto_lama(): void
    {
        $balita = $this->balitaBerfoto();
        $lama   = $balita->photo;

        $this->actingAs($this->akun(User::ROLE_KADER))
            ->put("/kader/balita/{$balita->id}", [
                'name'          => 'Nama Diubah',
                'birth_date'    => $balita->birth_date->toDateString(),
                'gender'        => $balita->gender,
                'guardian_name' => $balita->user->name,
                'email'         => $balita->user->email,
            ])
            ->assertRedirect('/kader/balita');

        $this->assertSame($lama, $balita->fresh()->photo);
        Storage::disk('local')->assertExists($lama);
    }

    public function test_foto_bisa_dihapus_dan_ikut_terhapus_saat_balita_dihapus(): void
    {
        $kader  = $this->akun(User::ROLE_KADER);
        $balita = $this->balitaBerfoto();
        $lama   = $balita->photo;

        $this->actingAs($kader)
            ->put("/kader/balita/{$balita->id}", [
                'name'          => $balita->name,
                'birth_date'    => $balita->birth_date->toDateString(),
                'gender'        => $balita->gender,
                'guardian_name' => $balita->user->name,
                'email'         => $balita->user->email,
                'remove_photo'  => 1,
            ])
            ->assertRedirect('/kader/balita');

        $this->assertNull($balita->fresh()->photo);
        Storage::disk('local')->assertMissing($lama);

        // Balita lain: foto ikut terhapus saat balitanya dihapus
        $lain = $this->balitaBerfoto();
        $file = $lain->photo;
        $this->actingAs($kader)->delete("/kader/balita/{$lain->id}")->assertRedirect('/kader/balita');
        Storage::disk('local')->assertMissing($file);
    }

    // ---------- Melihat foto: dicek per role ----------

    public function test_tamu_diarahkan_ke_login_saat_membuka_foto(): void
    {
        $balita = $this->balitaBerfoto();
        auth()->logout();

        $this->get("/foto-balita/{$balita->id}")->assertRedirect('/login');
    }

    public function test_kader_dan_bidan_bisa_melihat_foto_semua_balita(): void
    {
        $balita = $this->balitaBerfoto();

        foreach ([User::ROLE_KADER, User::ROLE_BIDAN] as $role) {
            $this->actingAs($this->akun($role))
                ->get("/foto-balita/{$balita->id}")
                ->assertOk()
                ->assertHeader('Content-Type', 'image/png');
        }
    }

    public function test_orang_tua_hanya_bisa_melihat_foto_anaknya_sendiri(): void
    {
        $milikSendiri = $this->balitaBerfoto();
        $milikLain    = $this->balitaBerfoto();

        // Akun buatan kader wajib ganti sandi dulu; di tes dianggap sudah diganti
        $ortu = $milikSendiri->user;
        $ortu->update(['must_change_password' => false]);

        $this->actingAs($ortu)->get("/foto-balita/{$milikSendiri->id}")->assertOk();
        $this->actingAs($ortu)->get("/foto-balita/{$milikLain->id}")->assertForbidden();
    }

    public function test_balita_tanpa_foto_mengembalikan_404(): void
    {
        $this->actingAs($this->akun(User::ROLE_KADER))->post('/kader/balita', $this->dataBalita());
        $balita = Toddler::firstOrFail();

        $this->actingAs($this->akun(User::ROLE_BIDAN))
            ->get("/foto-balita/{$balita->id}")
            ->assertNotFound();
    }

    // ---------- Tampilan ----------

    public function test_foto_tampil_di_daftar_balita_dan_dashboard_orang_tua(): void
    {
        $balita = $this->balitaBerfoto();
        $balita->user->update(['must_change_password' => false]);

        foreach (['/kader/balita' => User::ROLE_KADER, '/bidan/balita' => User::ROLE_BIDAN] as $url => $role) {
            $this->actingAs($this->akun($role))
                ->get($url)
                ->assertOk()
                ->assertSee("/foto-balita/{$balita->id}", false);
        }

        $this->actingAs($balita->user)
            ->get('/orang-tua/dashboard')
            ->assertOk()
            ->assertSee("/foto-balita/{$balita->id}", false);
    }

    public function test_form_balita_memakai_enctype_dan_menampilkan_kolom_foto(): void
    {
        $this->actingAs($this->akun(User::ROLE_KADER))
            ->get('/kader/balita/tambah')
            ->assertOk()
            ->assertSee('multipart/form-data', false)
            ->assertSee('name="photo"', false);
    }
}