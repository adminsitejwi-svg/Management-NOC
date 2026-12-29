{{-- Satu halaman Wiki JWI. Isinya dari resources/views/wiki/*.php lewat wk_view(). --}}
@extends('wiki.kerangka')

@section('judul', $judul)

@push('kepala')
    <script src="{{ asset('js/wiki-isi.js') }}?v={{ filemtime(public_path('js/wiki-isi.js')) }}" defer></script>
@endpush

@section('isi')
<div class="portal-isi">{!! $isi !!}</div>
@endsection
