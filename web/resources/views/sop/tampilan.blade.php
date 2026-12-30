<button type="button" class="rak-polos" id="sop-tampilan" aria-haspopup="dialog" aria-expanded="false">
    @foreach ($tata as $n => [$nama, $gambarnya])<x-ikon :nama="$gambarnya" data-ikon="{{ $n }}" :hidden="! $loop->first" />@endforeach
    {{ __('Display') }}
</button>
