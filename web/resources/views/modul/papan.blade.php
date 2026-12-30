{{-- Tata letak Daftar dan Kanban, sama dengan To-Do List (css/papan-tugas.css): satu kolom per judul, satu baris per bab. --}}
<div class="tb-papan" data-tata="kanban list" hidden>
    @foreach ($dokumen->sortByDesc('id') as $d)
        @php $boleh = $d->bisaDiubah($saya); $draft = $d->selesai_pada === null; @endphp
        <section class="tb-daftar" data-cari="{{ $d->teksCari() }}" data-sop="{{ $d->id }}" @if ($boleh) data-boleh @endif aria-label="{{ $d->judul }}">
            <header>
                <h3><a href="{{ $d->alamat() }}">{{ $d->judul }}</a><small>{{ $d->pembuat?->name ?? '-' }} · {{ $boleh ? ($draft ? __('Draft') : __('Selesai dibuat')) : __('View only') }}</small></h3>
                <span class="tb-hitung" title="{{ __(':n bab', ['n' => $d->langkah->count()]) }}">{{ $d->langkah->count() }}</span>
                <button type="button" class="tb-bulat tb-titik" data-menu aria-haspopup="menu" aria-expanded="false" data-lihat="{{ $d->alamat() }}" @if ($boleh) data-edit="{{ route('modul.edit', $d->id) }}" data-hapus="{{ route('modul.hapus', $d->id) }}" @endif
                    data-nama="{{ $d->judul }}" title="{{ __('Menu') }}" aria-label="{{ __('Menu') }}: {{ $d->judul }}"><x-ikon nama="titik" /></button>
            </header>
            @if ($boleh)
                <form class="tb-tambah" data-tambah="{{ route('modul.langkah', $d->id) }}" data-tanpa-memuat><x-ikon nama="tambah" /><input name="judul" maxlength="200" required autocomplete="off" placeholder="{{ __('Judul bab baru') }}" aria-label="{{ __('Judul bab baru') }}: {{ $d->judul }}"></form>
            @endif
            <ol class="tb-tugas-semua" data-urut="{{ route('modul.urut', $d->id) }}">
                @foreach ($d->langkah as $l)
                    <li class="tb-tugas" data-langkah="{{ $l->id }}" draggable="{{ $boleh ? 'true' : 'false' }}">
                        <b class="sop-angka">{{ $loop->iteration }}</b>
                        <a class="tb-isi" draggable="false" href="{{ $d->alamatBuku() }}#bab-{{ $l->id }}">
                            @if ($l->judul)<span class="tb-judul">{{ $l->judul }}</span>@endif
                            @if ($l->isi)<span class="tb-detail">{{ $l->isi }}</span>@endif
                            @if ($l->gambar)<img src="{{ $l->alamatGambar() }}" alt="{{ __('Gambar bab :n', ['n' => $loop->iteration]) }}" loading="lazy" draggable="false">@endif
                        </a>
                    </li>
                @endforeach
            </ol>
        </section>
    @endforeach
    <div class="tb-daftar-baru"><a href="{{ route('modul.tambah') }}">+ {{ __('Buat modul') }}</a></div>
</div>
