{{-- Kerangka semua halaman Network Monitoring: navbar PT, dialog, dan skrip bersama.
     $isi['alamat'] menimpa alamat bawaan.
     $pt = slug PT yang sedang dibuka (null = device yang belum punya PT); menentukan PT yang menyala di navbar. --}}
@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $kataBersama = ['Aksi', 'Judul / Sub Judul', 'Belum pernah di-poll', 'Terakhir dicek', 'Menampilkan :a - :b dari :n device', 'Menampilkan :a - :b dari :n sensor', 'Sebelumnya', 'Berikutnya',
        'Tidak ada device yang cocok.', 'Belum ada device.', 'Detail', 'Baca sekarang', 'Ubah', 'Hapus', 'Terhubung', 'Tidak terhubung', 'Gagal', 'Permintaan gagal, coba lagi.',
        'Tidak ada data yang bisa diekspor.', 'detik', ':n device', 'Daftar Judul', 'Daftar Sub Judul', ':n sub judul', 'Tambah Judul', 'Tambah Sub Judul', 'Ubah Judul', 'Ubah Sub Judul', 'Judul', 'Sub Judul',
        'Langsung di bawah Judul', 'Pilih Judul dulu', 'Tanpa Sub Judul', 'Pilih Judul', 'Buka atau tutup isi :nama'];
@endphp

@prepend('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/pengguna.css') }}">
    <link rel="stylesheet" href="{{ $berkas('css/hak-akses.css') }}">
    <link rel="stylesheet" href="{{ $berkas('css/pemantauan.css') }}">
    <script src="{{ $berkas('js/ekspor.js') }}" defer></script>
    <script src="{{ $berkas('js/pemantauan.js') }}" defer></script>
@endprepend

@section('isi')
    @if (! request()->routeIs('pemantauan.zte'))
        <nav class="nav-halaman" aria-label="Device Monitoring">
            @foreach (App\Services\Pemantauan\Judul::PT as $slug => $nama)
                <a href="{{ route('pemantauan.pt', $slug) }}" @if (($pt ?? null) === $slug) aria-current="page" @endif>{{ $nama }}</a>
            @endforeach
        </nav>
    @endif

    <div class="pengguna pantau">
        @yield('pantau')
    </div>

    <dialog class="dialog" id="dialog-info" aria-labelledby="judul-info">
        <h2 id="judul-info"></h2>
        <p id="teks-info"></p>
        <form method="dialog" class="dialog-aksi"><button class="tombol tombol-utama">{{ __('Tutup') }}</button></form>
    </dialog>

    <dialog class="dialog" id="dialog-hapus-device" aria-labelledby="judul-hapus-device">
        <form method="post">
            @csrf
            @method('delete')
            <h2 id="judul-hapus-device">{{ __('Hapus device?') }}</h2>
            <p><strong></strong><br>{{ __('Device beserta seluruh riwayatnya akan dihapus dan tidak dapat dikembalikan.') }}</p>
            <div class="dialog-aksi"><button type="button" class="tombol" data-tutup autofocus>{{ __('Batal') }}</button><button class="tombol tombol-bahaya">{{ __('Ya, hapus') }}</button></div>
        </form>
    </dialog>

    @foreach (['mata', 'segar', 'ubah', 'sampah', 'kanan', 'kiri', 'bawah', 'folder', 'folder-tambah', 'gedung', 'tambah', 'jaringan', 'perisai', 'server', 'bola', 'database', 'layar', 'centang', 'silang', 'jam', 'jeda'] as $i)
        <template id="ikon-{{ $i }}"><x-ikon :nama="$i" /></template>
    @endforeach

    {{-- Alamat dengan 0 diganti nomor device oleh skrip. --}}
    <script type="application/json" id="data-pantau">{!! json_encode([
        'alamat' => ($isi['alamat'] ?? []) + [
            'status' => route('pemantauan.status'),
            'device' => route('pemantauan.detail', 0),
            'tambah' => route('pemantauan.tambah'),
            'pt' => isset($pt) ? route('pemantauan.pt', $pt) : null,
        ],
        'kata' => collect([...$kataBersama, ...($kata ?? [])])->mapWithKeys(fn ($k) => [$k => __($k)]),
    ] + ($isi ?? []), JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endsection
