{{-- Isi satu baris sub menu, tanpa ikon. Boleh berisi sub menu lagi. --}}
@isset($menu['anak'])
    <details @if ($menu['buka']) open @endif>
        <summary title="{{ __($menu['nama']) }}">
            <span class="menu-nama">{{ __($menu['nama']) }}</span>
            <x-ikon nama="bawah" class="menu-panah" />
        </summary>
        <ul class="menu-anak">
            @foreach ($menu['anak'] as $anak)
                <li>@include('kerangka.sub-menu', ['menu' => $anak])</li>
            @endforeach
        </ul>
    </details>
@else
    <a href="{{ $menu['url'] }}" @if ($menu['aktif']) aria-current="page" @endif>
        @isset($menu['logo'])<img src="{{ asset($menu['logo']) }}" alt="">@endisset
        <span class="menu-nama">{{ __($menu['nama']) }}</span>
        @if (! ($menu['jadi'] ?? false))<span class="menu-baru menu-segera">{{ __('Coming soon') }}</span>@endif
    </a>
@endisset
