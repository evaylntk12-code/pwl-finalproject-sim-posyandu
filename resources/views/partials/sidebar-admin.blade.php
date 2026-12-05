@php
    // [nama route, ikon, label, pola route untuk menu aktif (boleh lebih dari satu)]
    $menu = [
        ['admin.dashboard',         'fa-house',        'Dashboard',          'admin.dashboard'],
        ['admin.bidan.index',       'fa-user-doctor',  'Akun Bidan',         'admin.bidan.*'],
        ['admin.kader.index',       'fa-user-nurse',   'Akun Kader',         'admin.kader.*'],
        ['admin.balita.index',      'fa-baby',         'Data Balita',        'admin.balita.*'],
        ['admin.pemeriksaan.index', 'fa-weight-scale', 'Pemeriksaan',        'admin.pemeriksaan.*'],
        ['admin.jadwal.index',      'fa-syringe',      'Jadwal & Imunisasi', 'admin.jadwal.*'],
        ['admin.laporan.index',     'fa-file-lines',   'Laporan',            'admin.laporan.*'],
    ];
@endphp

<nav class="side">
    @foreach ($menu as [$rute, $ikon, $label, $pola])
        <a href="{{ route($rute) }}" class="{{ request()->routeIs(...(array) $pola) ? 'on' : '' }}">
            <i class="fa-solid {{ $ikon }}"></i> {{ $label }}
        </a>
    @endforeach
</nav>