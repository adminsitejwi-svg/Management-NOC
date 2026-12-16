@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    $nama = array_merge(...array_values($pilihan));
    $ada = fn (?array $halaman) => array_values(array_intersect(array_keys($nama), $halaman ?? []));
@endphp

@section('judul', __('Access Rights'))

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/pengguna.css') }}">
    <link rel="stylesheet" href="{{ $berkas('css/hak-akses.css') }}">
    <script src="{{ $berkas('js/hak-akses.js') }}" defer></script>
@endpush

@section('isi')
    <div class="pengguna hak-akses">
        <header class="pengguna-judul">
            <span class="ikon-bulat"><x-ikon nama="kunci" /></span>
            <div>
                <h1>{{ __('Access Rights') }}</h1>
                <p class="redup">{{ __('Atur role setiap akun dan halaman yang boleh dibuka oleh setiap role') }}</p>
            </div>
            <button type="button" class="tombol tombol-utama" id="tambah-role"><x-ikon nama="tambah" /> {{ __('Tambah role') }}</button>
        </header>

        <section class="pengguna-kartu">
            <p class="keterangan"><x-ikon nama="info" /><span>{{ __('Halaman yang tidak dicentang hilang dari sidebar dan ditolak bila alamatnya dibuka langsung. Halaman Hak Akses dan hapus akun selalu khusus Administrator.') }}</span></p>

            <div class="tab" role="tablist" aria-label="{{ __('Access Rights') }}">
                <button type="button" role="tab" id="tab-role" aria-controls="panel-role" aria-selected="true">{{ __('Role') }} ({{ $roles->count() }})</button>
                <button type="button" role="tab" id="tab-akun" aria-controls="panel-akses-akun" aria-selected="false" tabindex="-1">{{ __('Akun') }} ({{ $akun->count() }})</button>
            </div>

            <div role="tabpanel" id="panel-role" aria-labelledby="tab-role">
                <ul class="daftar-role">
                    @foreach ($roles as $r)
                        @php($halaman = $ada($r->halaman))
                        <li>
                            <h2><x-ikon :nama="$r->admin ? 'permata' : 'perisai'" /> {{ $r->label() }}</h2>
                            @if ($r->keterangan)<p class="redup">{{ $r->keterangan }}</p>@endif
                            <p class="deret">
                                <span @class(['lencana', 'lencana-biru' => $r->admin])>{{ $r->admin ? __('Semua halaman') : __(':n dari :m halaman', ['n' => count($halaman), 'm' => count($nama)]) }}</span>
                                <span class="lencana">{{ __(':n akun', ['n' => $r->users_count]) }}</span>
                                @if ($r->bawaan)<span class="lencana">{{ __('Untuk akun baru') }}</span>@endif
                            </p>
                            @if ($halaman)
                                <p class="deret contoh-halaman">
                                    @foreach (array_slice($halaman, 0, 6) as $slug)<span>{{ $nama[$slug] }}</span>@endforeach
                                    @if (count($halaman) > 6)<span>{{ __('+:n lainnya', ['n' => count($halaman) - 6]) }}</span>@endif
                                </p>
                            @endif
                            <div class="role-aksi">
                                <button type="button" class="tombol" data-role="{{ $r->id }}" aria-label="{{ __('Atur :nama', ['nama' => $r->label()]) }}"><x-ikon :nama="$r->admin ? 'ubah' : 'daftar'" /> {{ $r->admin ? __('Ubah') : __('Atur halaman') }}</button>
                                @unless ($r->admin || $r->bawaan)
                                    <button type="button" class="tombol tombol-bahaya" data-hapus="{{ $r->id }}" aria-label="{{ __('Hapus :nama', ['nama' => $r->label()]) }}"><x-ikon nama="sampah" /> {{ __('Hapus') }}</button>
                                @endunless
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div role="tabpanel" id="panel-akses-akun" aria-labelledby="tab-akun" hidden>
                <div class="tabel-gulir" tabindex="0" role="region" aria-label="{{ __('Tabel hak akses akun') }}">
                    <table>
                        <thead>
                            <tr>
                                @foreach (['No', 'Nama', 'Role', 'Halaman yang bisa dibuka', 'Aksi'] as $kolom)
                                    <th scope="col">{{ __($kolom) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($akun as $u)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td><span class="nama">{{ $u->name }}</span>@if ($u->is(auth()->user())) <span class="lencana">{{ __('Anda') }}</span>@endif<br>{{ $u->email }}</td>
                                    <td><span @class(['lencana', 'lencana-biru' => $u->isAdmin()])>{{ $u->role->label() }}</span></td>
                                    <td>
                                        @if ($u->isAdmin())
                                            {{ __('Semua halaman') }}
                                        @else
                                            {{ $u->halaman === null ? __('Ikut role') : __('Akses khusus') }} &middot; {{ __(':n dari :m halaman', ['n' => count($ada($u->halamanBoleh())), 'm' => count($nama)]) }}
                                        @endif
                                    </td>
                                    <td><button type="button" class="tombol" data-akun="{{ $u->id }}" aria-label="{{ __('Atur :nama', ['nama' => $u->name]) }}"><x-ikon nama="gigi" /> {{ __('Atur') }}</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>

    <dialog class="dialog dialog-akses" id="dialog-role" aria-labelledby="judul-role">
        <form method="post">
            @csrf
            <input type="hidden" name="_method" value="post"><input type="hidden" name="id_role">
            <header><h2 id="judul-role"></h2><button type="button" class="tutup" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button></header>
            <div class="dialog-isi">
                <div class="dua">
                    <label>{{ __('Nama role') }}<input name="nama" required maxlength="100" autocomplete="off" placeholder="{{ __('contoh: Support') }}"></label>
                    <label>{{ __('Keterangan') }}<input name="keterangan" maxlength="255" autocomplete="off" placeholder="{{ __('opsional') }}"></label>
                </div>
                <p class="galat" role="alert" hidden></p>
                <p class="keterangan" data-info-admin><x-ikon nama="permata" /><span>{{ __('Role ini selalu bisa membuka semua halaman. Yang bisa diubah hanya nama dan keterangannya.') }}</span></p>
                @include('kerangka.pilih-halaman')
            </div>
            <div class="dialog-aksi"><button type="button" class="tombol" data-tutup>{{ __('Batal') }}</button><button class="tombol tombol-utama">{{ __('Simpan') }}</button></div>
        </form>
    </dialog>

    <dialog class="dialog dialog-akses" id="dialog-akun" aria-labelledby="judul-akun">
        <form method="post">
            @csrf
            @method('put')
            <header><h2 id="judul-akun"></h2><button type="button" class="tutup" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button></header>
            <div class="dialog-isi">
                <label>{{ __('Role') }}<select name="role_id">
                    @foreach ($roles as $r)<option value="{{ $r->id }}">{{ $r->label() }}@if ($r->admin) ({{ Str::lower(__('Semua halaman')) }})@endif</option>@endforeach
                </select></label>
                <p class="keterangan" data-info-admin><x-ikon nama="permata" /><span>{{ __('Administrator selalu bisa membuka semua halaman.') }}</span></p>
                <label class="khusus"><input type="checkbox" role="switch" class="saklar" name="khusus" value="1"><span><strong>{{ __('Akses khusus untuk akun ini') }}</strong><small>{{ __('Jika aktif, pilih sendiri halaman akun ini di bawah. Jika tidak, halamannya mengikuti role.') }}</small></span></label>
                @include('kerangka.pilih-halaman')
            </div>
            <div class="dialog-aksi"><button type="button" class="tombol" data-tutup>{{ __('Batal') }}</button><button class="tombol tombol-utama">{{ __('Simpan') }}</button></div>
        </form>
    </dialog>

    <dialog class="dialog" id="dialog-hapus-role" aria-labelledby="judul-hapus-role">
        <form method="post">
            @csrf
            @method('delete')
            <h2 id="judul-hapus-role">{{ __('Hapus role?') }}</h2>
            <p><strong></strong><br>{{ __('Role yang dihapus tidak dapat dikembalikan.') }}</p>
            <div class="dialog-aksi"><button type="button" class="tombol" data-tutup autofocus>{{ __('Batal') }}</button><button class="tombol tombol-bahaya">{{ __('Ya, hapus') }}</button></div>
        </form>
    </dialog>

    @php($data = [
        'alamat' => route('hak-akses'),
        'kata' => ['tambah' => __('Tambah role'), 'atur' => __('Atur :nama')],
        'roles' => $roles->keyBy('id')->map(fn ($r) => ['nama' => $r->nama, 'label' => $r->label(), 'keterangan' => $r->keterangan, 'admin' => $r->admin, 'halaman' => $ada($r->halaman)]),
        'akun' => $akun->keyBy('id')->map(fn ($u) => ['nama' => $u->name, 'role' => $u->role_id, 'halaman' => $u->halaman === null ? null : $ada($u->halaman)]),
        // Isian role yang ditolak server: dialognya dibuka lagi tanpa kehilangan isinya.
        'ulang' => $errors->hasBag('role') ? ['id' => old('id_role'), 'nama' => old('nama'), 'keterangan' => old('keterangan'), 'halaman' => old('halaman', []), 'galat' => $errors->getBag('role')->first()] : null,
    ])
    <script type="application/json" id="data-akses">{!! json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endsection
