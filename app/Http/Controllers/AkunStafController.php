<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MembuatSandiSementara;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Dasar untuk kelola akun petugas (bidan dan kader). Hanya bisa dibuka oleh role admin (routes/web.php).
 * Setiap turunan menentukan satu role saja, jadi halaman akun kader tidak bisa menyentuh akun bidan, dan sebaliknya.
 *
 * Akun admin sendiri tidak punya menu apa pun di sini: hanya dibuat lewat seeder.
 * Akun orang tua dibuat oleh kader saat mendaftarkan balita (BalitaController).
 */
abstract class AkunStafController extends Controller
{
    use MembuatSandiSementara;

    /** Role yang dikelola: User::ROLE_KADER atau User::ROLE_BIDAN */
    abstract protected function role(): string;

    /** Nama yang tampil di layar, contoh: "Kader" */
    abstract protected function label(): string;

    // Awalan nama route: admin.kader atau admin.bidan
    private function rute(string $nama): string
    {
        return 'admin.' . $this->role() . '.' . $nama;
    }

    private function tampilan(string $nama, array $data = [])
    {
        return view('admin.staf.' . $nama, $data + [
            'role'  => $this->role(),
            'label' => $this->label(),
        ]);
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        $daftar = User::where('role', $this->role())
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('name', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%");
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        return $this->tampilan('index', compact('daftar', 'q'));
    }

    public function create()
    {
        return $this->tampilan('form', ['akun' => null]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->aturan(), $this->pesan(), $this->atribut());

        User::create([
            'name'                 => $validated['name'],
            'email'                => $validated['email'],
            'password'             => Hash::make($validated['password']),
            'role'                 => $this->role(), // role ditetapkan server, bukan dari input form
            'phone'                => $validated['phone'] ?? null,
            'must_change_password' => true,
        ]);

        return redirect()
            ->route($this->rute('index'))
            ->with('success', 'Akun ' . strtolower($this->label()) . ' berhasil ditambahkan.');
    }

    public function edit(User $akun)
    {
        $this->pastikanRoleSesuai($akun);

        return $this->tampilan('form', compact('akun'));
    }

    public function update(Request $request, User $akun)
    {
        $this->pastikanRoleSesuai($akun);

        $validated = $request->validate($this->aturan($akun), $this->pesan(), $this->atribut());

        $akun->update([
            'name'  => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
        ]);

        return redirect()
            ->route($this->rute('index'))
            ->with('success', 'Data ' . strtolower($this->label()) . ' berhasil diperbarui.');
    }

    public function destroy(User $akun)
    {
        $this->pastikanRoleSesuai($akun);
        $akun->delete(); // riwayat pemeriksaan dan imunisasi tetap ada (user_id menjadi kosong)

        return redirect()
            ->route($this->rute('index'))
            ->with('success', 'Akun ' . strtolower($this->label()) . ' berhasil dihapus.');
    }

    public function resetSandi(User $akun)
    {
        $this->pastikanRoleSesuai($akun);

        $sementara = $this->sandiSementara();

        $akun->update([
            'password'             => Hash::make($sementara),
            'must_change_password' => true,
        ]);

        return redirect()
            ->route($this->rute('index'))
            ->with('success', 'Kata sandi berhasil direset.')
            ->with('sandi_sementara', $sementara)
            ->with('sandi_untuk', $akun->name);
    }

    // ---------- Bagian pendukung ----------

    // Route model binding mengambil user mana pun berdasarkan id.
    // Halaman ini hanya untuk satu role, jadi akun dengan role lain dianggap tidak ada (404).
    private function pastikanRoleSesuai(User $user): void
    {
        abort_unless($user->role === $this->role(), 404);
    }

    private function aturan(?User $akun = null): array
    {
        $aturan = [
            'name'  => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'regex:/^[0-9+\-\s]{8,20}$/'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($akun?->id),
            ],
        ];

        if (is_null($akun)) {
            $aturan['password'] = ['required', 'string', 'min:8'];
        }

        return $aturan;
    }

    private function pesan(): array
    {
        return [
            'required'     => ':attribute wajib diisi.',
            'string'       => ':attribute harus berupa teks.',
            'max'          => ':attribute maksimal :max karakter.',
            'min'          => ':attribute minimal :min karakter.',
            'email'        => ':attribute harus berupa alamat email yang valid.',
            'phone.regex'  => 'No. HP hanya boleh berisi angka, spasi, tanda + dan - (8 sampai 20 karakter).',
            'email.unique' => 'Email ini sudah terdaftar.',
        ];
    }

    private function atribut(): array
    {
        return [
            'name'     => 'Nama ' . strtolower($this->label()),
            'phone'    => 'No. HP',
            'email'    => 'Email',
            'password' => 'Kata sandi awal',
        ];
    }
}