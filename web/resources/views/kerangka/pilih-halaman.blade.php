{{-- Daftar centang halaman per bagian menu, dipakai dialog role dan dialog akun di hak-akses.blade.php. --}}
<div class="pilih-halaman">
    @foreach ($pilihan as $bagian => $daftar)
        <fieldset>
            <legend class="tersembunyi">{{ __($bagian) }}</legend>
            <label class="pilih-bagian"><input type="checkbox" data-semua><span>{{ __($bagian) }}</span><small>0/{{ count($daftar) }}</small></label>
            <div>
                @foreach ($daftar as $slug => $nama)
                    <label><input type="checkbox" name="halaman[]" value="{{ $slug }}"><span>{{ $nama }}</span></label>
                @endforeach
            </div>
        </fieldset>
    @endforeach
</div>
