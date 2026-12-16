<aside class="sidebar" id="sidebar">
    <div class="sidebar-kepala">
        <a class="merek" href="{{ route('dashboard') }}" aria-label="Speednet NOC, Dashboard">
            <img src="{{ asset('img/speednet.png') }}" width="720" height="138" alt="">
        </a>
        <button type="button" class="tutup-menu" id="tutup-menu" aria-label="{{ __('Tutup menu') }}"><x-ikon nama="lipat" /></button>
    </div>
    <nav aria-label="{{ __('Menu utama') }}">
        @foreach ($bagianMenu as $judul => $daftar)
            <section class="menu-bagian">
                <h2>{{ __($judul) }}</h2>
                <ul>
                    @foreach ($daftar as $menu)
                        <li>@include('kerangka.menu')</li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </nav>
</aside>
<button type="button" class="pegangan" id="pegangan" aria-controls="sidebar" data-ciutkan="{{ __('Ciutkan') }}" data-lebarkan="{{ __('Lebarkan') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 4 8 12 8 20"/></svg><span></span></button>
{{-- Sub menu yang muncul di samping sidebar ikon; isinya disalin oleh js/kerangka.js. --}}
<div class="menu-lepas" id="menu-lepas" hidden></div>
<div class="tirai" id="tirai"></div>
