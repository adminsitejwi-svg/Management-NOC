<?php

namespace App\Http\Controllers;

use App\Services\Pemantauan\Judul;
use App\Services\Pemantauan\Olt;
use App\Services\Pemantauan\OltGpon;
use App\Services\Pemantauan\OltSsh;
use App\Services\Pemantauan\Perangkat;
use App\Services\Pemantauan\Waktu;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

/** Halaman NetMon ZTE: ONU & redaman OLT ZTE, dibaca lewat SSH (perintah show saja, tidak mengubah OLT). */
class PemantauanZteController extends Controller
{
    /** Semua alamatnya tertutup selama NETMON_ZTE_AKTIF mati. */
    public function callAction(string $method, array $parameters): mixed
    {
        abort_unless(config('pemantauan.zte'), 404);

        return $this->{$method}(...array_values($parameters));
    }

    /** ?id = device OLT yang dibuka. */
    public function index(Request $request): View
    {
        $semua = Olt::semua();
        $d = collect($semua)->firstWhere('id', $request->integer('id')) ?? $semua[0] ?? null;
        $akun = $d ? Olt::akun((int) $d['id']) : null;

        return view('pemantauan.zte', [
            'semua' => $semua,
            'd' => $d,
            'pt' => isset(Judul::PT[$d['pt'] ?? '']) ? $d['pt'] : array_key_first(Judul::PT),
            'akun' => $akun ? ['user' => $akun['ssh_user'], 'host' => (string) $akun['ssh_host'], 'port' => (int) $akun['ssh_port'], 'pon' => $akun['pon_default']] : null,
            'pon' => $d ? Olt::ringkasPon((int) $d['id']) : [],
        ]);
    }

    /** Simpan akun SSH setelah dicoba login. Password tidak pernah dikirim balik ke halaman. */
    public function akun(Request $request, int $device): JsonResponse
    {
        $d = $this->olt($device);
        $isi = $request->validate([
            'ssh_user' => ['required', 'string', 'max:100', 'regex:/^[^\s@\x00-\x1f]+$/'],
            'ssh_password' => ['nullable', 'string', 'max:100'],
            'ssh_host' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9.:\-]+$/'],
            'ssh_port' => ['required', 'integer', 'between:1,65535'],
        ], ['regex' => __(':attribute tidak valid.')], ['ssh_user' => 'Username SSH', 'ssh_password' => 'Password SSH', 'ssh_host' => 'Host', 'ssh_port' => 'Port']);

        set_time_limit(90);
        try {
            Olt::simpanAkun($d, $isi['ssh_user'], (string) ($isi['ssh_password'] ?? ''), (string) ($isi['ssh_host'] ?? ''), (int) $isi['ssh_port']);
        } catch (Throwable $e) {
            return $this->gagal($e->getMessage());
        }
        DB::table('d_olt_sync')->where('device_id', $device)->update(['mulai' => null, 'selesai' => null, 'pesan' => null]);
        Olt::bangunkan();
        $request->session()->flash('sukses', __('Akun SSH OLT tersimpan.'));

