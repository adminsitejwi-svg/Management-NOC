<?php

namespace App\Http\Controllers;

use App\Services\Pemantauan\Layar;
use App\Services\Pemantauan\Nms;
use App\Services\Pemantauan\PerDetik;
use App\Services\Pemantauan\Perangkat;
use App\Services\Pemantauan\Trafik;
use App\Services\Pemantauan\Waktu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Analisis Trafik: Traffic Monitoring (traffic RX/TX tiap interface satu device), NMS Management (live monitoring semua device), dan Screen (banyak grafik dalam satu layar). */
class TrafikController extends Controller
{
    /** ?device=ID&interface=ID; id-nya sama dengan di portal, jadi tautan dari sana bisa dipakai di sini. */
    public function index(Request $request): View
    {
        return view('trafik', $this->pilihan($request));
    }

    /** NMS Management, hanya Live Monitoring. Alamatnya sama: ?device=ID&interface=ID. */
    public function nms(Request $request): View
    {
        return view('trafik.nms', ['perangkat' => Nms::device()] + $this->pilihan($request, true));
    }

    /** Dipanggil berkala selama halaman NMS terbuka. Daftar interface hanya dikirim kalau versinya berubah. */
    public function nmsData(Request $request, int $device): JsonResponse
    {
        Perangkat::bangunkan();
        $d = $this->device($device);
        $versi = Trafik::versi($d);

        return response()->json(['perangkat' => Nms::device(), 'versi' => $versi]
            + ($versi === $request->query('versi') ? [] : ['baris' => Trafik::daftar($d, true)]));
    }

    /** Per detik: traffic satu interface + latency, packet loss, CPU & RAM device-nya. ?interface= boleh kosong. */
    public function nmsDetik(Request $request, int $device): JsonResponse
    {
        $d = $this->device($device);
        $i = Trafik::satu($request->integer('interface'));

        return response()->json($this->perDetik($request, $d, $i && (int) $i['device_id'] === $device ? $i : null, true));
    }

    /** Screen / Network Wallboard. Hanya daftar device yang ikut di halaman; interface-nya diambil per device. */
    public function layar(): View
    {
        return view('trafik.layar', ['device' => Layar::device(), 'maks' => Layar::MAKS]);
    }

    /** ?device=ID = isi pilihan interface; ?ids=1,2 = interface dari layout tersimpan. */
    public function layarInterface(Request $request): JsonResponse
    {
        $device = $request->integer('device');

        return response()->json($device > 0 ? Layar::antarmuka('device_id', [$device]) : Layar::antarmuka('id', $this->ids($request)),
            options: JSON_INVALID_UTF8_SUBSTITUTE); // nama interface dari perangkat bisa berisi karakter rusak
    }

    /** Dipanggil tiap 60 detik. Rentang per detik: statusnya saja, grafiknya dari layarDetik. */
    public function layarData(Request $request): JsonResponse
    {
        Perangkat::bangunkan();
        $rentang = (string) $request->query('rentang');
        $rentang = isset(Trafik::RENTANG[$rentang]) ? $rentang : '1h';

        return response()->json(['jam' => Waktu::format('d-m-Y H:i:s', time()),
            'grafik' => (object) Layar::grafik($this->ids($request), PerDetik::perDetik(Trafik::RENTANG[$rentang][1]) ? null : $rentang)]);
    }

    /** Per detik untuk semua grafik sekaligus: ?ids=1,2&sejak=ms,ms&lama=detik (lihat perDetik). */
    public function layarDetik(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $sejak = array_combine($ids, array_slice(array_pad(array_map(intval(...), explode(',', $request->string('sejak'))), count($ids), 0), 0, count($ids)));
        $baris = Layar::baris($ids);
        $x = $this->berulang($request, fn () => PerDetik::ambilBanyak($baris, $sejak), fn ($x) => count($x['pesan']) === count($baris));

        return response()->json(['sekarang' => $x['sekarang'], 'traffic' => (object) $x['traffic'], 'pesan' => (object) array_map(__(...), $x['pesan'])]);
    }

