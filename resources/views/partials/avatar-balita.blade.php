{{-- Foto balita, atau ikon bila belum ada foto. Variabel: $balita, $ukuran (opsional: "kecil") --}}
<div class="avatar {{ $balita->gender === 'L' ? 'laki' : '' }} {{ $ukuran ?? '' }}">
    @if ($balita->foto_url)
        <img src="{{ $balita->foto_url }}" alt="Foto {{ $balita->name }}" loading="lazy">
    @else
        <i class="fa-solid {{ $balita->gender === 'P' ? 'fa-child-dress' : 'fa-child' }}"></i>
    @endif
</div>