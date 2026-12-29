{{-- Navbar vendor (gayanya sama dengan navbar PT di Device Monitoring): Data Pelanggan dan Downtime Corporate.
     $rute, $daftarVendor, $vendor = yang sedang dibuka ('' = semua), $semua = nama tautan untuk semua vendor (boleh tidak ada), $bawa = isian alamat lain yang ikut terbawa. --}}
<nav class="nav-halaman nav-vendor" aria-label="{{ __('Vendor') }}">
    @foreach ((isset($semua) ? ['' => $semua] : []) + $daftarVendor->mapWithKeys(fn ($v) => [$v => $v])->all() as $v => $nama)
        <a href="{{ route($rute, array_filter(['vendor' => (string) $v] + ($bawa ?? []), filled(...))) }}" @if ((string) $v === $vendor) aria-current="page" @endif>{{ $nama }}</a>
    @endforeach
</nav>
