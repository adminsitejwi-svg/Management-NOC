{{-- Link GDOC: pohon Judul > Sub Judul > Link. Susunannya sama dengan app/Views/LinkGdoc/index.php di portal-toko3. --}}
@extends('wiki.kerangka')

@section('judul', 'Link GDOC')

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/link-gdoc.css') }}?v={{ filemtime(public_path('css/link-gdoc.css')) }}">
@endpush

@section('isi')
<x-sinkron bagian="gdoc" />
<div class="portal-isi">
<div class="rfo-page p-4 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div class="flex items-center gap-4">
            <span class="rfo-title-ic is-sky"><i class="ti ti-brand-google-drive"></i></span>
            <div>
                <h1 class="rfo-title">Link GDOC</h1>
                <div class="rfo-subtitle">{{ $admin ? 'Data semua akun. Yang Anda buat bisa dilihat semua user.' : 'Data yang Anda buat hanya terlihat oleh Anda dan Administrator.' }}</div>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <button type="button" onclick="GDOC.judul()" class="rfo-btn rfo-btn-gray border-0 cursor-pointer"><i class="ti ti-folder-plus"></i> Tambah Judul</button>
            <button type="button" onclick="GDOC.sub()" class="rfo-btn rfo-btn-green border-0 cursor-pointer"><i class="ti ti-folders"></i> Tambah Sub Judul</button>
            <button type="button" onclick="GDOC.link()" class="rfo-btn rfo-btn-blue border-0 cursor-pointer"><i class="ti ti-plus"></i> Tambah Link</button>
        </div>
    </div>

    <div class="gd-layout">
        <aside class="gd-side card">
            <div class="gd-side-head"><b><i class="ti ti-sitemap"></i> Daftar Judul</b></div>
            <div class="gd-side-cari">
                <i class="ti ti-search"></i>
                <input type="text" id="gdCari" placeholder="Cari judul / link..." aria-label="Cari judul atau link" autocomplete="off">
            </div>
            <div class="gd-tree" id="gdPohon"></div>
        </aside>
        <section class="gd-isi card" id="gdIsi" aria-live="polite"></section>
    </div>
</div>

{{-- POP UP JUDUL --}}
<div id="modal_judul" class="fixed inset-0 bg-black/50 hidden z-[1100] flex items-center justify-center p-4">
    <div class="bg-white dark:bg-[#263240] rounded-xl shadow-xl w-full max-w-xl p-6 rfo-form" role="dialog" aria-modal="true">
        <div class="flex justify-between items-center mb-5">
            <h3 class="text-xl font-bold" data-kepala></h3>
            <button type="button" class="gd-x" data-tutup title="Tutup" aria-label="Tutup"><i class="ti ti-x"></i></button>
        </div>
        <form method="POST" data-url="{{ url('link-gdoc/judul') }}">
            @csrf
            <input type="hidden" name="id">
            <div class="rf-group">
                <label class="rf-label" for="gj_judul">Judul <span class="req">*</span></label>
                <input class="rf-input" id="gj_judul" name="judul" maxlength="150" required placeholder="Contoh: Dokumen Project">
            </div>
            <div class="d-flex">
                <button type="submit"><i class="ti ti-device-floppy"></i> Simpan</button>
                <button type="button" class="btn-back" data-tutup>Batal</button>
            </div>
        </form>
    </div>
</div>

{{-- POP UP SUB JUDUL --}}
<div id="modal_subjudul" class="fixed inset-0 bg-black/50 hidden z-[1100] flex items-center justify-center p-4">
    <div class="bg-white dark:bg-[#263240] rounded-xl shadow-xl w-full max-w-xl p-6 rfo-form" role="dialog" aria-modal="true">
        <div class="flex justify-between items-center mb-5">
            <h3 class="text-xl font-bold" data-kepala></h3>
            <button type="button" class="gd-x" data-tutup title="Tutup" aria-label="Tutup"><i class="ti ti-x"></i></button>
        </div>
        <form method="POST" data-url="{{ url('link-gdoc/subjudul') }}">
            @csrf
            <input type="hidden" name="id">
            <div class="rf-group">
                <label class="rf-label" for="gs_judul">Judul <span class="req">*</span></label>
                <select class="rf-input" id="gs_judul" name="judul_id" required></select>
            </div>
            <div class="rf-group">
                <label class="rf-label" for="gs_induk">Induk Sub Judul</label>
                <select class="rf-input" id="gs_induk" name="parent_id"></select>
                <div class="rf-hint">Pilih bila sub judul ini berada di dalam sub judul lain.</div>
            </div>
            <div class="rf-group">
                <label class="rf-label" for="gs_sub">Sub Judul <span class="req">*</span></label>
                <input class="rf-input" id="gs_sub" name="sub_judul" maxlength="150" required placeholder="Contoh: Laporan Bulanan">
            </div>
            <div class="d-flex">
                <button type="submit"><i class="ti ti-device-floppy"></i> Simpan</button>
                <button type="button" class="btn-back" data-tutup>Batal</button>
            </div>
        </form>
    </div>
</div>

{{-- POP UP LINK (tambah: jumlah baris link bebas) --}}
<div id="modal_link" class="fixed inset-0 bg-black/50 hidden z-[1100] flex items-center justify-center p-4">
    <div class="bg-white dark:bg-[#263240] rounded-xl shadow-xl w-full max-w-2xl p-6 rfo-form max-h-[92vh] overflow-y-auto" role="dialog" aria-modal="true">
        <div class="flex justify-between items-center mb-5">
            <h3 class="text-xl font-bold" data-kepala></h3>
            <button type="button" class="gd-x" data-tutup title="Tutup" aria-label="Tutup"><i class="ti ti-x"></i></button>
        </div>
        <form method="POST" data-url="{{ url('link-gdoc/link') }}">
            @csrf
            <input type="hidden" name="id">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-x-4">
                <div class="rf-group">
                    <label class="rf-label" for="gl_judul">Judul <span class="req">*</span></label>
                    <select class="rf-input" id="gl_judul" name="judul_id" required></select>
                </div>
                <div class="rf-group">
                    <label class="rf-label" for="gl_sub">Sub Judul</label>
                    <select class="rf-input" id="gl_sub" name="subjudul_id"></select>
                </div>
            </div>
            <div id="gdBaris"></div>
            <button type="button" class="gd-tambah-baris" id="gdTambahBaris"><i class="ti ti-plus"></i> Tambah baris link</button>
            <div class="d-flex">
                <button type="submit"><i class="ti ti-device-floppy"></i> Simpan</button>
                <button type="button" class="btn-back" data-tutup>Batal</button>
            </div>
        </form>
    </div>
</div>

<form method="POST" id="gdHapus" class="hidden">@csrf</form>

</div>
<script>window.GDOC_DATA = {!! json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) !!};</script>
<script src="{{ asset('js/link-gdoc.js') }}?v={{ filemtime(public_path('js/link-gdoc.js')) }}" defer></script>
@endsection
