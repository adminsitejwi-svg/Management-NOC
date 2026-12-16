{{-- Satu baris menu. Menu beranak bisa dibuka-tutup. --}}
@isset($menu['anak'])
    <details @if (collect($menu['anak'])->contains('aktif', true)) open @endif>
        <summary title="{{ __($menu['nama']) }}">
            <x-ikon :nama="$menu['ikon']" />
            <span class="menu-nama">{{ __($menu['nama']) }}</span>
            @if ($menu['baru'] ?? false)<span class="menu-baru">{{ __('New') }}</span>@elseif (! ($menu['jadi'] ?? false))<span class="menu-baru menu-segera">{{ __('Coming soon') }}</span>@endif
            <x-ikon nama="bawah" class="menu-panah" />
        </summary>
        <ul class="menu-anak">
            @foreach ($menu['anak'] as $anak)
                <li><a href="{{ $anak['url'] }}" @if ($anak['aktif']) aria-current="page" @endif>
                    @isset($anak['logo'])<img src="{{ asset($anak['logo']) }}" alt="">@endisset
                    <span class="menu-nama">{{ __($anak['nama']) }}</span>
                    @if (! ($anak['jadi'] ?? false))<span class="menu-baru menu-segera">{{ __('Coming soon') }}</span>@endif
                </a></li>
            @endforeach
        </ul>
    </details>
@else
    <a href="{{ $menu['url'] }}" @class(['menu-polos' => $menu['polos'] ?? false]) title="{{ __($menu['nama']) }}" @if ($menu['aktif']) aria-current="page" @endif>
        <x-ikon :nama="$menu['ikon']" />
        <span class="menu-nama">{{ __($menu['nama']) }}</span>
        @if ($menu['baru'] ?? false)<span class="menu-baru">{{ __('New') }}</span>@elseif (! ($menu['jadi'] ?? false))<span class="menu-baru menu-segera">{{ __('Coming soon') }}</span>@endif
    </a>
@endisset
