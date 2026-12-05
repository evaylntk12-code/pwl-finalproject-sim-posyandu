@extends('layouts.app')

@section('title', ($akun ? 'Ubah ' : 'Tambah ') . $label)

@section('content')
@php
    $ubah  = ! is_null($akun);
    $kecil = strtolower($label);
@endphp

<h2 class="judul">{{ $ubah ? 'Ubah Data ' . $label : 'Tambah Akun ' . $label }}</h2>

@if ($errors->any())
    <div class="alert alert-error">
        <i class="fa-solid fa-circle-exclamation"></i>
        Data belum bisa disimpan. Periksa isian yang bertanda merah.
    </div>
@endif

<form method="POST" action="{{ $ubah ? route('admin.' . $role . '.update', $akun) : route('admin.' . $role . '.store') }}" class="card form-card">
    @csrf
    @if ($ubah)
        @method('PUT')
    @endif

    <div class="fg">
        <label for="name">Nama {{ $kecil }}</label>
        <input type="text" id="name" name="name" value="{{ old('name', $akun?->name) }}"
               class="@error('name') is-invalid @enderror">
        @error('name') <div class="pesan-error">{{ $message }}</div> @enderror
    </div>

    <div class="fg">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="{{ old('email', $akun?->email) }}"
               class="@error('email') is-invalid @enderror">
        @error('email') <div class="pesan-error">{{ $message }}</div> @enderror
    </div>

    <div class="fg">
        <label for="phone">No. HP</label>
        <input type="tel" id="phone" name="phone" placeholder="08xx-xxxx-xxxx"
               value="{{ old('phone', $akun?->phone) }}"
               class="@error('phone') is-invalid @enderror">
        @error('phone') <div class="pesan-error">{{ $message }}</div> @enderror
    </div>

    @unless ($ubah)
        <div class="fg">
            <label for="password">Kata sandi awal</label>
            @include('partials.input-sandi', ['nama' => 'password', 'placeholder' => 'Minimal 8 karakter', 'auto' => 'new-password'])
            @error('password') <div class="pesan-error">{{ $message }}</div> @enderror
        </div>
        <p class="hint"><i class="fa-solid fa-circle-info"></i> {{ $label }} akan diminta mengganti kata sandi awal saat masuk pertama.</p>
    @else
        <p class="hint"><i class="fa-solid fa-circle-info"></i> Kata sandi tidak diubah di sini. Untuk mereset, pakai tombol <b>Reset Sandi</b> di daftar {{ $kecil }}.</p>
    @endunless

    <button class="btn" type="submit">Simpan</button>
    <a class="btn btn-outline" href="{{ route('admin.' . $role . '.index') }}">Batal</a>
</form>
@endsection