@extends('layouts.auth')

@section('title', 'Lupa Kata Sandi')

@section('content')
<div class="auth-card">
    <div class="auth-logo bulat"><i class="fa-solid fa-key"></i></div>
    <h1>Lupa Kata Sandi</h1>
    <p class="auth-sub">
        Kata sandi direset oleh petugas, lalu kamu diberi kata sandi sementara
        dan diminta menggantinya saat masuk.
    </p>

    <ul class="auth-sub" style="text-align:left;margin:0 0 18px;padding-left:20px">
        <li><strong>Orang tua:</strong> hubungi kader Posyandu.</li>
        <li><strong>Bidan dan kader:</strong> hubungi admin.</li>
    </ul>

    <a class="btn-masuk" href="{{ route('login') }}">Kembali ke login</a>
</div>
@endsection