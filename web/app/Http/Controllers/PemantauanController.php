<?php

namespace App\Http\Controllers;

use App\Services\Pemantauan\Judul;
use App\Services\Pemantauan\Olt;
use App\Services\Pemantauan\Perangkat;
use App\Services\Pemantauan\SnmpKlien;
use App\Services\Pemantauan\Waktu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Halaman Network Monitoring: daftar device, halaman tiap PT, form, detail, dan polling SNMP. */
class PemantauanController extends Controller
{
    /** Menu Network Monitoring langsung membuka PT pertama. */
    public function index(): RedirectResponse
    {
        return redirect()->to($this->alamatDaftar(null, null));
    }

    /** Device & judul milik satu PT. $semua dipakai dialog "Pilih Device". */
    public function pt(string $pt): View
    {
        abort_unless(isset(Judul::PT[$pt]), 404);
        $pohon = Judul::semuaPohon();
        $semua = array_map(fn ($d) => $this->ringkas($d, $pohon), Perangkat::semua());

        return view('pemantauan.pt', [
            'pt' => $pt,
            'semua' => $semua,
            'device' => array_values(array_filter($semua, fn ($d) => $d['pt'] === $pt)),
            'judul' => array_values($pohon[$pt]),
        ]);
    }

    public function tambah(Request $request): View
    {
        $pt = isset(Judul::PT[$request->query('pt')]) ? $request->query('pt') : null;

        return $this->form(null, $pt, $pt ? $request->integer('judul') : 0, $request->query('asal') === 'zte');
    }

    public function ubah(int $device): View
    {
        $d = $this->device($device);

        return $this->form($d, $d['pt'], (int) $d['judul_id']);
    }

    /** $zte = dibuka dari NetMon ZTE: Vendor & Device Group sudah terisi, dan kembali ke sana setelah disimpan. */
    private function form(?array $d, ?string $pt, int $judul, bool $zte = false): View
    {
        $saran = fn (string $kolom) => DB::table(Perangkat::TABEL)->whereNotNull($kolom)->distinct()->orderBy($kolom)->pluck($kolom);

        return view('pemantauan.form', [
            'd' => $d,
            'zte' => $zte,
            'pt' => $pt,
            'judulId' => $judul,
            'kembali' => $zte ? route('pemantauan.zte') : $this->alamatDaftar($pt, $judul),
            'pohon' => array_map(array_values(...), Judul::semuaPohon()),
            'adaCommunity' => $d !== null && Perangkat::dekripsi($d['snmp_community']) !== '',
            'community' => array_map($this->samarkan(...), config('pemantauan.community')),
            'saran' => ['model' => $saran('model'), 'lokasi' => $saran('lokasi')],
        ]);
    }

