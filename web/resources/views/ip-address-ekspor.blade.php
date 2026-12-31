{{-- Tombol Export satu tabel di Data IP Address --}}
<details class="ekspor rak-ekspor">
    <summary class="rak-polos"><x-ikon nama="unduh" /> <span>Export</span> <x-ikon nama="bawah" /></summary>
    <div>
        @foreach ($ekspor as $cara => [$ikon, $teks])
            <button type="button" data-ekspor="{{ $cara }}" data-tabel="{{ $tabel }}"><x-ikon :nama="$ikon" /> {{ $teks }}</button>
        @endforeach
    </div>
</details>
