@extends('layouts.app')

@section('title', 'Data Balita & Wali')

@section('content')
@php
    $area  = auth()->user()->areaPrefix(); // kader atau bidan
    $tulis = $area === 'kader';            // hanya kader yang boleh menambah/ubah/hapus/reset
@endphp
<h2 class="judul">Daftar Balita</h2>

<div class="bar">
    <form method="GET" action="{{ route($area . '.balita.index') }}" class="cari">
        <div class="fg fg-cari">
            <label for="q">Cari</label>
            <input type="text" id="q" name="q" value="{{ $q }}" placeholder="Nama balita / wali / email">
        </div>
        <div class="fg">
            <label for="gender">Jenis kelamin</label>
            <select id="gender" name="gender">
                <option value="">Semua</option>
                <option value="L" @selected($gender === 'L')>Laki-laki</option>
                <option value="P" @selected($gender === 'P')>Perempuan</option>
            </select>
        </div>
        <div class="fg">
            <label for="urut">Urutkan</label>
            <select id="urut" name="urut">
                @foreach ($opsiUrut as $kunci => $opsi)
                    <option value="{{ $kunci }}" @selected($urut === $kunci)>{{ $opsi[2] }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn" type="submit">Terapkan</button>
        <a class="btn btn-outline" href="{{ route($area . '.balita.index') }}">Reset</a>
    </form>
    @if ($tulis)
        <a class="btn" href="{{ route('kader.balita.create') }}">+ Tambah Balita</a>
    @endif
</div>

<p class="hint">
    @if ($balita->total() > 0)
        Menampilkan {{ $balita->firstItem() }}-{{ $balita->lastItem() }} dari {{ $balita->total() }} balita.
    @else
        Tidak ada data yang ditampilkan.
    @endif
    @if ($q !== '')
        Hasil pencarian: <strong>{{ $q }}</strong>
    @endif
</p>

<div class="tb">
    <table>
        <thead>
            <tr>
                <th>No</th><th>Nama Balita</th><th>Tgl Lahir</th><th>Usia</th>
                <th>Jenis Kelamin</th><th>Nama Wali</th><th>No. HP</th><th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($balita as $b)
                <tr>
                    <td>{{ $balita->firstItem() + $loop->index }}</td>
                    <td>
                        <div class="sel-nama">
                            @include('partials.avatar-balita', ['balita' => $b, 'ukuran' => 'kecil'])
                            <span>{{ $b->name }}</span>
                        </div>
                    </td>
                    <td>{{ $b->birth_date->format('d-m-Y') }}</td>
                    <td>{{ $b->usia }} bulan</td>
                    <td>{{ $b->gender === 'P' ? 'Perempuan' : 'Laki-laki' }}</td>
                    <td>{{ $b->user->name }}</td>
                    <td>{{ $b->user->phone }}</td>
                    <td class="aksi">
                        <button type="button" class="btn btn-outline btn-ikon"
                                title="Lihat detail" aria-label="Lihat detail {{ $b->name }}"
                                onclick="document.getElementById('detail-{{ $b->id }}').showModal()">
                            <i class="fa-solid fa-eye"></i>
                        </button>

                        @if ($tulis)
                        <a class="btn btn-outline btn-ikon" href="{{ route('kader.balita.edit', $b) }}"
                        title="Ubah data" aria-label="Ubah data {{ $b->name }}">
                            <i class="fa-solid fa-pen-to-square"></i>
                        </a>

                        <form method="POST" action="{{ route('kader.balita.reset-sandi', $b) }}">
                            @csrf
                            @method('PUT')
                            <button type="submit" class="btn btn-outline btn-sm btn-reset"
                                    onclick="return confirm('Reset kata sandi akun orang tua ini?')">
                                <i class="fa-solid fa-key"></i> Reset Sandi
                            </button>
                        </form>

                        <form method="POST" action="{{ route('kader.balita.destroy', $b) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-ikon" title="Hapus data"
                                    aria-label="Hapus data {{ $b->name }}"
                                    onclick="return confirm('Hapus data balita beserta akun orang tuanya? Seluruh riwayat pemeriksaan dan imunisasinya juga ikut terhapus.')">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8">
                        @if ($q !== '' || $gender !== '')
                            @include('partials.empty',[
                            'ikon' => 'fa-magnifying-glass',
                            'judul' => 'Data tidak ditemukan',
                            'teks' => 'Tidak ada balita yang cocok dengan pencarian atau filter. Coba kata kunci lain, atau reset filter.',
                            'rute' => route($area . '.balita.index'),
                            'tombol' => 'Reset Filter',
                            ])
                        @else
                            @include('partials.empty',[
                            'ikon' => 'fa-baby',
                            'judul' => 'Belum ada data balita',
                            'teks' => $tulis ? 'Klik tombol + Tambah Balita di atas untuk menambahkan balita pertama beserta akun orang tuanya.' : 'Data balita diisi oleh kader.',
                            ])
                        @endif
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

{{ $balita->links('partials.pagination') }}

{{-- Popup detail: satu per balita --}}
@foreach ($balita as $b)
    <dialog id="detail-{{ $b->id }}" onclick="if (event.target === this) this.close()">
        <div class="modal-head">
            @include('partials.avatar-balita', ['balita' => $b])
            <div>
                <h3>{{ $b->name }}</h3>
                <span class="badge {{ $b->gender === 'P' ? 'pink' : '' }}">
                    {{ $b->gender === 'P' ? 'Perempuan' : 'Laki-laki' }}
                </span>
            </div>
        </div>

        <div class="modal-body">
            <dl class="info">
                <dt>Tanggal lahir</dt><dd>{{ $b->birth_date->format('d-m-Y') }}</dd>
                <dt>Usia</dt><dd>{{ $b->usia }} bulan</dd>
                <dt>Nama wali</dt><dd>{{ $b->user->name }}</dd>
                <dt>No. HP</dt><dd>{{ $b->user->phone }}</dd>
                <dt>Alamat</dt><dd>{{ $b->user->address }}</dd>
                <dt>Email</dt><dd>{{ $b->user->email }}</dd>
            </dl>
        </div>

        <div class="modal-foot">
            <form method="dialog"><button class="btn">Tutup</button></form>
        </div>
    </dialog>
@endforeach

{{-- Popup kata sandi sementara: hanya muncul sekali setelah Reset Sandi --}}
@if (session('sandi_sementara'))
    <dialog id="sandi-sementara">
        <div class="modal-head">
            <h3><i class="fa-solid fa-key"></i> Kata sandi sementara</h3>
        </div>
        <div class="modal-body">
            <p class="konfirmasi">Akun <b>{{ session('sandi_untuk') }}</b>. Berikan kata sandi ini kepada orang tua.
                Kata sandi hanya tampil sekali dan harus diganti saat masuk pertama.</p>
            <div class="sandi-kotak">{{ session('sandi_sementara') }}</div>
        </div>
        <div class="modal-foot">
            <form method="dialog"><button class="btn">Selesai</button></form>
        </div>
    </dialog>
    <script>document.getElementById('sandi-sementara').showModal();</script>
@endif
@endsection