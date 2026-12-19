@extends('layout')

@php($berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f)))

@section('judul', __('Users'))

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/pengguna.css') }}">
    <script src="{{ $berkas('js/pengguna.js') }}" defer></script>
@endpush

@section('isi')
    <div class="pengguna">
        <header class="pengguna-judul">
            <span class="ikon-bulat"><x-ikon nama="orang" /></span>
            <div>
                <h1>{{ __('Users') }}</h1>
                <p class="redup">{{ __('Daftar akun yang terdaftar di aplikasi ini') }}</p>
            </div>
            @if ($admin)
                <div class="pengguna-tombol">
                    <a class="tombol" href="{{ route('hak-akses') }}"><x-ikon nama="kunci" /> {{ __('Atur Hak Akses') }}</a>
                    <a class="tombol tombol-utama" href="{{ route('pengguna.tambah') }}"><x-ikon nama="tambah" /> {{ __('Tambah akun') }}</a>
                </div>
            @endif
        </header>

        <section class="pengguna-kartu" aria-label="{{ __('Tabel pengguna') }}">
            <div class="pengguna-atur">
                <select class="pilih" id="jumlah" aria-label="{{ __('Jumlah baris per halaman') }}">
                    @foreach ([10, 15, 25, 50] as $n)
                        <option value="{{ $n }}">{{ $n }}</option>
                    @endforeach
                    <option value="0">{{ __('Semua') }}</option>
                </select>
                <label class="cari-tabel"><x-ikon nama="cari" /><input type="search" id="cari" placeholder="{{ __('Cari data...') }}" aria-label="{{ __('Cari pengguna') }}" autocomplete="off"></label>
                <button type="button" class="tombol" id="atur-ulang"><x-ikon nama="segar" /> {{ __('Reset') }}</button>
            </div>

            <div class="tabel-gulir" tabindex="0" role="region" aria-label="{{ __('Tabel pengguna') }}">
                <table id="tabel-pengguna">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('No') }}</th>
                            @foreach (['Nama', 'Email', 'Role', 'Dibuat'] as $kolom)
                                <th scope="col" @if ($loop->first) aria-sort="ascending" @endif><button type="button" data-urut="{{ $loop->iteration }}">{{ __($kolom) }} <x-ikon nama="bawah" /></button></th>
                            @endforeach
                            @if ($admin)<th scope="col">{{ __('Aksi') }}</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pengguna as $u)
                            <tr>
                                <td></td>
                                <td class="nama">{{ $u->name }}</td>
                                <td>{{ $u->email }}</td>
                                <td><span @class(['lencana', 'lencana-biru' => $u->isAdmin()])>{{ $u->role->label() }}</span></td>
                                <td data-nilai="{{ $u->created_at?->timestamp }}">{{ $u->created_at?->timezone('Asia/Jakarta')->format('d-m-Y H:i') ?? '-' }}</td>
                                @if ($admin)
                                    <td>
                                        @if ($u->is(auth()->user()))
                                            {{ __('Akun Anda') }}
                                        @else
                                            <button type="button" class="tombol tombol-bahaya" data-hapus="{{ route('pengguna.hapus', $u) }}" data-nama="{{ $u->name }}" aria-label="{{ __('Hapus :nama', ['nama' => $u->name]) }}"><x-ikon nama="sampah" /> {{ __('Hapus') }}</button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="kosong" id="kosong" hidden>{{ __('Tidak ada data yang cocok dengan pencarian.') }}</p>
            </div>

            <div class="tabel-kaki">
                <span id="info" role="status" data-teks="{{ __('Menampilkan :a - :b dari :n data') }}" data-saring="{{ __('(disaring dari :n data)') }}"></span>
                <button type="button" class="tautan" data-halaman="-1"><x-ikon nama="kiri" /> {{ __('Sebelumnya') }}</button>
                <button type="button" class="tautan" data-halaman="1">{{ __('Berikutnya') }} <x-ikon nama="kanan" /></button>
            </div>
        </section>
    </div>

    @if ($admin)
        <dialog class="dialog" id="dialog-hapus" aria-labelledby="judul-hapus">
            <form method="post">
                @csrf
                @method('delete')
                <h2 id="judul-hapus">{{ __('Hapus pengguna?') }}</h2>
                <p><strong id="nama-hapus"></strong><br>{{ __('Akun yang dihapus tidak dapat dikembalikan.') }}</p>
                <div class="dialog-aksi">
                    <button type="button" class="tombol" id="batal-hapus" autofocus>{{ __('Batal') }}</button>
                    <button class="tombol tombol-bahaya">{{ __('Ya, hapus') }}</button>
                </div>
            </form>
        </dialog>
    @endif
@endsection