    /** @return list<int> */
    private function ids(Request $request): array
    {
        $ids = array_values(array_unique(array_filter(array_map(intval(...), explode(',', $request->string('ids'))), fn ($n) => $n > 0)));
        abort_if(! $ids || count($ids) > Layar::MAKS, 422);

        return $ids;
    }

    private function pilihan(Request $request, bool $admin = false): array
    {
        $semua = array_column(Perangkat::semua(), null, 'id');
        $interface = $request->integer('interface');
        $id = $request->integer('device');
        if (! isset($semua[$id]) && $interface > 0) {
            $id = (int) (Trafik::satu($interface)['device_id'] ?? 0);
        }
        $d = $semua[$id] ?? (reset($semua) ?: null);

        return [
            'semua' => $semua,
            'd' => $d,
            'versi' => $d ? Trafik::versi($d) : '',
            'baris' => $d ? Trafik::daftar($d, $admin) : [],
            'pilih' => $interface,
        ];
    }

    /** Dipanggil berkala selama halaman terbuka. ?versi= sama = tidak ada data baru. */
    public function data(Request $request, int $device): JsonResponse
    {
        Perangkat::bangunkan();
        $d = $this->device($device);
        $versi = Trafik::versi($d);

        return response()->json($versi === $request->query('versi') ? ['sama' => true] : ['versi' => $versi, 'baris' => Trafik::daftar($d)]);
    }

    /** Tombol "Poll Sekarang". */
    public function poll(int $device): JsonResponse
    {
        $d = $this->device($device);
        if (! Perangkat::bisaPoll($d)) {
            return response()->json(['ok' => false, 'pesan' => $d['snmp_enabled'] ? __('SNMP v3 belum didukung.') : __('SNMP device ini nonaktif.')]);
        } elseif (($d = Perangkat::poll($d))['status'] !== 'Up') {
            return response()->json(['ok' => false, 'pesan' => __('Device :nama tidak membalas SNMP: :pesan', ['nama' => $d['hostname'], 'pesan' => __((string) $d['last_error'])])]);
        }

        return response()->json(['ok' => true]);
    }

    /** &live=1 = grafik Live Traffic di NMS: slotnya lebih rapat. */
    public function grafik(Request $request, int $interface): JsonResponse
    {
        $i = Trafik::satu($interface) ?? abort(404);
        $rentang = (string) $request->query('rentang');

        return response()->json(Trafik::grafik($i, isset(Trafik::RENTANG[$rentang]) ? $rentang : '1h', $request->boolean('live') ? Nms::SLOT : null));
    }

    public function detik(Request $request, int $interface): JsonResponse
    {
        $i = Trafik::satu($interface) ?? abort(404);

        return response()->json($this->perDetik($request, $this->device((int) $i['device_id']), $i, false));
    }

    /** Titik per detik sesudah ?sejak=ms. */
    private function perDetik(Request $request, array $d, ?array $i, bool $metrik): array
    {
        $x = $this->berulang($request, fn () => PerDetik::ambil($d, $i, $metrik, max(0, $request->integer('sejak'))), fn ($x) => $x['pesan'] !== null);

        return ['pesan' => $x['pesan'] === null ? null : __($x['pesan'])] + ($metrik ? $x : ['sekarang' => $x['sekarang'], 'traffic' => $x['traffic']]);
    }

    /**
     * ?lama=detik = baca perangkat tiap detik selama itu lalu kirim sekaligus (lewat internet: satu permintaan per 10 detik, bukan per detik).
     * Berhenti lebih awal kalau $gagal: perangkatnya tidak membalas.
     */
    private function berulang(Request $request, callable $ambil, callable $gagal): array
    {
        $selesai = microtime(true) + max(0, min(10, $request->integer('lama')));
        while (true) {
            $mulai = microtime(true);
            $x = $ambil();
            if ($gagal($x) || $mulai + 1 >= $selesai) {
                return $x;
            }
            usleep((int) max(0, ($mulai + 1 - microtime(true)) * 1e6));
        }
    }

    private function device(int $id): array
    {
        return Perangkat::cari($id) ?? abort(404);
    }
}
