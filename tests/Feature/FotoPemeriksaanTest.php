<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\ExaminationPhoto;
use App\Models\Toddler;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Menguji foto pemeriksaan: maksimal 3 per pemeriksaan, hanya kader yang mengelola,
 * penyimpanan privat, dan hak melihat (kader dan bidan semua, orang tua hanya anaknya).
 */
class FotoPemeriksaanTest extends TestCase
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

    /** Gambar PNG 1x1 asli, supaya lolos validasi image tanpa butuh ekstensi GD. */
    private function png(string $nama = 'foto.png'): UploadedFile
    {
        $isi = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($nama, $isi);
    }

    private function pngs(int $jumlah): array
    {
        return array_map(fn ($i) => $this->png("foto{$i}.png"), range(1, $jumlah));
    }

    private function data(Toddler $balita, array $ubah = []): array
    {
        return $ubah + [
            'toddler_id'         => $balita->id,
            'examination_date'   => now()->toDateString(),
            'weight'             => 9.5,
            'height'             => 74,
            'head_circumference' => 45,
            'arm_circumference'  => 14,
            'nutrition_status'   => 'Gizi Baik',
        ];
    }

    /** Pemeriksaan yang sudah punya foto (dibuat lewat kader seperti pemakaian nyata). */
    private function pemeriksaanBerfoto(int $jumlah = 2, ?Toddler $balita = null): Examination
    {
        $balita ??= $this->balita();

        $this->actingAs($this->akun(User::ROLE_KADER))
            ->post('/kader/pemeriksaan', $this->data($balita, ['photos' => $this->pngs($jumlah)]))
            ->assertRedirect('/kader/pemeriksaan');

        return Examination::where('toddler_id', $balita->id)->latest('id')->firstOrFail();
    }

    // ---------- Unggah: hanya kader, maksimal 3, opsional ----------

    public function test_kader_menambah_pemeriksaan_dengan_tiga_foto_di_penyimpanan_privat(): void
    {
        $pemeriksaan = $this->pemeriksaanBerfoto(3);

        $this->assertCount(3, $pemeriksaan->photos);

        foreach ($pemeriksaan->photos as $foto) {
            $this->assertStringStartsWith('pemeriksaan/', $foto->path);
            Storage::disk('local')->assertExists($foto->path);
            Storage::disk('public')->assertMissing($foto->path); // tidak ada di penyimpanan publik
        }
    }

    public function test_foto_bersifat_opsional(): void
    {
        $this->actingAs($this->akun(User::ROLE_KADER))
            ->post('/kader/pemeriksaan', $this->data($this->balita()))
            ->assertRedirect('/kader/pemeriksaan');

        $this->assertSame(1, Examination::count());
        $this->assertSame(0, ExaminationPhoto::count());
    }

    public function test_empat_foto_ditolak(): void
    {
        $this->actingAs($this->akun(User::ROLE_KADER))
            ->post('/kader/pemeriksaan', $this->data($this->balita(), ['photos' => $this->pngs(4)]))
            ->assertSessionHasErrors('photos');

        $this->assertSame(0, Examination::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_file_yang_bukan_foto_jpg_png_ditolak(): void
    {
        $kader  = $this->akun(User::ROLE_KADER);
        $balita = $this->balita();

        $ditolak = [
            UploadedFile::fake()->createWithContent('catatan.txt', 'bukan gambar'),
            UploadedFile::fake()->create('dokumen.pdf', 50, 'application/pdf'),
            UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->create('besar.png', 3000, 'image/png'),
        ];

        foreach ($ditolak as $file) {
            $this->actingAs($kader)
                ->post('/kader/pemeriksaan', $this->data($balita, ['photos' => [$file]]))
                ->assertSessionHasErrors('photos.0');
        }

        $this->assertSame(0, Examination::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_bidan_dan_orang_tua_tidak_bisa_mengelola_foto(): void
    {
        $pemeriksaan = $this->pemeriksaanBerfoto(2);
        $foto        = $pemeriksaan->photos->pluck('path')->all();
        $data        = $this->data($pemeriksaan->toddler);

        foreach ([User::ROLE_BIDAN, User::ROLE_ORANG_TUA] as $role) {
            $u = $this->akun($role);

            $this->actingAs($u)->post('/kader/pemeriksaan', $data + ['photos' => $this->pngs(1)])->assertForbidden();
            $this->actingAs($u)->put("/kader/pemeriksaan/{$pemeriksaan->id}", $data + ['photos' => $this->pngs(1)])->assertForbidden();
            $this->actingAs($u)->put("/kader/pemeriksaan/{$pemeriksaan->id}", $data + ['remove_photos' => [$pemeriksaan->photos[0]->id]])->assertForbidden();
            $this->actingAs($u)->delete("/kader/pemeriksaan/{$pemeriksaan->id}")->assertForbidden();
        }

        $this->assertSame(1, Examination::count());
        $this->assertSame(2, ExaminationPhoto::count());

        foreach ($foto as $path) {
            Storage::disk('local')->assertExists($path);
        }
    }

    // ---------- Mengubah: batas 3 foto dihitung dengan foto yang sudah ada ----------

    public function test_total_foto_saat_ubah_tidak_boleh_lebih_dari_tiga(): void
    {
        $kader       = $this->akun(User::ROLE_KADER);
        $pemeriksaan = $this->pemeriksaanBerfoto(2);
        $url         = "/kader/pemeriksaan/{$pemeriksaan->id}";
        $data        = $this->data($pemeriksaan->toddler);

        // 2 foto lama + 2 baru = 4: ditolak
        $this->actingAs($kader)->put($url, $data + ['photos' => $this->pngs(2)])->assertSessionHasErrors('photos');
        $this->assertSame(2, $pemeriksaan->photos()->count());

        // 2 foto lama + 1 baru = 3: boleh
        $this->actingAs($kader)->put($url, $data + ['photos' => $this->pngs(1)])->assertRedirect('/kader/pemeriksaan');
        $this->assertSame(3, $pemeriksaan->photos()->count());

        // Sudah 3: menambah 1 lagi ditolak, tetapi menghapus 1 lalu menambah 1 boleh
        $this->actingAs($kader)->put($url, $data + ['photos' => $this->pngs(1)])->assertSessionHasErrors('photos');

        $idHapus = $pemeriksaan->photos()->first()->id;
        $this->actingAs($kader)
            ->put($url, $data + ['photos' => $this->pngs(1), 'remove_photos' => [$idHapus]])
            ->assertRedirect('/kader/pemeriksaan');
        $this->assertSame(3, $pemeriksaan->photos()->count());
        $this->assertNull(ExaminationPhoto::find($idHapus));
    }

    public function test_foto_yang_dicentang_hapus_terhapus_beserta_filenya(): void
    {
        $pemeriksaan = $this->pemeriksaanBerfoto(2);
        [$hapus, $tetap] = $pemeriksaan->photos->all();

        $this->actingAs($this->akun(User::ROLE_KADER))
            ->put("/kader/pemeriksaan/{$pemeriksaan->id}", $this->data($pemeriksaan->toddler, ['remove_photos' => [$hapus->id]]))
            ->assertRedirect('/kader/pemeriksaan');

        $this->assertNull(ExaminationPhoto::find($hapus->id));
        Storage::disk('local')->assertMissing($hapus->path);
        $this->assertNotNull(ExaminationPhoto::find($tetap->id));
        Storage::disk('local')->assertExists($tetap->path);
    }

    public function test_id_foto_milik_pemeriksaan_lain_tidak_ikut_terhapus(): void
    {
        $milikku   = $this->pemeriksaanBerfoto(1);
        $milikLain = $this->pemeriksaanBerfoto(1);
        $fotoLain  = $milikLain->photos->first();

        $this->actingAs($this->akun(User::ROLE_KADER))
            ->put("/kader/pemeriksaan/{$milikku->id}", $this->data($milikku->toddler, ['remove_photos' => [$fotoLain->id]]))
            ->assertRedirect('/kader/pemeriksaan');

        $this->assertNotNull(ExaminationPhoto::find($fotoLain->id));
        Storage::disk('local')->assertExists($fotoLain->path);
    }

    public function test_pemeriksaan_bulan_lalu_terkunci_termasuk_fotonya(): void
    {
        $balita      = $this->balita();
        $pemeriksaan = Examination::create($this->data($balita, ['examination_date' => now()->subMonth()->startOfMonth()->toDateString()]));

        Storage::disk('local')->put('pemeriksaan/lama.png', 'x');
        $foto = $pemeriksaan->photos()->create(['path' => 'pemeriksaan/lama.png']);

        $kader = $this->akun(User::ROLE_KADER);
        $this->actingAs($kader)->get("/kader/pemeriksaan/{$pemeriksaan->id}/ubah")->assertForbidden();
        $this->actingAs($kader)
            ->put("/kader/pemeriksaan/{$pemeriksaan->id}", $this->data($balita, ['photos' => $this->pngs(1), 'remove_photos' => [$foto->id]]))
            ->assertForbidden();
        $this->actingAs($kader)->delete("/kader/pemeriksaan/{$pemeriksaan->id}")->assertForbidden();

        $this->assertNotNull(ExaminationPhoto::find($foto->id));
        Storage::disk('local')->assertExists('pemeriksaan/lama.png');
    }

    // ---------- Membersihkan file ----------

    public function test_menghapus_pemeriksaan_menghapus_file_fotonya(): void
    {
        $pemeriksaan = $this->pemeriksaanBerfoto(3);
        $path        = $pemeriksaan->photos->pluck('path')->all();

        $this->actingAs($this->akun(User::ROLE_KADER))
            ->delete("/kader/pemeriksaan/{$pemeriksaan->id}")
            ->assertRedirect('/kader/pemeriksaan');

        $this->assertSame(0, ExaminationPhoto::count());

        foreach ($path as $p) {
            Storage::disk('local')->assertMissing($p);
        }
    }

    public function test_menghapus_balita_menghapus_file_foto_pemeriksaannya(): void
    {
        $balita      = $this->balita();
        $pemeriksaan = $this->pemeriksaanBerfoto(2, $balita);
        $path        = $pemeriksaan->photos->pluck('path')->all();

        $this->actingAs($this->akun(User::ROLE_KADER))
            ->delete("/kader/balita/{$balita->id}")
            ->assertRedirect('/kader/balita');

        $this->assertSame(0, Examination::count());
        $this->assertSame(0, ExaminationPhoto::count());

        foreach ($path as $p) {
            Storage::disk('local')->assertMissing($p);
        }
    }

    // ---------- Melihat foto: dicek per role ----------

    public function test_tamu_diarahkan_ke_login_saat_membuka_foto(): void
    {
        $foto = $this->pemeriksaanBerfoto(1)->photos->first();
        auth()->logout();

        $this->get("/foto-pemeriksaan/{$foto->id}")->assertRedirect('/login');
    }

    public function test_kader_dan_bidan_bisa_melihat_foto_semua_pemeriksaan(): void
    {
        $foto = $this->pemeriksaanBerfoto(1)->photos->first();

        foreach ([User::ROLE_KADER, User::ROLE_BIDAN] as $role) {
            $this->actingAs($this->akun($role))
                ->get("/foto-pemeriksaan/{$foto->id}")
                ->assertOk()
                ->assertHeader('Content-Type', 'image/png');
        }
    }

    public function test_orang_tua_hanya_bisa_melihat_foto_pemeriksaan_anaknya_sendiri(): void
    {
        $milikSendiri = $this->pemeriksaanBerfoto(1);
        $milikLain    = $this->pemeriksaanBerfoto(1);

        $ortu = $milikSendiri->toddler->user;

        $this->actingAs($ortu)->get("/foto-pemeriksaan/{$milikSendiri->photos->first()->id}")->assertOk();
        $this->actingAs($ortu)->get("/foto-pemeriksaan/{$milikLain->photos->first()->id}")->assertForbidden();
    }

    // ---------- Tampilan ----------

    public function test_foto_tampil_di_daftar_pemeriksaan_dan_riwayat_orang_tua(): void
    {
        $pemeriksaan = $this->pemeriksaanBerfoto(2);
        $fotoId      = $pemeriksaan->photos->first()->id;

        foreach (['/kader/pemeriksaan' => User::ROLE_KADER, '/bidan/pemeriksaan' => User::ROLE_BIDAN] as $url => $role) {
            $this->actingAs($this->akun($role))
                ->get($url)
                ->assertOk()
                ->assertSee("/foto-pemeriksaan/{$fotoId}", false);
        }

        $this->actingAs($pemeriksaan->toddler->user)
            ->get('/orang-tua/riwayat')
            ->assertOk()
            ->assertSee("/foto-pemeriksaan/{$fotoId}", false);
    }

    public function test_foto_tampil_di_laporan_bulanan_dan_tidak_ikut_tercetak(): void
    {
        $pemeriksaan = $this->pemeriksaanBerfoto(2);
        $fotoId      = $pemeriksaan->photos->first()->id;

        foreach (['/kader/laporan' => User::ROLE_KADER, '/bidan/laporan' => User::ROLE_BIDAN] as $url => $role) {
            $this->actingAs($this->akun($role))
                ->get($url . '?tab=pemeriksaan&balita=' . $pemeriksaan->toddler_id)
                ->assertOk()
                ->assertSee("/foto-pemeriksaan/{$fotoId}", false)
                ->assertSee('class="tdk-cetak"', false); // kolom foto disembunyikan saat dicetak
        }
    }

    public function test_form_pemeriksaan_memakai_enctype_dan_kolom_foto_banyak(): void
    {
        $this->actingAs($this->akun(User::ROLE_KADER))
            ->get('/kader/pemeriksaan/tambah')
            ->assertOk()
            ->assertSee('multipart/form-data', false)
            ->assertSee('name="photos[]"', false);
    }
}