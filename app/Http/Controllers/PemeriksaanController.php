<?php

namespace App\Http\Controllers;

use App\Models\Examination;
use App\Models\Toddler;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PemeriksaanController extends Controller
{
    // READ: hanya menampilkan pemeriksaan bulan berjalan
    public function index()
    {
        // with(...) mengambil data balita dan foto sekaligus (menghindari query berulang per baris)
        $pemeriksaan = Examination::with(['toddler', 'photos'])
            ->whereYear('examination_date', now()->year)
            ->whereMonth('examination_date', now()->month)
            ->orderByDesc('examination_date')
            ->orderBy('id')
            ->get();

        $bulanLabel = now()->locale('id')->translatedFormat('F Y'); // contoh: Oktober 2026

        return view('kader.pemeriksaan.index', compact('pemeriksaan', 'bulanLabel'));
    }

    // CREATE: hanya menampilkan form
    public function create()
    {
        return view('kader.pemeriksaan.form', [
            'pemeriksaan'  => null,
            'daftarBalita' => Toddler::orderBy('name')->get(),
        ]);
    }

    // STORE: validasi, lalu simpan
    public function store(Request $request)
    {
        $validated = $request->validate(
            $this->aturan($request),
            $this->pesan(),
            $this->atribut()
        );

        // Foto (opsional, maksimal 3) disimpan di penyimpanan privat dengan nama acak
        $fotoBaru = $this->simpanFoto($request);

        try {
            DB::transaction(function () use ($validated, $request, $fotoBaru) {
                // user_id = akun yang mencatat (jejak siapa yang menginput)
                $pemeriksaan = Examination::create(
                    Arr::except($validated, ['photos', 'remove_photos']) + ['user_id' => $request->user()->id]
                );

                foreach ($fotoBaru as $path) {
                    $pemeriksaan->photos()->create(['path' => $path]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Dua kader menyimpan data yang sama di detik yang sama: constraint database yang menahan
            $this->hapusFile($fotoBaru);

            return $this->tolakGanda();
        } catch (\Throwable $e) {
            $this->hapusFile($fotoBaru);
            throw $e;
        }

        return redirect()
            ->route('kader.pemeriksaan.index')
            ->with('success', 'Data pemeriksaan berhasil ditambahkan.');
    }

    // EDIT: menampilkan form berisi data lama (route model binding)
    public function edit(Examination $pemeriksaan)
    {
        $this->pastikanBelumTerkunci($pemeriksaan);

        return view('kader.pemeriksaan.form', [
            'pemeriksaan'  => $pemeriksaan,
            'daftarBalita' => Toddler::orderBy('name')->get(),
        ]);
    }

    // UPDATE: validasi, lalu simpan perubahan (termasuk menambah atau menghapus foto)
    public function update(Request $request, Examination $pemeriksaan)
    {
        $this->pastikanBelumTerkunci($pemeriksaan);

        $validated = $request->validate(
            $this->aturan($request, $pemeriksaan),
            $this->pesan(),
            $this->atribut()
        );

        // Foto yang dicentang "Hapus". Hanya foto milik pemeriksaan ini yang dihitung,
        // sehingga id foto pemeriksaan lain yang disisipkan lewat form diabaikan.
        $fotoDihapus = $pemeriksaan->photos()->whereIn('id', $this->idFotoDihapus($request))->get();
        $fotoBaru    = $this->simpanFoto($request);

        try {
            DB::transaction(function () use ($validated, $pemeriksaan, $fotoDihapus, $fotoBaru) {
                $pemeriksaan->update(Arr::except($validated, ['photos', 'remove_photos']));

                $pemeriksaan->photos()->whereIn('id', $fotoDihapus->modelKeys())->delete();

                foreach ($fotoBaru as $path) {
                    $pemeriksaan->photos()->create(['path' => $path]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            $this->hapusFile($fotoBaru);

            return $this->tolakGanda();
        } catch (\Throwable $e) {
            $this->hapusFile($fotoBaru);
            throw $e;
        }

        // Berhasil: file foto yang dihapus ikut dibersihkan dari penyimpanan
        $this->hapusFile($fotoDihapus->pluck('path')->all());

        return redirect()
            ->route('kader.pemeriksaan.index')
            ->with('success', 'Data pemeriksaan berhasil diperbarui.');
    }

    // DELETE
    public function destroy(Examination $pemeriksaan)
    {
        $this->pastikanBelumTerkunci($pemeriksaan);

        $pathFoto = $pemeriksaan->photos()->pluck('path')->all();

        $pemeriksaan->delete(); // baris foto ikut terhapus otomatis (CASCADE di database)

        $this->hapusFile($pathFoto); // file fotonya dibersihkan dari penyimpanan

        return redirect()
            ->route('kader.pemeriksaan.index')
            ->with('success', 'Data pemeriksaan berhasil dihapus.');
    }

    // ---------- Bagian pendukung (dipakai bersama oleh store dan update) ----------

    // Pemeriksaan bulan sebelumnya otomatis terkunci
    private function pastikanBelumTerkunci(Examination $pemeriksaan): void
    {
        abort_if(
            ! $pemeriksaan->examination_date->isSameMonth(now(), true),
            403,
            'Data bulan sebelumnya sudah terkunci.'
        );
    }

    // Simpan file foto yang diunggah, kembalikan daftar lokasinya
    private function simpanFoto(Request $request): array
    {
        $path = [];

        foreach ($request->file('photos', []) as $file) {
            $path[] = $file->store('pemeriksaan', 'local');
        }

        return $path;
    }

    private function hapusFile(array $path): void
    {
        if ($path !== []) {
            Storage::disk('local')->delete($path);
        }
    }

    private function idFotoDihapus(Request $request): array
    {
        return array_map('intval', (array) $request->input('remove_photos', []));
    }

    private function tolakGanda()
    {
        return back()->withInput()->withErrors([
            'examination_date' => 'Balita ini sudah memiliki pemeriksaan pada tanggal tersebut.',
        ]);
    }

    private function aturan(Request $request, ?Examination $pemeriksaan = null): array
    {
        return [
            'toddler_id' => ['required', 'exists:toddlers,id'],
            'examination_date' => [
                'required',
                'date',
                'after_or_equal:' . now()->startOfMonth()->toDateString(), // hanya bulan berjalan
                'before_or_equal:today',                                    // tidak boleh tanggal depan
                // Satu balita hanya boleh punya satu pemeriksaan per hari.
                // whereDate dipakai agar pembandingan tanggal benar di MySQL maupun SQLite.
                // Saat update, data yang sedang diedit tidak dihitung sebagai duplikat.
                function (string $atribut, mixed $nilai, Closure $gagal) use ($request, $pemeriksaan) {
                    $ganda = Examination::where('toddler_id', $request->input('toddler_id'))
                        ->whereDate('examination_date', $nilai)
                        ->when($pemeriksaan, fn ($q) => $q->where('id', '!=', $pemeriksaan->id))
                        ->exists();

                    if ($ganda) {
                        $gagal('Balita ini sudah memiliki pemeriksaan pada tanggal tersebut.');
                    }
                },
            ],
            'weight'             => ['required', 'numeric', 'between:1,40'],
            'height'             => ['required', 'numeric', 'between:30,130'],
            'head_circumference' => ['required', 'numeric', 'between:20,60'],
            'arm_circumference'  => ['required', 'numeric', 'between:5,30'],
            'nutrition_status'   => ['required', Rule::in(['Gizi Baik', 'Gizi Kurang', 'Gizi Lebih'])],
            'notes'              => ['nullable', 'string', 'max:500'],

            // Foto bukti (opsional): maksimal 3 per pemeriksaan, JPG/PNG, masing-masing maksimal 2 MB
            'photos'             => [
                'bail',
                'nullable',
                'array',
                'max:' . Examination::MAKS_FOTO,
                // Saat ubah data, foto yang sudah ada (dikurangi yang dicentang hapus) ikut dihitung
                function (string $atribut, mixed $nilai, Closure $gagal) use ($request, $pemeriksaan) {
                    $sisa = $pemeriksaan
                        ? $pemeriksaan->photos()->whereNotIn('id', $this->idFotoDihapus($request))->count()
                        : 0;

                    if ($sisa + count($nilai) > Examination::MAKS_FOTO) {
                        $gagal('Maksimal ' . Examination::MAKS_FOTO . ' foto per pemeriksaan (termasuk foto yang sudah ada).');
                    }
                },
            ],
            'photos.*'           => ['image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'remove_photos'      => ['nullable', 'array'],
            'remove_photos.*'    => ['integer'],
        ];
    }

    private function pesan(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'numeric'  => ':attribute harus berupa angka.',
            'between'  => ':attribute harus di antara :min dan :max.',
            'date'     => ':attribute harus berupa tanggal yang valid.',
            'exists'   => ':attribute tidak ditemukan.',
            'in'       => ':attribute tidak valid.',
            'string'   => ':attribute harus berupa teks.',
            'max'      => ':attribute maksimal :max karakter.',
            'photos.max'                       => 'Maksimal ' . Examination::MAKS_FOTO . ' foto per pemeriksaan.',
            'photos.*.image'                   => 'Setiap file harus berupa gambar.',
            'photos.*.mimes'                   => 'Foto harus berformat JPG atau PNG.',
            'photos.*.max'                     => 'Ukuran tiap foto maksimal 2 MB.',
            'photos.*.uploaded'                => 'Foto gagal diunggah. Pastikan ukuran tiap foto tidak lebih dari 2 MB.',
            'examination_date.after_or_equal'  => 'Tanggal pemeriksaan hanya bisa di bulan berjalan.',
            'examination_date.before_or_equal' => 'Tanggal pemeriksaan tidak boleh lebih dari hari ini.',
        ];
    }

    private function atribut(): array
    {
        return [
            'toddler_id'         => 'Balita',
            'examination_date'   => 'Tanggal pemeriksaan',
            'weight'             => 'Berat badan',
            'height'             => 'Tinggi badan',
            'head_circumference' => 'Lingkar kepala',
            'arm_circumference'  => 'Lingkar lengan',
            'nutrition_status'   => 'Status gizi',
            'notes'              => 'Catatan',
            'photos'             => 'Foto pemeriksaan',
            'photos.*'           => 'Foto',
        ];
    }
}