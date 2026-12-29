<?php

namespace App\Http\Controllers;

use App\Models\BarisInsiden;
use App\Models\LaporanInsiden;
use App\Services\ContohDashboard;
use App\Services\Dude\Server;
use App\Services\Pemantauan\Perangkat;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** Banyaknya catatan Aktivitas insiden per status insiden, supaya setiap pilihan status ada isinya. */
    private const AKTIVITAS = 10;

    public function __invoke(Request $request, ContohDashboard $contoh): View
    {
        $data = $contoh->data();
        array_walk_recursive($data, function (&$nilai) {
            // Kata huruf kecil semua adalah kode (ikon, status), bukan tulisan.
            $nilai = is_string($nilai) && ! ctype_lower(str_replace('-', '', $nilai)) ? __($nilai) : $nilai;
        });

        // Dari Manajemen Insiden; null = akun ini tidak diberi akses ke halamannya.
        $boleh = $request->user()->bisaMembuka(['slug' => 'manajemen-insiden']);
        $data['insiden'] = $boleh ? LaporanInsiden::where('status', '!=', LaporanInsiden::SELESAI)->count() : null;
        $data['aktivitas'] = $boleh ? $this->aktivitas() : null;

        // Analisis Trafik memakai data asli; null = akun ini tidak diberi akses ke halamannya.
        $device = $request->user()->bisaMembuka(['slug' => 'analisis-trafik']) ? Perangkat::semua() : null;

        return view('dashboard', $data + ['device' => $device, 'dude' => $request->user()->bisaMembuka(['slug' => 'the-dude']) ? Server::diatur() : null]);
    }

    /** @return Collection<int, BarisInsiden> kronologi terbaru dari Manajemen Insiden */
    private function aktivitas(): Collection
    {
        return collect(LaporanInsiden::STATUS)
            ->flatMap(fn (string $status) => BarisInsiden::with('laporan')->whereRelation('laporan', 'status', $status)
                ->latest('waktu')->latest('id')->limit(self::AKTIVITAS)->get())
            ->sortByDesc(fn (BarisInsiden $b) => [$b->waktu, $b->id])->values();
    }
}
