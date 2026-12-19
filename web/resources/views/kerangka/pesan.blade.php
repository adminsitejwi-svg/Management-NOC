{{-- Pesan berhasil/gagal di atas halaman (js/pesan.js). Kirim dari controller dengan ->with('sukses', ...) atau ->with('gagal', ...).
     Isian form yang salah ikut tampil di sini, selain di bawah isiannya. --}}
@php
    $salah = collect($errors->getBags())->flatMap(fn ($b) => $b->all())->first();
    $daftar = array_filter(['sukses' => session('sukses'), 'info' => session('info'), 'gagal' => session('gagal') ?? $galatKirim ?? $salah]);
@endphp
@if ($daftar)
    <div popover="manual" id="pesan-atas" class="pesan-atas">
        @foreach ($daftar as $jenis => $teks)
            <div class="pesan-kotak pesan-{{ $jenis }}" role="{{ $jenis === 'gagal' ? 'alert' : 'status' }}">
                <x-ikon :nama="['sukses' => 'centang', 'info' => 'info', 'gagal' => 'segitiga'][$jenis]" />
                <p><strong>{{ ['sukses' => __('Berhasil'), 'info' => __('Info'), 'gagal' => __('Gagal')][$jenis] }}</strong>{{ $teks }}</p>
                <button type="button" aria-label="{{ __('Tutup pesan') }}"><x-ikon nama="silang" /></button>
                <i></i>
            </div>
        @endforeach
    </div>
@endif
