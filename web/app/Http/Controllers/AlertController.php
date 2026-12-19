<?php

namespace App\Http\Controllers;

use App\Services\Pemantauan\Alert;
use App\Services\Pemantauan\Perangkat;
use App\Services\Pemantauan\Waktu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Analisis Trafik > Alert (Alert Center) dan isi lonceng di navbar. */
class AlertController extends Controller
{
    private const PER = [10, 25, 50, 100];

    public function index(Request $request): View
    {
        $f = $this->saringan($request);
        $angka = fn (string $k) => max(1, (int) $this->teks($request, $k));
        $per = fn (string $k) => in_array($angka($k), self::PER, true) ? $angka($k) : 25;

        return view('trafik.alert', [
            'f' => $f,
            'pilihanPer' => self::PER,
            'ringkas' => Alert::ringkasan(),
            'alert' => Alert::daftar($f, $per('per'), $angka('hal')),
            'interface' => Alert::daftarInterface($per('per_if'), $angka('hal_if')),
        ]);
    }

    /** CSV dengan saringan yang sama. */
    public function ekspor(Request $request): StreamedResponse
    {
        $f = $this->saringan($request);
        // Sel yang diawali = + - @ bisa dijalankan Excel sebagai rumus.
        $aman = fn ($v) => is_string($v) && ! is_numeric($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;

        return response()->streamDownload(function () use ($f, $aman) {
            $b = fopen('php://output', 'w');
            fwrite($b, "\xEF\xBB\xBF"); // BOM supaya Excel membaca UTF-8
            $tulis = fn (array $isi) => fputcsv($b, array_map($aman, $isi), ',', '"', '');
            $tulis(['Alert ID', 'Alert Type', 'Severity', 'Title', 'Message', 'Hostname', 'IP Address', 'Interface', 'Metric Value', 'Threshold Value', 'Status',
                'First Seen', 'Last Seen', 'Acknowledged At', 'Acknowledged By', 'Resolved At']);
            foreach (Alert::semua($f) as $a) {
                $tulis([$a->id, $a->alert_type, $a->severity, $a->title, Alert::pesan($a), $a->hostname, $a->ip_address, $a->if_name, $a->metric_value, $a->threshold_value, $a->status,
                    $a->first_seen, $a->last_seen, $a->acknowledged_at, $a->acknowledged_by, $a->resolved_at]);
            }
            fclose($b);
        }, 'alert-history-'.Waktu::format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function akui(Request $request, int $alert): RedirectResponse
    {
        return Alert::akui($alert, $request->user()->name)
            ? back()->with('sukses', __('Alert berhasil di-acknowledge.'))
            : back()->with('gagal', __('Alert tidak ditemukan atau sudah diproses.'));
    }

    public function selesaikan(int $alert): RedirectResponse
    {
        return Alert::selesaikan($alert)
            ? back()->with('sukses', __('Alert berhasil di-resolve.'))
            : back()->with('gagal', __('Alert tidak ditemukan atau sudah selesai.'));
    }

    /** aktif=1 = Enable, aktif=0 = Exclude. */
    public function interface(Request $request, int $interface): RedirectResponse
    {
        $aktif = $request->boolean('aktif');
        $kembali = back()->withFragment('alert-interface');

        return Alert::aturInterface($interface, $aktif, $request->user()->name)
            ? $kembali->with('sukses', $aktif ? __('Alert interface berhasil diaktifkan.') : __('Interface dikecualikan dari alert.'))
            : $kembali->with('gagal', __('Interface tidak ditemukan.'));
    }

    /** Dipanggil berkala oleh js/lonceng.js dari halaman mana pun; sekaligus membangunkan polling kalau jendelanya tidak berjalan. */
    public function lonceng(Request $request): JsonResponse
    {
        Perangkat::bangunkan();

        return response()->json(Alert::lonceng($request->user()->id), options: JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function dibaca(Request $request): Response
    {
        Alert::tandaiDibaca($request->user()->id, $request->integer('sampai'));

        return response()->noContent();
    }

    private function teks(Request $request, string $k): string
    {
        $v = $request->query($k);

        return is_string($v) ? trim($v) : '';
    }

    /** Nilai yang tidak dikenal diganti bawaan. */
    private function saringan(Request $request): array
    {
        $pilih = fn (string $k, array $ada, string $bawaan) => isset($ada[$this->teks($request, $k)]) ? $this->teks($request, $k) : $bawaan;
        $tanggal = function (string $k) use ($request) {
            $v = $this->teks($request, $k);

            return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : '';
        };
        [$dari, $sampai] = [$tanggal('dari'), $tanggal('sampai')];

        return [
            'status' => $pilih('status', Alert::STATUS, 'active'),
            'severity' => $pilih('severity', Alert::SEVERITY, 'all'),
            'q' => mb_substr($this->teks($request, 'q'), 0, 100),
            'dari' => $dari,
            'sampai' => $dari !== '' && $sampai !== '' && $dari > $sampai ? '' : $sampai,
        ];
    }
}
