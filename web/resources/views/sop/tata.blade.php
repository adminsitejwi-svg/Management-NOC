{{-- Pilihan "Tata letak", sama dengan To-Do List; dijalankan js/sop.js. $tata: kunci => [nama, ikon]. --}}
<div class="tb-panel tb-warna" id="sop-panel-tata" role="dialog" aria-label="{{ __('Display') }}" hidden>
    <div class="tb-formulir">
        <strong>{{ __('Layout') }}</strong>
        <div class="tb-tata" style="grid-template-columns: repeat({{ count($tata) }}, 1fr)">
            @foreach ($tata as $n => [$nama, $gambarnya])<button type="button" data-pilih="{{ $n }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"><x-ikon :nama="$gambarnya" />{{ $nama }}</button>@endforeach
        </div>
    </div>
</div>
