{{-- Navbar vendor (gayanya sama dengan navbar PT di Device Monitoring) di halaman Downtime Corporate.
     $rute, $daftarVendor, $vendor = yang sedang dibuka ('' = semua), $bawa = isian alamat lain yang ikut terbawa. --}}
<nav class="nav-halaman nav-vendor" aria-label="{{ __('Vendor') }}">
    @foreach ($daftarVendor as $v)
        <a href="{{ route($rute, array_filter(['vendor' => $v] + ($bawa ?? []), filled(...))) }}" @if ($v === $vendor) aria-current="page" @endif>{{ $v }}</a>
    @endforeach
</nav>
