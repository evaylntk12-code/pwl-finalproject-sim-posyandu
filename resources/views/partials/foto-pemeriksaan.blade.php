{{-- Thumbnail foto bukti pemeriksaan (klik untuk memperbesar). Variabel: $pemeriksaan (photos sudah di-load) --}}
@if ($pemeriksaan->photos->isNotEmpty())
    <div class="galeri-mini">
        @foreach ($pemeriksaan->photos as $f)
            <button type="button" class="foto-mini" title="Klik untuk memperbesar"
                    aria-label="Perbesar foto pemeriksaan {{ $loop->iteration }}"
                    data-url="{{ $f->url }}" onclick="bukaFoto(this.dataset.url)">
                <img src="{{ $f->url }}" alt="Foto pemeriksaan {{ $loop->iteration }}" loading="lazy">
            </button>
        @endforeach
    </div>
@else
    -
@endif