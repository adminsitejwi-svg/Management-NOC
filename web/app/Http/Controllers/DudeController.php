<?php

namespace App\Http\Controllers;

use App\Services\Dude\Server;
use App\Services\Dude\Simpanan;
use App\Services\Dude\Toko;
use App\Services\Pemantauan\Waktu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Halaman The Dude per map: jumlah yang down dan lama downtime-nya, hanya melihat. Datanya disalin dude:pantau. */
class DudeController extends Controller
{
    /** Rentang grafik mengikuti cara The Dude menyimpan nilai: tabel dan lamanya (detik). */
    private const RENTANG = [
        'jam' => ['chart_values_raw', 3600],
        'hari' => ['chart_values_10min', 86400],
        'minggu' => ['chart_values_2hour', 604800],
        'bulan' => ['chart_values_2hour', 2592000],
        'tahun' => ['chart_values_1day', 31536000],
    ];

    public function index(): View
    {
        Simpanan::bangunkan();

        return view('dude', ['server' => config('dude.user').'@'.config('dude.host'), 'diatur' => Server::diatur()]);
    }

    /** Hanya mengirim bagian yang versinya berbeda dari yang sudah dipegang browser. */
    public function data(Request $request): Response
    {
        Simpanan::bangunkan();
        $info = Simpanan::data('info.json');
        // File JSON disisipkan apa adanya, tidak diurai lalu disusun ulang.
        $isi = ['"info":'.Simpanan::json(['sekarang' => time()] + $info)];
        foreach (['struktur', 'status', 'log'] as $bagian) {
            if (isset($info[$bagian]) && $info[$bagian] !== $request->query($bagian) && ($file = Simpanan::isi($bagian.'.json')) !== null) {
                $isi[] = '"'.$bagian.'":'.$file;
            }
        }

        return response('{'.implode(',', $isi).'}', 200, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']);
    }

    /** Persen toko up dan down di dashboard. Dihitung ulang hanya kalau versinya berbeda dari yang dipegang browser. */
    public function toko(Request $request): JsonResponse
    {
        Simpanan::bangunkan();
        $info = Simpanan::data('info.json');
        $isi = ['sekarang' => time(), 'dibaca' => $info['dibaca'] ?? 0, 'versi' => ($info['struktur'] ?? '').($info['status'] ?? '')];
        if ($isi['versi'] !== '' && $isi['versi'] !== $request->query('versi')) {
            $isi += Toko::hitung(Simpanan::data('struktur.json'), Simpanan::data('status.json'));
        }

        return response()->json($isi)->header('Cache-Control', 'no-store');
    }

    public function gangguan(Request $request): JsonResponse|StreamedResponse
    {
        $r = $request->validate([
            'mulai' => 'nullable|integer|min:0', 'banyak' => 'nullable|integer|between:1,500', 'status' => 'nullable|in:0,1', 'perangkat' => 'nullable|integer',
            'layanan' => 'nullable|integer', 'cari' => 'nullable|string|max:100', 'urut' => 'nullable|string|max:20', 'naik' => 'nullable|boolean', 'csv' => 'nullable|boolean',
        ]);
        $s = ($r['cari'] ?? '') !== '' || ($r['csv'] ?? false) ? Simpanan::data('struktur.json') : [];
        $perangkat = null;
        if (isset($r['perangkat'])) {
            $perangkat = [(int) $r['perangkat']];
        } elseif (($r['cari'] ?? '') !== '') {
            $cari = mb_strtolower($r['cari']);
            $perangkat = array_keys(array_filter($s['device'] ?? [], fn ($d) => str_contains(mb_strtolower(($d['n'] ?? '').' '.implode(' ', $d['ip'] ?? [])), $cari)));
        }
        $saring = ['status' => $r['status'] ?? null, 'layanan' => $r['layanan'] ?? null, 'perangkat' => $perangkat, 'urut' => $r['urut'] ?? 'waktu', 'naik' => (bool) ($r['naik'] ?? false)];

        if (! ($r['csv'] ?? false)) {
            [$jumlah, $baris] = Simpanan::cariGangguan($saring, (int) ($r['mulai'] ?? 0), (int) ($r['banyak'] ?? 200));

            return response()->json(['jumlah' => $jumlah, 'baris' => $baris]);
        }

        return response()->streamDownload(function () use ($saring, $s) {
            $keluar = fopen('php://output', 'w');
            fwrite($keluar, "\xEF\xBB\xBF");
            fputcsv($keluar, ['Status', 'Time', 'Duration (s)', 'Device', 'Service', 'Map'], escape: '');
            // Awalan ' mencegah Excel menjalankan nama yang diawali tanda rumus.
            $aman = fn (string $t) => preg_match('/^[=+\-@\t]/', $t) ? "'".$t : $t;
            foreach (Simpanan::cariGangguan($saring, 0, 500_000)[1] as [$waktu, $lama, $status, $device, $layanan, $peta]) {
                fputcsv($keluar, [$status ? 'active' : 'resolved', Waktu::format('Y-m-d H:i:s', $waktu), $lama, $aman($s['device'][$device]['n'] ?? '(unknown)'),
                    $aman($s['probe'][$s['layanan'][$layanan][1] ?? 0][0] ?? '(unknown)'), $aman($s['peta'][$peta]['n'] ?? '')], escape: '');
            }
        }, 'dude-outages-'.Waktu::format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Grafik layanan, dibaca langsung dari server The Dude karena isinya jutaan baris. */
    public function riwayat(int $layanan, string $rentang): JsonResponse
    {
        $sumber = Simpanan::data('sumber.json')[$layanan] ?? null;
        abort_if($sumber === null || ! isset(self::RENTANG[$rentang]), 404);
        [$tabel, $lama] = self::RENTANG[$rentang];

        try {
            $titik = Cache::remember("dude.riwayat.{$sumber}.{$rentang}", 20, function () use ($sumber, $tabel, $lama) {
                $server = new Server(config('dude'));
                $server->login();
                $server->info();
                // Kunci = id sumber << 32 | waktu.
                $awal = $sumber << 32;
                $hasil = [];
                foreach ($server->basisdata()->baris($tabel, [[$awal | (time() - $lama), $awal | 0xFFFFFFFF]]) as [$kunci, $kolom]) {
                    $hasil[] = [$kunci & 0xFFFFFFFF, $kolom[1] === null ? null : (float) $kolom[1]];
                }

                return $hasil;
            });
        } catch (Throwable $e) {
            report($e);

            return response()->json(['galat' => __('Grafik belum bisa diambil dari server The Dude. Coba lagi.')], 502);
        }

        return response()->json(['titik' => $titik, 'dari' => time() - $lama, 'sampai' => time()]);
    }

    public function ikon(string $nama): BinaryFileResponse
    {
        $file = Simpanan::folder('ikon-'.$nama);
        abort_unless(is_file($file), 404);

        // SVG dari luar hanya boleh tampil sebagai gambar, tidak menjalankan apa pun.
        return response()->file($file, [
            'Content-Type' => str_ends_with(strtolower($nama), '.svg') ? 'image/svg+xml' : (mime_content_type($file) ?: 'application/octet-stream'),
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
