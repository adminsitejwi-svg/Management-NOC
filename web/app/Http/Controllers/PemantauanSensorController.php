<?php

namespace App\Http\Controllers;

use App\Services\Pemantauan\Judul;
use App\Services\Pemantauan\LaporanSensor;
use App\Services\Pemantauan\Perangkat;
use App\Services\Pemantauan\PerDetik;
use App\Services\Pemantauan\Sensor;
use App\Services\Pemantauan\SensorDetail;
use App\Services\Pemantauan\Waktu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Sensor satu device: ping, uptime, CPU, memory, dan semua interface. */
class PemantauanSensorController extends Controller
{
    /** Baris tabel sensor; tanpa nama kolom karena satu device bisa punya ribuan interface. */
    public function daftar(int $device): JsonResponse
    {
        return response()->json(['sensor' => array_map('array_values', Sensor::daftar($this->device($device)))]);
    }

    /** Grafik 24 jam untuk baris yang sedang tampil: ?if=1,2,3&sistem=1 */
    public function grafik(Request $request, int $device): JsonResponse
    {
        $interface = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $request->query('if'))))));

        $skala = Sensor::skala($device);

        return response()->json([
            'titik' => (object) Sensor::grafik($device, $interface, $request->boolean('sistem'), $skala),
            'lebar' => (int) ceil($skala[0] / $skala[1]),
        ]);
    }

    /** {sensor} = ping, uptime, cpu, memory, atau id interface. */
    public function detail(Request $request, int $device, string $sensor): View
    {
        $d = $this->device($device);
        $s = SensorDetail::buka($d, $sensor) ?? abort(404);
        $tab = ['overview' => 'Overview', 'live' => 'Live Data', '24h' => '24 hours', '30d' => '30 days', '365d' => '365 days', 'history' => 'History'];

        return view('pemantauan.sensor', [
            'd' => $d,
            'pt' => isset(Judul::PT[$d['pt']]) ? $d['pt'] : null,
            'sensor' => $sensor,
            'nama' => $s->nama(),
            'kanal' => $s->kanal(),
            'tab' => $tab,
            'history' => $this->pilihanHistory($request, $s),
            'aktif' => isset($tab[$request->query('tab')]) ? $request->query('tab') : 'overview',
            'kembali' => isset(Judul::PT[$d['pt']]) ? route('pemantauan.pt', ['pt' => $d['pt'], 'device' => $device]) : route('pemantauan.detail', $device),
        ]);
    }

    /**
     * ?rentang=live|24h|30d|365d, &kepala=1 = bagian atas halaman ikut dikirim.
     * Khusus live: &sejak=ms = hanya titik yang lebih baru, &lama=detik = baca perangkat tiap detik selama itu lalu
     * kirim sekaligus (lewat internet: satu permintaan per 10 detik, bukan per detik).
     */
    public function data(Request $request, int $device, string $sensor): JsonResponse
    {
        $s = SensorDetail::buka($this->device($device), $sensor) ?? abort(404);
        $rentang = (string) $request->query('rentang');
        $sejak = max(0, $request->integer('sejak'));

        $data = null;
        if (isset(SensorDetail::RENTANG[$rentang])) {
            $selesai = microtime(true) + min(10, $rentang === 'live' ? $request->integer('lama') : 0);
            while (true) {
                $mulai = microtime(true);
                $data = $s->data($rentang, $sejak);
                if ($mulai + 1 >= $selesai) {
                    break;
                }
                usleep((int) max(0, ($mulai + 1 - microtime(true)) * 1e6));
            }
        }

        return response()->json([
            'kini' => time() * 1000,
            'kepala' => $request->boolean('kepala') ? $s->kepala() : null,
            'data' => $data,
        ]);
    }

    /** Laporan history: ?periode=24h atau ?mulai=Y-m-d&akhir=Y-m-d. 5 & 10 menit membaca perangkat (&lama=detik). */
    public function history(Request $request, int $device, string $sensor): JsonResponse
    {
        $d = $this->device($device);
        $s = SensorDetail::buka($d, $sensor) ?? abort(404);
        $pesan = null;
        if (PerDetik::perDetik($this->rentang($request)[3])) {
            $selesai = microtime(true) + max(0, min(10, $request->integer('lama')));
            while (true) {
                $mulai = microtime(true);
                $pesan = $s->bacaPerDetik();
                if ($mulai + 1 >= $selesai) {
                    break;
                }
                usleep((int) max(0, ($mulai + 1 - microtime(true)) * 1e6));
            }
        }
        [$dari, $sampai, $label, $detik] = $this->rentang($request);

        return response()->json([
            'rentang' => $label,
            'pesan' => $pesan === null ? null : __($pesan),
            'laporan' => LaporanSensor::buat($d, $s, $dari, $sampai, $detik),
        ]);
    }

    /** Halaman cetak / simpan PDF laporan history; pilihannya sama dengan history(), ditambah &perusahaan=slug. */
    public function cetak(Request $request, int $device, string $sensor): View
    {
        $d = $this->device($device);
        $s = SensorDetail::buka($d, $sensor) ?? abort(404);
        $slug = (string) $request->query('perusahaan');
        if (! isset(LaporanSensor::PERUSAHAAN[$slug])) {
            $slug = isset(LaporanSensor::PERUSAHAAN[$d['pt']]) ? $d['pt'] : array_key_first(LaporanSensor::PERUSAHAAN);
        }
        [$perusahaan, $warna] = LaporanSensor::PERUSAHAAN[$slug];
        [$dari, $sampai, , $detik] = $this->rentang($request);

        return view('pemantauan.cetak', [
            'device' => $d,
            'sensor' => $s->nama(),
            'laporan' => LaporanSensor::buat($d, $s, $dari, $sampai, $detik),
            'slug' => $slug,
            'perusahaan' => $perusahaan,
            'warna' => $warna,
            'dibuat' => Waktu::format('d-m-Y H:i:s'),
            'oleh' => $request->user()->name,
        ]);
    }

    private function rentang(Request $request): array
    {
        return LaporanSensor::rentang((string) $request->query('periode'), (string) $request->query('mulai'), (string) $request->query('akhir'));
    }

    /** Pilihan awal tab History dari alamat halaman. */
    private function pilihanHistory(Request $request, SensorDetail $sensor): array
    {
        $periode = (string) $request->query('periode');
        $tanggal = fn (string $k) => preg_match('/^\d{4}-\d\d-\d\d$/', (string) $request->query($k)) ? $request->query($k) : '';

        return [
            'periode' => isset(LaporanSensor::PERIODE[$periode]) ? $periode : '24h',
            'mulai' => $tanggal('mulai'),
            'akhir' => $tanggal('akhir'),
            'custom' => $tanggal('mulai') !== '' && $tanggal('akhir') !== '',
            'batas' => [Waktu::format('Y-m-d', time() - LaporanSensor::PALING_LAMA * 86400), Waktu::format('Y-m-d')],
            'rinci' => $sensor->hariRinci(),
        ];
    }

    private function device(int $id): array
    {
        return Perangkat::cari($id) ?? abort(404);
    }
}