    /** Simpan device baru ($device kosong) atau perubahannya, lalu langsung dihubungi lewat SNMP. */
    public function simpan(Request $request, ?int $device = null): RedirectResponse
    {
        $lama = $device ? $this->device($device) : null;
        $adaCommunity = $lama !== null && Perangkat::dekripsi($lama['snmp_community']) !== '';

        // Spasi ganda dirapikan; pilihan "Other" diganti isian manualnya.
        $request->merge(collect(['hostname', 'ip_address', 'model', 'lokasi', 'vendor_lain', 'device_group_lain'])
            ->mapWithKeys(fn ($k) => [$k => Str::squish((string) $request->input($k)) ?: null])->all());
        foreach (['vendor', 'device_group'] as $k) {
            if ($request->input($k) === 'Other') {
                $request->merge([$k => $request->input($k.'_lain')]);
            }
        }

        $data = $request->validate([
            'hostname' => ['required', 'string', 'max:150', Rule::unique(Perangkat::TABEL)->ignore($device)],
            'ip_address' => ['required', 'ip', Rule::unique(Perangkat::TABEL)->ignore($device)],
            'vendor' => ['required', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:150'],
            'device_group' => ['required', 'string', 'max:100'],
            'lokasi' => ['nullable', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
            'pt' => ['required', Rule::in(array_keys(Judul::PT))],
            'judul_id' => ['required', 'integer', Rule::exists(Judul::TABEL, 'id')->where('pt', $request->input('pt'))],
            'snmp_version' => ['required', Rule::in(array_keys(Perangkat::SNMP_VERSION))],
            'snmp_port' => ['required', 'integer', 'between:1,65535'],
            'polling_interval' => ['required', 'integer', 'between:'.Perangkat::INTERVAL_MIN.','.Perangkat::INTERVAL_MAX],
            'snmp_community' => ['nullable', 'string', 'max:100', Rule::requiredIf(
                ! $adaCommunity && $request->input('snmp_community_pilih') === 'manual' && $request->input('snmp_version') === 'v2c' && $request->boolean('snmp_enabled')
            )],
        ], [
            'hostname.unique' => __('Hostname ini sudah terdaftar.'),
            'ip_address.unique' => __('IP Address ini sudah terdaftar.'),
            'pt.*' => __('Pilih PT dulu'),
            'judul_id.*' => __('Pilih judul / sub judul untuk device ini.'),
        ], [
            'hostname' => 'Hostname', 'ip_address' => 'IP Address', 'vendor' => 'Vendor', 'device_group' => 'Device Group', 'model' => 'Model',
            'lokasi' => __('Lokasi'), 'deskripsi' => __('Deskripsi'), 'snmp_port' => 'SNMP Port', 'polling_interval' => 'Polling Interval', 'snmp_community' => 'SNMP Community',
        ]);

        $catatan = '';
        $community = (string) ($data['snmp_community'] ?? '');
        $pilih = (string) $request->input('snmp_community_pilih');
        $aktif = $request->boolean('snmp_enabled') && $data['snmp_version'] === 'v2c';
        if ($pilih === 'otomatis') {
            $urutan = $aktif ? Perangkat::cariCommunity($data['ip_address'], (int) $data['snmp_port'])['urutan'] : null;
            $catatan = match (true) {
                ! $aktif => '',
                $urutan === null => ' '.__('Belum ada community yang dibalas perangkat.'),
                default => ' '.__('Community terdeteksi.'),
            };
            $community = config('pemantauan.community')[$urutan ?? 0] ?? '';
        } elseif (preg_match('/^preset-(\d+)$/', $pilih, $m)) {
            $community = config('pemantauan.community')[(int) $m[1]] ?? '';
        } elseif ($pilih !== 'manual') {
            $community = '';
        }

        $sekarang = Waktu::format('Y-m-d H:i:s');
        unset($data['snmp_community']);
        $data = [
            ...$data,
            'model' => $data['model'] ?? null,
            'lokasi' => $data['lokasi'] ?? null,
            'deskripsi' => $data['deskripsi'] ?? null,
            'snmp_enabled' => $request->boolean('snmp_enabled'),
            'monitoring_enabled' => $request->boolean('monitoring_enabled'),
            'updated_at' => $sekarang,
        ];
        if ($community !== '') {
            $data['snmp_community'] = Perangkat::enkripsi($community);
        }

        if ($lama) {
            // Sasaran SNMP berubah: status lamanya tidak berlaku lagi.
            $ganti = $community !== '' || $data['ip_address'] !== $lama['ip_address'] || (int) $data['snmp_port'] !== (int) $lama['snmp_port'] || $data['snmp_version'] !== $lama['snmp_version'];
            DB::table(Perangkat::TABEL)->where('id', $device)->update($data + ($ganti ? ['status' => 'Unknown'] : []));
        } else {
            $device = DB::table(Perangkat::TABEL)->insertGetId($data + ['status' => 'Unknown', 'created_at' => $sekarang]);
        }

        $d = Perangkat::cari($device);
        if (Perangkat::bisaPoll($d)) {
            $d = Perangkat::poll($d);
            $catatan .= ' '.($d['status'] === 'Up'
                ? __('Terhubung lewat SNMP (:n ms).', ['n' => $d['response_ms']])
                : __('Namun SNMP belum membalas: :pesan', ['pesan' => __((string) $d['last_error'])]));
        }

        $tujuan = $request->input('asal') === 'zte' && Olt::olt($d) ? route('pemantauan.zte', ['id' => $d['id']]) : $this->alamatDaftar($d['pt'], $d['judul_id']);

        return redirect()->to($tujuan)->with('sukses', __(
            $lama ? 'Device :nama berhasil diperbarui.' : 'Device :nama berhasil ditambahkan.', ['nama' => $d['hostname']]).$catatan);
    }

    public function hapus(int $device): RedirectResponse
    {
        $d = $this->device($device);
        Perangkat::hapus($device);

        return redirect()->to($this->alamatDaftar($d['pt'], $d['judul_id']))->with('sukses', __('Device :nama berhasil dihapus.', ['nama' => $d['hostname']]));
    }

    public function detail(int $device): View
    {
        $d = $this->device($device);

        return view('pemantauan.detail', [
            'd' => $d,
            'r' => $this->ringkas($d, Judul::semuaPohon()),
            'kembali' => $this->alamatDaftar($d['pt'], $d['judul_id']),
            'adaCommunity' => Perangkat::dekripsi($d['snmp_community']) !== '',
            'riwayat' => DB::table('d_device_monitoring_log')->where('device_id', $device)->orderByDesc('id')->limit(100)->get(),
        ]);
    }

    // ================= SNMP =================

    /** Status terbaru semua device; dipanggil berkala selama halaman terbuka. */
    public function status(): JsonResponse
    {
        Perangkat::bangunkan();

        return response()->json(['device' => array_map($this->ringkas(...), Perangkat::semua())]);
    }

    /** Baca satu device sekarang juga. */
    public function poll(int $device): JsonResponse
    {
        $d = $this->device($device);
        if (! Perangkat::bisaPoll($d)) {
            return response()->json(['ok' => false, 'pesan' => $d['snmp_enabled'] ? __('SNMP v3 belum didukung.') : __('SNMP device ini nonaktif.')]);
        }
        $d = Perangkat::poll($d);
        $ok = $d['status'] === 'Up';

        return response()->json([
            'ok' => $ok,
            'pesan' => $ok ? __('Device :nama terhubung lewat SNMP (:n ms).', ['nama' => $d['hostname'], 'n' => $d['response_ms']])
                : __('Device :nama tidak membalas SNMP: :pesan', ['nama' => $d['hostname'], 'pesan' => __((string) $d['last_error'])]),
            'device' => $this->ringkas($d),
        ]);
    }

    /** Tes koneksi dari form; tidak menyimpan apa pun dan tidak pernah mengirim balik isi community. */
    public function tes(Request $request): JsonResponse
    {
        $request->validate(['ip_address' => ['required', 'ip'], 'snmp_port' => ['required', 'integer', 'between:1,65535'], 'id' => ['nullable', 'integer']], [], ['ip_address' => 'IP Address', 'snmp_port' => 'SNMP Port']);
        $ip = $request->input('ip_address');
        $port = $request->integer('snmp_port');
        $pilih = (string) $request->input('snmp_community_pilih');
        $urutan = null;

        if ($pilih === 'otomatis') {
            ['urutan' => $urutan, 'hasil' => $hasil] = Perangkat::cariCommunity($ip, $port);
        } else {
            $community = match (true) {
                $pilih === 'tetap' => Perangkat::dekripsi(Perangkat::cari($request->integer('id'))['snmp_community'] ?? null),
                (bool) preg_match('/^preset-(\d+)$/', $pilih, $m) => config('pemantauan.community')[(int) $m[1]] ?? '',
                default => (string) $request->input('snmp_community'),
            };
            if ($community === '') {
                return response()->json(['ok' => false, 'pesan' => __('SNMP Community wajib diisi.')]);
            }
            $hasil = Perangkat::cekSnmp($ip, $port, $community);
        }
        if (! $hasil['ok']) {
            return response()->json(['ok' => false, 'pesan' => ($pilih === 'otomatis' ? __('Tidak ada community yang membalas.').' ' : '').__((string) $hasil['error'])]);
        }

        $teks = fn (string $k) => is_string($hasil['nilai'][$k] ?? null) && $hasil['nilai'][$k] !== '' ? mb_substr(mb_convert_encoding($hasil['nilai'][$k], 'UTF-8', 'UTF-8'), 0, 300) : '-';

        return response()->json([
            'ok' => true,
            'pesan' => __('Terhubung lewat SNMP (:n ms).', ['n' => $hasil['ms']]),
            'pilih' => $urutan === null ? null : 'preset-'.$urutan,
            'info' => [
                'sysName' => $teks('sysName'),
                'sysDescr' => $teks('sysDescr'),
                'Uptime' => SnmpKlien::formatUptime(is_int($hasil['nilai']['sysUpTime'] ?? null) ? $hasil['nilai']['sysUpTime'] : null),
                'sysLocation' => $teks('sysLocation'),
                'Interface' => $hasil['nilai']['ifNumber'] ?? '-',
            ],
        ]);
    }

    // ================= PEMBANTU =================

    private function device(int $id): array
    {
        return Perangkat::cari($id) ?? abort(404);
    }

    private function alamatDaftar(?string $pt, int|string|null $judul): string
    {
        return route('pemantauan.pt', isset(Judul::PT[$pt]) ? array_filter(['pt' => $pt, 'judul' => $judul]) : array_key_first(Judul::PT));
    }

    /** "JW•••" - cukup untuk dikenali tim, tanpa membuka isinya di halaman. */
    private function samarkan(string $community): string
    {
        return mb_substr($community, 0, 2).'•••';
    }

    /** Data device untuk halaman & JSON, tanpa community. Dengan $pohon: lengkap dengan penempatannya. */
    private function ringkas(array $d, ?array $pohon = null): array
    {
        $up = $d['status'] === 'Up';
        $hasil = [
            'id' => (int) $d['id'],
            'status' => Perangkat::statusTampil($d),
            'ms' => $up && $d['response_ms'] !== null ? (int) $d['response_ms'] : null,
            'uptime' => $up ? SnmpKlien::formatUptime($d['sys_uptime'] === null ? null : (int) $d['sys_uptime']) : '-',
            'poll' => $d['last_poll'] ? Waktu::format('d-m-Y H:i:s', Waktu::detik($d['last_poll'])) : null,
            'galat' => $d['last_error'] ? __($d['last_error']) : null,
        ];
        if (! is_array($pohon)) {
            return $hasil;
        }
        $jalur = $pohon[$d['pt']][(int) $d['judul_id']]['jalur'] ?? null;

        return $hasil + [
            'hostname' => $d['hostname'],
            'ip' => $d['ip_address'],
            'vendor' => $d['vendor'],
            'model' => $d['model'],
            'grup' => $d['device_group'],
            'lokasi' => $d['lokasi'],
            'deskripsi' => $d['deskripsi'],
            'pt' => isset(Judul::PT[$d['pt']]) ? $d['pt'] : null,
            'judul' => $jalur === null ? 0 : (int) $d['judul_id'],
            'jalur' => $jalur,
            'tempat' => implode(' › ', array_filter([Judul::PT[$d['pt']] ?? null, $jalur])),
            'snmp' => $d['snmp_version'].' : '.$d['snmp_port'],
            'interval' => (int) $d['polling_interval'],
            'bisaPoll' => Perangkat::bisaPoll($d),
        ];
    }
}
