@extends('layouts.app')

@section('title', 'Akun ' . $label)

@section('content')
@php
    $ikon = $role === 'bidan' ? 'fa-user-doctor' : 'fa-user-nurse';
    $kecil = strtolower($label);
@endphp

<h2 class="judul">Daftar Akun {{ $label }}</h2>

<div class="bar">
    <form method="GET" action="{{ route('admin.' . $role . '.index') }}" class="cari">
        <div class="fg fg-cari">
            <label for="q">Cari</label>
            <input type="text" id="q" name="q" value="{{ $q }}" placeholder="Nama / email {{ $kecil }}">
        </div>
        <button class="btn" type="submit">Terapkan</button>
        <a class="btn btn-outline" href="{{ route('admin.' . $role . '.index') }}">Reset</a>
    </form>
    <a class="btn" href="{{ route('admin.' . $role . '.create') }}">+ Tambah {{ $label }}</a>
</div>

<p class="hint">
    @if ($daftar->total() > 0)
        Menampilkan {{ $daftar->firstItem() }}-{{ $daftar->lastItem() }} dari {{ $daftar->total() }} {{ $kecil }}.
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
            <tr><th>No</th><th>Nama {{ $label }}</th><th>Email</th><th>No. HP</th><th>Aksi</th></tr>
        </thead>
        <tbody>
            @forelse ($daftar as $a)
                <tr>
                    <td>{{ $daftar->firstItem() + $loop->index }}</td>
                    <td>{{ $a->name }}</td>
                    <td>{{ $a->email }}</td>
                    <td>{{ $a->phone ?: '-' }}</td>
                    <td class="aksi">
                        <a class="btn btn-outline btn-ikon" href="{{ route('admin.' . $role . '.edit', $a) }}"
                           title="Ubah data" aria-label="Ubah data {{ $a->name }}">
                            <i class="fa-solid fa-pen-to-square"></i>
                        </a>

                        <form method="POST" action="{{ route('admin.' . $role . '.reset-sandi', $a) }}">
                            @csrf
                            @method('PUT')
                            <button type="submit" class="btn btn-outline btn-sm btn-reset"
                                    onclick="return confirm('Reset kata sandi akun {{ $kecil }} ini?')">
                                <i class="fa-solid fa-key"></i> Reset Sandi
                            </button>
                        </form>

                        <form method="POST" action="{{ route('admin.' . $role . '.destroy', $a) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-ikon" title="Hapus akun"
                                    aria-label="Hapus akun {{ $a->name }}"
                                    onclick="return confirm('Hapus akun {{ $kecil }} ini?')">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">
                        @if ($q !== '')
                            @include('partials.empty', [
                                'ikon'   => 'fa-magnifying-glass',
                                'judul'  => 'Data tidak ditemukan',
                                'teks'   => 'Tidak ada ' . $kecil . ' yang cocok dengan pencarian. Coba kata kunci lain.',
                                'rute'   => route('admin.' . $role . '.index'),
                                'tombol' => 'Reset Pencarian',
                            ])
                        @else
                            @include('partials.empty', [
                                'ikon'  => $ikon,
                                'judul' => 'Belum ada akun ' . $kecil,
                                'teks'  => 'Klik tombol + Tambah ' . $label . ' di atas untuk membuat akun ' . $kecil . ' pertama.',
                            ])
                        @endif
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

{{ $daftar->links('partials.pagination') }}

{{-- Popup kata sandi sementara: hanya muncul sekali setelah Reset Sandi --}}
@if (session('sandi_sementara'))
    <dialog id="sandi-sementara">
        <div class="modal-head">
            <h3><i class="fa-solid fa-key"></i> Kata sandi sementara</h3>
        </div>
        <div class="modal-body">
            <p class="konfirmasi">Akun <b>{{ session('sandi_untuk') }}</b>. Berikan kata sandi ini kepada {{ $kecil }}.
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