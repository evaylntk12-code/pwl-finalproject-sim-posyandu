<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\ExaminationPhoto;
use App\Models\Immunization;
use App\Models\Schedule;
use App\Models\Toddler;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Menguji business workflow: status dan transisi yang valid, aturan bisnis,
 * dan transaction (semua perubahan berhasil bersama atau dibatalkan bersama).
 *
 * Skenario dan penjelasannya ada di docs/business-workflow.md.
 */
class WorkflowTest extends TestCase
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

    private function imunisasi(Toddler $balita, array $ubah = []): Immunization
    {
        return Immunization::create($ubah + [
            'toddler_id'        => $balita->id,
            'vaccine_type'      => 'DPT-HB-Hib',
            'immunization_date' => now()->subDay()->toDateString(),
            'status'            => 'Terjadwal',
        ]);
    }

    private function png(string $nama = 'foto.png'): UploadedFile
    {
        $isi = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($nama, $isi);
    }

    // =====================================================================
    // Workflow 1: siklus imunisasi (Terjadwal -> Selesai + jadwal berikutnya)
    // =====================================================================

    public function test_selesai_mengubah_status_dan_membuat_jadwal_berikutnya_sekaligus(): void
    {
        $bidan = $this->akun(User::ROLE_BIDAN);
        $imun  = $this->imunisasi($this->balita(), ['next_date' => now()->addDays(30)->toDateString()]);

        $this->actingAs($bidan)
            ->patch("/bidan/imunisasi/{$imun->id}/selesai")
            ->assertRedirect('/bidan/jadwal')
            ->assertSessionHas('success');

        $this->assertSame('Selesai', $imun->fresh()->status);

        // Dua baris berubah dalam satu proses: yang lama Selesai, yang baru Terjadwal
        $this->assertSame(2, Immunization::count());
        $baru = Immunization::where('id', '!=', $imun->id)->firstOrFail();
        $this->assertSame('Terjadwal', $baru->status);
        $this->assertSame($imun->toddler_id, $baru->toddler_id);
        $this->assertSame($imun->vaccine_type, $baru->vaccine_type);
        $this->assertSame(now()->addDays(30)->toDateString(), $baru->immunization_date->toDateString());
        $this->assertSame($bidan->id, $baru->user_id);
    }

    public function test_selesai_tanpa_tanggal_berikutnya_tidak_membuat_data_baru(): void
    {
        $imun = $this->imunisasi($this->balita());

        $this->actingAs($this->akun(User::ROLE_BIDAN))
            ->patch("/bidan/imunisasi/{$imun->id}/selesai")
            ->assertRedirect('/bidan/jadwal');

        $this->assertSame('Selesai', $imun->fresh()->status);
        $this->assertSame(1, Immunization::count());
    }

    public function test_jadwal_berikutnya_yang_sudah_ada_tidak_digandakan(): void
    {
        $balita = $this->balita();
        $depan  = now()->addDays(30)->toDateString();

        $imun = $this->imunisasi($balita, ['next_date' => $depan]);
        $this->imunisasi($balita, ['immunization_date' => $depan]); // sudah dijadwalkan lebih dulu

        $this->actingAs($this->akun(User::ROLE_BIDAN))
            ->patch("/bidan/imunisasi/{$imun->id}/selesai")
            ->assertRedirect('/bidan/jadwal');

        $this->assertSame('Selesai', $imun->fresh()->status);
        $this->assertSame(2, Immunization::count());
    }

    public function test_transisi_selesai_dua_kali_ditolak(): void
    {
        $bidan = $this->akun(User::ROLE_BIDAN);
        $imun  = $this->imunisasi($this->balita(), ['next_date' => now()->addDays(30)->toDateString()]);

        $this->actingAs($bidan)->patch("/bidan/imunisasi/{$imun->id}/selesai")->assertSessionHas('success');
        $this->assertSame(2, Immunization::count());

        // Permintaan kedua (misalnya klik ganda): ditolak dan tidak membuat jadwal berikutnya lagi
        $this->actingAs($bidan)
            ->patch("/bidan/imunisasi/{$imun->id}/selesai")
            ->assertRedirect('/bidan/jadwal')
            ->assertSessionHas('error', 'Imunisasi ini sudah selesai.');

        $this->assertSame(2, Immunization::count());
    }

    public function test_status_selesai_tidak_bisa_dikembalikan_ke_terjadwal(): void
    {
        $bidan  = $this->akun(User::ROLE_BIDAN);
        $balita = $this->balita();
        $imun   = $this->imunisasi($balita, ['status' => 'Selesai']);

        // Status tidak ada di form, jadi tidak bisa dikirim lewat update. Ubah dan hapus juga terkunci.
        $this->actingAs($bidan)
            ->put("/bidan/imunisasi/{$imun->id}", [
                'toddler_id' => $balita->id, 'vaccine_type' => 'PCV',
                'immunization_date' => now()->toDateString(), 'status' => 'Terjadwal',
            ])
            ->assertForbidden();

        $this->actingAs($bidan)->delete("/bidan/imunisasi/{$imun->id}")->assertForbidden();

        $this->assertSame('Selesai', $imun->fresh()->status);
        $this->assertSame('DPT-HB-Hib', $imun->fresh()->vaccine_type);
    }

    public function test_belum_bisa_selesai_sebelum_tanggalnya_dan_tombol_dinonaktifkan(): void
    {
        $bidan  = $this->akun(User::ROLE_BIDAN);
        $balita = $this->balita();
        $besok  = $this->imunisasi($balita, ['immunization_date' => now()->addDay()->toDateString()]);
        $lalu   = $this->imunisasi($balita, ['vaccine_type' => 'BCG']);

        // Ditolak di server
        $this->actingAs($bidan)
            ->patch("/bidan/imunisasi/{$besok->id}/selesai")
            ->assertRedirect('/bidan/jadwal')
            ->assertSessionHas('error');
        $this->assertSame('Terjadwal', $besok->fresh()->status);

        // Tampilan: tombol aktif hanya untuk yang tanggalnya sudah tiba
        $this->actingAs($bidan)->get('/bidan/jadwal')
            ->assertOk()
            ->assertSee("getElementById('selesai-imunisasi-{$lalu->id}')", false)
            ->assertDontSee("getElementById('selesai-imunisasi-{$besok->id}')", false);
    }

    public function test_transaction_rollback_jika_pembuatan_jadwal_berikutnya_gagal(): void
    {
        $imun = $this->imunisasi($this->balita(), ['next_date' => now()->addDays(30)->toDateString()]);

        // Simulasi kegagalan operasi KEDUA (membuat jadwal berikutnya), setelah operasi pertama (ubah status) berjalan
        Immunization::creating(fn () => throw new RuntimeException('Kegagalan simulasi'));

        $this->actingAs($this->akun(User::ROLE_BIDAN))
            ->patch("/bidan/imunisasi/{$imun->id}/selesai")
            ->assertRedirect('/bidan/jadwal')
            ->assertSessionHas('error'); // pengguna hanya melihat pesan umum, bukan detail teknis

        // Rollback: status kembali Terjadwal dan tidak ada jadwal berikutnya yang tertinggal
        $this->assertSame('Terjadwal', $imun->fresh()->status);
        $this->assertSame(1, Immunization::count());
    }

    public function test_hanya_bidan_yang_bisa_menandai_imunisasi_selesai(): void
    {
        $imun = $this->imunisasi($this->balita());

        foreach ([User::ROLE_ADMIN, User::ROLE_KADER, User::ROLE_ORANG_TUA] as $role) {
            $this->actingAs($this->akun($role))->patch("/bidan/imunisasi/{$imun->id}/selesai")->assertForbidden();
        }

        $this->assertSame('Terjadwal', $imun->fresh()->status);
    }

    // =====================================================================
    // Jadwal kegiatan posyandu (Terjadwal -> Selesai)
    // =====================================================================

    private function jadwal(array $ubah = []): Schedule
    {
        return Schedule::create($ubah + [
            'activity_date' => now()->subDay()->toDateString(),
            'start_time'    => '08:00',
            'end_time'      => '10:00',
            'description'   => 'Penimbangan rutin',
        ]);
    }

    public function test_jadwal_kegiatan_selesai_hanya_dari_terjadwal_dan_setelah_tanggalnya(): void
    {
        $kader = $this->akun(User::ROLE_KADER);
        $lalu  = $this->jadwal();
        $besok = $this->jadwal(['activity_date' => now()->addDay()->toDateString(), 'description' => 'Besok']);

        // Valid: Terjadwal -> Selesai
        $this->actingAs($kader)->patch("/kader/jadwal/{$lalu->id}/selesai")->assertSessionHas('success');
        $this->assertSame('Selesai', $lalu->fresh()->status);

        // Tidak valid: sudah Selesai
        $this->actingAs($kader)->patch("/kader/jadwal/{$lalu->id}/selesai")->assertSessionHas('error', 'Jadwal ini sudah selesai.');

        // Tidak valid: tanggalnya belum tiba
        $this->actingAs($kader)->patch("/kader/jadwal/{$besok->id}/selesai")->assertSessionHas('error');
        $this->assertSame('Terjadwal', $besok->fresh()->status);

        // Yang sudah Selesai terkunci
        $this->actingAs($kader)->delete("/kader/jadwal/{$lalu->id}")->assertForbidden();
    }

    public function test_hanya_kader_yang_bisa_menandai_jadwal_selesai(): void
    {
        $jadwal = $this->jadwal();

        foreach ([User::ROLE_ADMIN, User::ROLE_BIDAN, User::ROLE_ORANG_TUA] as $role) {
            $this->actingAs($this->akun($role))->patch("/kader/jadwal/{$jadwal->id}/selesai")->assertForbidden();
        }

        $this->assertSame('Terjadwal', $jadwal->fresh()->status);
    }

    // =====================================================================
    // Workflow 2: pendaftaran balita + akun orang tua (satu transaction)
    // =====================================================================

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

    public function test_pendaftaran_balita_membuat_akun_orang_tua_dan_balita_bersama(): void
    {
        $data = $this->dataBalita();

        $this->actingAs($this->akun(User::ROLE_KADER))
            ->post('/kader/balita', $data)
            ->assertRedirect('/kader/balita');

        $akun = User::where('email', $data['email'])->firstOrFail();
        $this->assertSame(User::ROLE_ORANG_TUA, $akun->role);
        $this->assertTrue($akun->must_change_password);
        $this->assertSame($data['name'], $akun->toddler->name);
    }

    public function test_pendaftaran_ditolak_validasi_tidak_meninggalkan_data_setengah_jadi(): void
    {
        $kader = $this->akun(User::ROLE_KADER);
        $ada   = $this->akun(User::ROLE_ORANG_TUA);

        // Email sudah dipakai akun lain
        $this->actingAs($kader)
            ->post('/kader/balita', $this->dataBalita(['email' => $ada->email]))
            ->assertSessionHasErrors('email');

        $this->assertSame(0, Toddler::count());
        $this->assertSame(2, User::count()); // hanya kader dan akun yang sudah ada
    }

    public function test_transaction_rollback_jika_pembuatan_balita_gagal_akun_tidak_tertinggal(): void
    {
        $kader = $this->akun(User::ROLE_KADER);
        $data  = $this->dataBalita(['photo' => $this->png()]);

        // Simulasi kegagalan operasi KEDUA (membuat balita), setelah akun orang tua sempat dibuat
        Toddler::creating(fn () => throw new RuntimeException('Kegagalan simulasi'));

        $this->actingAs($kader)->post('/kader/balita', $data)->assertStatus(500);

        // Rollback: akun orang tua tidak tertinggal, dan file foto yang terunggah dibersihkan
        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        $this->assertSame(0, Toddler::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // =====================================================================
    // Workflow 3: pemeriksaan + foto bukti (satu transaction)
    // =====================================================================

    public function test_transaction_rollback_jika_penyimpanan_foto_pemeriksaan_gagal(): void
    {
        $balita = $this->balita();

        // Simulasi kegagalan operasi KEDUA (menyimpan foto), setelah baris pemeriksaan dibuat
        ExaminationPhoto::creating(fn () => throw new RuntimeException('Kegagalan simulasi'));

        $this->actingAs($this->akun(User::ROLE_KADER))
            ->post('/kader/pemeriksaan', [
                'toddler_id'         => $balita->id,
                'examination_date'   => now()->toDateString(),
                'weight'             => 9.5,
                'height'             => 74,
                'head_circumference' => 45,
                'arm_circumference'  => 14,
                'nutrition_status'   => 'Gizi Baik',
                'photos'             => [$this->png('a.png'), $this->png('b.png')],
            ])
            ->assertStatus(500);

        // Rollback: pemeriksaan tidak tersimpan dan file foto tidak tertinggal
        $this->assertSame(0, Examination::count());
        $this->assertSame(0, ExaminationPhoto::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}