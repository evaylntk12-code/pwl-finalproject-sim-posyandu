<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\Immunization;
use App\Models\Schedule;
use App\Models\Toddler;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/**
 * Menguji unduhan laporan Excel: hanya kader dan bidan, mengikuti filter, dan isinya benar.
 */
class LaporanExcelTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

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

    private function balita(string $nama): Toddler
    {
        return Toddler::create([
            'user_id'    => $this->akun(User::ROLE_ORANG_TUA)->id,
            'name'       => $nama,
            'birth_date' => now()->subMonths(10)->toDateString(),
            'gender'     => 'P',
        ]);
    }

    private function periksa(Toddler $balita, array $ubah = []): Examination
    {
        return Examination::create($ubah + [
            'toddler_id'         => $balita->id,
            'examination_date'   => now()->toDateString(),
            'weight'             => 9.5,
            'height'             => 74,
            'head_circumference' => 45,
            'arm_circumference'  => 14,
            'nutrition_status'   => 'Gizi Baik',
        ]);
    }

    /** Buka respons unduhan sebagai file .xlsx dan kembalikan isi sheet-nya (XML). */
    private function isiSheet($respons): string
    {
        $respons->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml.sheet',
            (string) $respons->headers->get('Content-Type')
        );
        $this->assertStringContainsString('.xlsx', (string) $respons->headers->get('Content-Disposition'));

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($respons->baseResponse->getFile()->getPathname()) === true, 'Bukan file zip/xlsx yang sah.');

        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertNotFalse($xml);
        $this->assertNotFalse(simplexml_load_string($xml), 'XML sheet tidak sah.');

        return $xml;
    }

    public function test_kader_dan_bidan_bisa_mengunduh_excel_pemeriksaan(): void
    {
        $this->periksa($this->balita('Aisyah Uji'), ['notes' => 'Perlu <dipantau> & dicek']);

        foreach (['/kader/laporan/excel' => User::ROLE_KADER, '/bidan/laporan/excel' => User::ROLE_BIDAN] as $url => $role) {
            $xml = $this->isiSheet($this->actingAs($this->akun($role))->get($url . '?tab=pemeriksaan'));

            $this->assertStringContainsString('Laporan Pemeriksaan Balita', $xml);
            $this->assertStringContainsString('Aisyah Uji', $xml);
            $this->assertStringContainsString('Gizi Baik', $xml);
            $this->assertStringContainsString('Perlu &lt;dipantau&gt; &amp; dicek', $xml); // karakter khusus aman
        }
    }

    public function test_excel_mengikuti_filter_balita_dan_periode(): void
    {
        $this->periksa($this->balita('Balita Dipilih'));
        $this->periksa($this->balita('Balita Lain'));
        $lama = $this->periksa($this->balita('Balita Bulan Lalu'), ['examination_date' => now()->subMonths(2)->toDateString()]);

        $kader = $this->akun(User::ROLE_KADER);

        // Semua balita, bulan ini: yang dua bulan lalu tidak ikut
        $xml = $this->isiSheet($this->actingAs($kader)->get('/kader/laporan/excel?tab=pemeriksaan'));
        $this->assertStringContainsString('Balita Dipilih', $xml);
        $this->assertStringContainsString('Balita Lain', $xml);
        $this->assertStringNotContainsString('Balita Bulan Lalu', $xml);

        // Satu balita saja
        $id  = Toddler::where('name', 'Balita Dipilih')->value('id');
        $xml = $this->isiSheet($this->actingAs($kader)->get("/kader/laporan/excel?tab=pemeriksaan&balita={$id}"));
        $this->assertStringContainsString('Balita Dipilih', $xml);
        $this->assertStringNotContainsString('Balita Lain', $xml);

        // Periode lain
        $bulan = $lama->examination_date->format('m');
        $tahun = $lama->examination_date->format('Y');
        $xml   = $this->isiSheet($this->actingAs($kader)->get("/kader/laporan/excel?tab=pemeriksaan&bulan={$bulan}&tahun={$tahun}"));
        $this->assertStringContainsString('Balita Bulan Lalu', $xml);
        $this->assertStringNotContainsString('Balita Dipilih', $xml);
    }

    public function test_excel_imunisasi_dan_kegiatan_hanya_memuat_yang_selesai(): void
    {
        $bidan  = $this->akun(User::ROLE_BIDAN);
        $balita = $this->balita('Penerima Vaksin');

        Immunization::create([
            'toddler_id' => $balita->id, 'user_id' => $bidan->id, 'vaccine_type' => 'BCG',
            'immunization_date' => now()->toDateString(), 'status' => 'Selesai',
        ]);
        Immunization::create([
            'toddler_id' => $balita->id, 'user_id' => $bidan->id, 'vaccine_type' => 'Rotavirus',
            'immunization_date' => now()->toDateString(), 'status' => 'Terjadwal',
        ]);
        Schedule::create(['activity_date' => now()->toDateString(), 'start_time' => '08:00', 'end_time' => '10:00', 'description' => 'Penimbangan rutin', 'status' => 'Selesai']);
        Schedule::create(['activity_date' => now()->toDateString(), 'start_time' => '08:00', 'end_time' => '10:00', 'description' => 'Belum terlaksana', 'status' => 'Terjadwal']);

        $kader = $this->akun(User::ROLE_KADER);

        $xml = $this->isiSheet($this->actingAs($kader)->get('/kader/laporan/excel?tab=imunisasi'));
        $this->assertStringContainsString('BCG', $xml);
        $this->assertStringNotContainsString('Rotavirus', $xml);

        $xml = $this->isiSheet($this->actingAs($kader)->get('/kader/laporan/excel?tab=kegiatan'));
        $this->assertStringContainsString('Penimbangan rutin', $xml);
        $this->assertStringNotContainsString('Belum terlaksana', $xml);
    }

    public function test_teks_berawalan_rumus_ditulis_sebagai_teks_bukan_rumus(): void
    {
        $this->periksa($this->balita('Balita Rumus'), ['notes' => '=HYPERLINK("http://contoh.test","klik")']);

        $xml = $this->isiSheet($this->actingAs($this->akun(User::ROLE_KADER))->get('/kader/laporan/excel?tab=pemeriksaan'));

        $this->assertStringNotContainsString('<f>', $xml);            // tidak ada rumus
        $this->assertStringContainsString('t="inlineStr"', $xml);     // tersimpan sebagai teks
    }

    public function test_excel_kosong_tetap_valid(): void
    {
        $xml = $this->isiSheet($this->actingAs($this->akun(User::ROLE_KADER))->get('/kader/laporan/excel?tab=pemeriksaan'));

        $this->assertStringContainsString('Tidak ada data pada periode ini.', $xml);
    }

    public function test_orang_tua_dan_tamu_tidak_bisa_mengunduh(): void
    {
        $this->actingAs($this->akun(User::ROLE_ORANG_TUA))->get('/kader/laporan/excel')->assertForbidden();
        $this->actingAs($this->akun(User::ROLE_ORANG_TUA))->get('/bidan/laporan/excel')->assertForbidden();
        $this->actingAs($this->akun(User::ROLE_KADER))->get('/bidan/laporan/excel')->assertForbidden();

        auth()->logout();
        $this->get('/kader/laporan/excel')->assertRedirect('/login');
    }

    public function test_tombol_cetak_excel_tampil_di_halaman_laporan(): void
    {
        $this->actingAs($this->akun(User::ROLE_KADER))
            ->get('/kader/laporan')
            ->assertOk()
            ->assertSee('Cetak Excel')
            ->assertSee('/kader/laporan/excel', false);

        $this->actingAs($this->akun(User::ROLE_BIDAN))
            ->get('/bidan/laporan')
            ->assertOk()
            ->assertSee('/bidan/laporan/excel', false);
    }
}