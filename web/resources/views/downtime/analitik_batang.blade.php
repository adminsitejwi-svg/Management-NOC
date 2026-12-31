{{-- Grafik batang mendatar. $g = hasil AnalitikGangguan::kelompok(), $judul. --}}
<h2>{{ $judul }}</h2>
<p class="redup">{{ $g['semua'] > count($g['baris']) ? __(':a teratas dari :n', ['a' => count($g['baris']), 'n' => $g['semua']]) : __($g['urut'] === 'menit' ? 'Total durasi, terlama dulu' : 'Jumlah gangguan, terbanyak dulu') }}</p>
<table class="batang">
    @foreach ($g['baris'] as $b)
        <tr>
            <td class="nama">{{ Str::limit($b['nama'], 90) }}</td>
            <td><i style="width: {{ max(1, round($b['persen'], 1)) }}%"></i></td>
            <td class="nilai">{{ $g['urut'] === 'menit' ? App\Models\DowntimePelanggan::lama($b['menit']) : $b['jumlah'] }}</td>
        </tr>
    @endforeach
</table>
