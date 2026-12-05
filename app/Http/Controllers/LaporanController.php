<?php

namespace App\Http\Controllers;

use App\Models\Examination;
use App\Models\Immunization;
use App\Models\Schedule;
use App\Models\Toddler;
use App\Support\XlsxSederhana;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LaporanController extends Controller
{
    // Tampilan laporan di layar (juga dasar untuk Cetak PDF)
    public function index(Request $request)
    {
        $user = $request->user();

        return view('kader.laporan.index', $this->kumpulkan($request) + [
            // Halaman ini dipakai Bidan dan Kader (hanya baca): rute mengikuti area role
            'ruteLaporan' => $user->areaPrefix() . '.laporan.index',
            'ruteExcel'   => $user->areaPrefix() . '.laporan.excel',
        ]);
    }

    // Unduh laporan sebagai file Excel (.xlsx). Filter dan datanya sama persis dengan tampilan layar.
    public function excel(Request $request)
    {
        $d = $this->kumpulkan($request);

        // Kop laporan
        $lembar = new XlsxSederhana(
            match ($d['tab']) {
                'pemeriksaan' => 'Pemeriksaan',
                'imunisasi'   => 'Imunisasi',
                default       => 'Kegiatan Posyandu',
            },
            match ($d['tab']) {
                'pemeriksaan' => [6, 28, 14, 10, 10, 15, 15, 14, 40],
                'imunisasi'   => [6, 28, 26, 14, 22],
                default       => [6, 14, 18, 60],
            }
        );

        $lembar->baris(['SIM Posyandu Balita'], 'judul')
            ->baris([$d['judulCetak']], 'tebal')
            ->baris(['Periode: ' . $d['periode']]);

        if ($d['tab'] !== 'kegiatan') {
            $lembar->baris(['Balita: ' . $d['namaBalitaDipilih']]);
        }

        $lembar->baris(['Dicetak pada: ' . now()->format('d-m-Y H:i')])
            ->baris(['Dicetak oleh: ' . $request->user()->name])
            ->baris([]); // baris kosong pemisah

        // Tabel data (foto tidak disertakan, sama seperti saat dicetak)
        if ($d['tab'] === 'pemeriksaan') {
            $lembar->baris(['No', 'Nama Balita', 'Tanggal', 'BB (kg)', 'TB (cm)', 'L. Kepala (cm)', 'L. Lengan (cm)', 'Status Gizi', 'Catatan'], 'header');

            foreach ($d['pemeriksaan'] as $i => $p) {
                $lembar->baris([
                    $i + 1,
                    $p->toddler->name,
                    $p->examination_date,
                    (float) $p->weight,
                    (float) $p->height,
                    (float) $p->head_circumference,
                    (float) $p->arm_circumference,
                    $p->nutrition_status,
                    $p->notes ?: '-',
                ], 'isi');
            }
        } elseif ($d['tab'] === 'imunisasi') {
            $lembar->baris(['No', 'Nama Balita', 'Jenis', 'Tanggal', 'Imunisasi Berikutnya'], 'header');

            foreach ($d['imunisasi'] as $i => $m) {
                $lembar->baris([
                    $i + 1,
                    $m->toddler->name,
                    $m->vaccine_type,
                    $m->immunization_date,
                    $m->next_date ?? '-',
                ], 'isi');
            }
        } else {
            $lembar->baris(['No', 'Tanggal', 'Waktu', 'Keterangan'], 'header');

            foreach ($d['kegiatan'] as $i => $k) {
                $lembar->baris([$i + 1, $k->activity_date, $k->time_range, $k->description], 'isi');
            }
        }

        if ($d['jumlah'][$d['tab']] === 0) {
            $lembar->baris(['', 'Tidak ada data pada periode ini.'], 'isi');
        }

        // File dibuat sementara, dikirim, lalu dihapus
        $sementara = tempnam(sys_get_temp_dir(), 'laporan');
        $lembar->simpan($sementara);

        $nama = Str::slug($d['judulCetak'] . ' ' . $d['periode']) . '.xlsx';

        return response()->download($sementara, $nama, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Menyiapkan filter dan data laporan. Dipakai bersama oleh tampilan layar dan unduhan Excel,
     * sehingga keduanya selalu menampilkan data yang sama.
     */
    private function kumpulkan(Request $request): array
    {
        $daftarBulan = [
            'semua' => 'Semua bulan',
            '01' => 'Januari', '02' => 'Februari', '03' => 'Maret',
            '04' => 'April',   '05' => 'Mei',      '06' => 'Juni',
            '07' => 'Juli',    '08' => 'Agustus',  '09' => 'September',
            '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
        ];

        // Tab aktif: pemeriksaan | imunisasi | kegiatan
        $judulTab = [
            'pemeriksaan' => 'Laporan Pemeriksaan Balita',
            'imunisasi'   => 'Laporan Imunisasi Balita',
            'kegiatan'    => 'Laporan Kegiatan Posyandu',
        ];
        $tab = $request->query('tab', 'pemeriksaan');
        if (! array_key_exists($tab, $judulTab)) {
            $tab = 'pemeriksaan';
        }

        $daftarBalita = Toddler::orderBy('name')->get();

        // Daftar tahun diambil dari data yang ada, ditambah tahun berjalan (terbaru di atas)
        $daftarTahun = collect()
            ->merge(Examination::pluck('examination_date')->map(fn ($d) => $d->year))
            ->merge(Immunization::pluck('immunization_date')->map(fn ($d) => $d->year))
            ->merge(Schedule::pluck('activity_date')->map(fn ($d) => $d->year))
            ->push(now()->year)
            ->map(fn ($y) => (string) $y)
            ->unique()
            ->sortDesc()
            ->values();

        // Validasi pilihan filter, kalau tidak valid pakai bawaan
        $bulan = (string) $request->query('bulan', now()->format('m'));
        if (! array_key_exists($bulan, $daftarBulan)) {
            $bulan = now()->format('m');
        }

        $tahun = (string) $request->query('tahun', (string) now()->year);
        if (! $daftarTahun->contains($tahun)) {
            $tahun = (string) now()->year;
        }

        $balitaDipilih = (string) $request->query('balita', 'semua');
        if ($balitaDipilih !== 'semua' && ! $daftarBalita->contains('id', (int) $balitaDipilih)) {
            $balitaDipilih = 'semua';
        }

        $periode = ($bulan === 'semua' ? 'Semua bulan' : $daftarBulan[$bulan]) . ' ' . $tahun;
        $namaBalitaDipilih = $balitaDipilih === 'semua'
            ? 'Semua balita'
            : $daftarBalita->firstWhere('id', (int) $balitaDipilih)->name;

        // Pemeriksaan: semua data pada periode terpilih (beserta fotonya untuk tampilan layar)
        $pemeriksaan = Examination::with(['toddler', 'photos'])
            ->whereYear('examination_date', $tahun)
            ->when($bulan !== 'semua', fn ($q) => $q->whereMonth('examination_date', (int) $bulan))
            ->when($balitaDipilih !== 'semua', fn ($q) => $q->where('toddler_id', (int) $balitaDipilih))
            ->orderBy('examination_date')
            ->orderBy('id')
            ->get();

        // Imunisasi: hanya yang sudah Selesai
        $imunisasi = Immunization::with('toddler')
            ->where('status', 'Selesai')
            ->whereYear('immunization_date', $tahun)
            ->when($bulan !== 'semua', fn ($q) => $q->whereMonth('immunization_date', (int) $bulan))
            ->when($balitaDipilih !== 'semua', fn ($q) => $q->where('toddler_id', (int) $balitaDipilih))
            ->orderBy('immunization_date')
            ->orderBy('id')
            ->get();

        // Kegiatan posyandu: hanya yang sudah Selesai
        $kegiatan = Schedule::where('status', 'Selesai')
            ->whereYear('activity_date', $tahun)
            ->when($bulan !== 'semua', fn ($q) => $q->whereMonth('activity_date', (int) $bulan))
            ->orderBy('activity_date')
            ->orderBy('id')
            ->get();

        return [
            'tab'               => $tab,
            'judulCetak'        => $judulTab[$tab],
            'periode'           => $periode,
            'daftarBulan'       => $daftarBulan,
            'daftarTahun'       => $daftarTahun,
            'daftarBalita'      => $daftarBalita,
            'bulan'             => $bulan,
            'tahun'             => $tahun,
            'balitaDipilih'     => $balitaDipilih,
            'namaBalitaDipilih' => $namaBalitaDipilih,
            'pemeriksaan'       => $pemeriksaan,
            'imunisasi'         => $imunisasi,
            'kegiatan'          => $kegiatan,
            'jumlah'            => [
                'pemeriksaan' => $pemeriksaan->count(),
                'imunisasi'   => $imunisasi->count(),
                'kegiatan'    => $kegiatan->count(),
            ],
        ];
    }
}