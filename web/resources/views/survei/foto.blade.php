{{-- Foto tersimpan dan pemilih foto baru (js/survei.js), sama di semua Technical Support Report. --}}
@php
    $ketLama = (array) old('ket_lama');
    $buang = (array) old('hapus_foto');
@endphp
@if ($s?->lampiran)
    <p class="survei-catatan">{{ __('Foto tersimpan. Keterangannya tampil di bawah foto pada dokumen; centang "Hapus" untuk membuang fotonya saat disimpan.') }}</p>
    <div class="survei-foto">
        @foreach ($s->lampiran as $n => $l)
            @php $alamat = route($rute.'.foto', [$s, $l['file']]); @endphp
            <div>
                <a href="{{ $alamat }}" target="_blank" rel="noopener"><img src="{{ $alamat }}" alt="{{ __('Foto') }} {{ $n + 1 }}" loading="lazy"></a>
                <input name="ket_lama[{{ $l['file'] }}]" maxlength="255" value="{{ is_string($ketLama[$l['file']] ?? null) ? $ketLama[$l['file']] : $l['ket'] }}" placeholder="{{ __('Keterangan foto') }}" aria-label="{{ __('Keterangan foto') }} {{ $n + 1 }}">
                <label><span>{{ __('Foto') }} {{ $n + 1 }}</span> <input type="checkbox" name="hapus_foto[]" value="{{ $l['file'] }}" @checked(in_array($l['file'], $buang, true))> {{ __('Hapus') }}</label>
            </div>
        @endforeach
    </div>
@endif
<label class="survei-seret" id="seret">
    <x-ikon nama="gambar" />
    <b>{{ $ajakan }}</b>
    <span>{{ __('JPG, PNG, atau WEBP, maks. 5 MB per foto, total maks. :n foto. Isi keterangan di bawah tiap foto.', ['n' => $maks]) }}</span>
    <input type="file" name="lampiran[]" id="lampiran" accept="image/jpeg,image/png,image/webp" multiple
        data-maks="{{ $maks }}"
        data-kata="{{ json_encode(['jenis' => __('bukan foto JPG/PNG/WEBP'), 'besar' => __('lebih dari 5 MB'), 'banyak' => __('melebihi :n foto', ['n' => $maks]), 'total' => __('total foto sekali simpan maksimal 36 MB'), 'ditolak' => __('Foto tidak ditambahkan:'), 'ket' => __('Keterangan foto'), 'batal' => __('Batal')]) }}">
</label>
<p class="sla-galat" id="foto-galat" role="alert"></p>
@foreach (['lampiran', 'lampiran.*'] as $k)
    @error($k)<p class="sla-galat">{{ $message }}</p>@enderror
@endforeach
<div class="survei-foto" id="foto-baru"></div>