        return response()->json(['ok' => true]);
    }

    /** Daftar PON; dipanggil berkala selama sinkron pertama belum menghasilkan data. */
    public function pon(int $device): JsonResponse
    {
        $this->olt($device);
        Olt::bangunkan();
        $sync = DB::table('d_olt_sync')->where('device_id', $device)->first();

        return response()->json(['ok' => true, 'pon' => Olt::ringkasPon($device), 'galat' => $sync?->selesai && ! $sync->ok ? __((string) $sync->pesan) : null]);
    }

    /**
     * ONU satu PON. mode: db = data tersimpan saja (halaman dibuka); auto = data tersimpan bila masih baru, selain itu baca OLT;
     * live = selalu baca OLT (tombol Refresh dari OLT).
     */
    public function onu(Request $request, int $device): JsonResponse
    {
        $d = $this->olt($device);
        $pon = (string) $request->query('pon');
        abort_unless(OltGpon::portValid($pon), 422, __('PON tidak valid.'));
        $mode = $request->query('mode');

        if ($mode !== 'live') {
            $waktu = Olt::waktuPon($device, $pon);
            $baru = $waktu !== null && Waktu::detik($waktu) >= time() - Olt::INTERVAL_MENIT * 60 - 120;
            if ($mode === 'db' || $baru) {
                if (! $baru) {
                    Olt::bangunkan();
                }

                return $this->jawab($device, $pon, 'db', $waktu, Olt::isiPon($device, $pon, Olt::NAMA_MENIT * 2));
            }
        }

        return $this->lewatSsh($d, function (OltSsh $ssh) use ($device, $pon) {
            $mentah = $ssh->jalankan([OltGpon::cmdRxPower($pon)], 45.0)[0] ?? '';
            $bacaan = OltGpon::parseRxPower($mentah);
            Olt::simpanRx($device, $pon, $bacaan, false);

            // Dibaca atas permintaan pengguna: nama yang lebih tua dari 5 menit ikut diperbarui.
            return $this->jawab($device, $pon, 'live', Waktu::format('Y-m-d H:i:s'), $bacaan ? Olt::isiPon($device, $pon, 5) : [], $mentah);
        });
    }

    private function jawab(int $device, string $pon, string $sumber, ?string $waktu, array $baris, ?string $mentah = null): JsonResponse
    {
        if ($baris) {
            DB::table('d_olt_ssh')->where('device_id', $device)->update(['pon_default' => $pon]);
        }

        return response()->json(['ok' => true, 'pon' => $pon, 'sumber' => $sumber, 'waktu' => $waktu ? Waktu::detik($waktu) : null, 'baris' => $baris, 'mentah' => $mentah]);
    }

    /** Nama pelanggan beberapa ONU sekaligus; dipanggil tabel di belakang layar. */
    public function nama(Request $request, int $device): JsonResponse
    {
        $d = $this->olt($device);
        $onu = array_values(array_unique(array_filter((array) $request->input('onu'), is_string(...))));
        abort_unless($onu && count($onu) <= 64 && array_filter($onu, OltGpon::onuValid(...)) === $onu, 422, __('Daftar ONU tidak valid.'));

        return $this->lewatSsh($d, function (OltSsh $ssh) use ($device, $onu) {
            $nama = Olt::bacaNama($ssh, $onu, 45.0);
            Olt::simpanNama($device, $nama);

            return response()->json(['ok' => true, 'nama' => (object) array_map(fn ($n) => $n['nama'], $nama)]);
        });
    }

    /** Info modem, redaman naik/turun, dan IP management satu ONU, langsung dari OLT. */
    public function detail(Request $request, int $device): JsonResponse
    {
        $d = $this->olt($device);
        $onu = $this->nomorOnu($request);

        return $this->lewatSsh($d, function (OltSsh $ssh) use ($onu) {
            $teks = $ssh->jalankan([OltGpon::cmdDetail($onu), OltGpon::cmdAttenuation($onu), OltGpon::cmdIpHost($onu)], 45.0) + ['', '', ''];
            $ip = OltGpon::parseIpHost($teks[2]);

            return response()->json([
                'ok' => true, 'detail' => (object) OltGpon::parseDetail($teks[0]), 'redaman' => OltGpon::parseAttenuation($teks[1]),
                'ip' => (object) $ip, 'acs' => OltGpon::ipHostTerkoneksi($ip),
            ]);
        });
    }

    public function riwayat(Request $request, int $device): JsonResponse
    {
        $this->olt($device);
        $rentang = Olt::RENTANG[(string) $request->query('rentang')] ?? Olt::RENTANG['24h'];

        return response()->json(['ok' => true] + Olt::riwayat($device, $this->nomorOnu($request), $rentang[1]));
    }

    /** Grafik 5 Menit: satu sesi SSH sekitar 15 detik, dibaca tiap 2 detik, tidak disimpan. Halaman memanggilnya lagi selama grafiknya terbuka. */
    public function live(Request $request, int $device): JsonResponse
    {
        $d = $this->olt($device);
        $onu = $this->nomorOnu($request);

        return $this->lewatSsh($d, function (OltSsh $ssh) use ($onu) {
            $titik = [];
            $selesai = microtime(true) + 15;
            do {
                $awal = microtime(true);
                $r = OltGpon::parseAttenuation($ssh->jalankan([OltGpon::cmdAttenuation($onu)], 10.0)[0] ?? '');
                $titik[] = [(int) $awal, $r['down']['onu_rx'] ?? null, $r['up']['olt_rx'] ?? null];
                if (app()->runningUnitTests()) {
                    break;
                }
                usleep((int) max(0, ($awal + 2 - microtime(true)) * 1e6));
            } while (microtime(true) < $selesai);

            return response()->json(['ok' => true, 'titik' => $titik]);
        });
    }

    // ================= PEMBANTU =================

    private function olt(int $id): array
    {
        $d = Perangkat::cari($id);
        abort_unless($d && Olt::olt($d), 404);

        return $d;
    }

    private function nomorOnu(Request $request): string
    {
        $onu = (string) $request->query('onu');
        abort_unless(OltGpon::onuValid($onu), 422, __('Nomor ONU tidak valid.'));

        return $onu;
    }

    private function gagal(string $pesan): JsonResponse
    {
        return response()->json(['ok' => false, 'pesan' => $pesan]);
    }

    private function lewatSsh(array $d, Closure $kerja): JsonResponse
    {
        $akun = Olt::akun((int) $d['id']);
        if (! $akun) {
            return $this->gagal(__('Akun SSH OLT belum diatur.'));
        }
        set_time_limit(120);
        $ssh = null;
        try {
            $ssh = Olt::masuk($d, $akun);

            return $kerja($ssh);
        } catch (Throwable $e) {
            report($e);

            return $this->gagal($e->getMessage());
        } finally {
            $ssh?->tutup();
        }
    }
}
