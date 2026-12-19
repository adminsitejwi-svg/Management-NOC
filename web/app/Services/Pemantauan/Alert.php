<?php

namespace App\Services\Pemantauan;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Alert & notifikasi lonceng; aturannya sama dengan halaman Alert di portal dev.jwi.id.
 * periksa() dijalankan setiap selesai polling: ping, CPU, RAM & interface dibandingkan dengan AMBANG -> alert baru atau pulih.
 */
class Alert
{
    public const TABEL = 'd_device_alert';

    public const TABEL_NOTIF = 'd_device_notifikasi';

    private const TABEL_BACA = 'd_device_notifikasi_baca';

    public const TABEL_EXCLUDE = 'd_device_alert_exclude';

    /** ms untuk latency, selebihnya persen. */
    public const AMBANG = ['latency' => 200.0, 'packet_loss' => 20.0, 'cpu' => 90.0, 'memory' => 90.0];

    public const STATUS = ['active' => 'Active Alerts', 'open' => 'Open', 'acknowledged' => 'Acknowledged', 'resolved' => 'Resolved', 'all' => 'Semua Status'];

    public const SEVERITY = ['all' => 'Semua Severity', 'critical' => 'Critical', 'warning' => 'Warning', 'info' => 'Info'];

    private const AKTIF = ['open', 'acknowledged'];

    /** Hanya interface fisik yang dicek down; VLAN, PPPoE, bridge & tunnel tidak. */
    private const POLA_FISIK = '/^(ether|sfp|combo|wlan|eth|ge-|xe-|et-|gi|te|fa)/i';

    /** Data yang lebih lama dari ini (detik) tidak dipakai mengambil keputusan. */
    private const SEGAR = 180;

    // ================= DETEKSI =================

    public static function periksa(array $d): void
    {
        if (! $d['monitoring_enabled']) {
            return;
        }
        // Polling otomatis dan tombol Poll Sekarang bisa bersamaan: alert tidak boleh tercatat ganda.
        Cache::lock('alert_'.$d['id'], 60)->get(function () use ($d) {
            $aktif = DB::table(self::TABEL)->where('device_id', $d['id'])->whereIn('status', self::AKTIF)->pluck('id', 'alert_key')->all();
            self::periksaMetrik($d, $aktif);
            self::periksaInterface($d, $aktif);
        });
    }

    private static function periksaMetrik(array $d, array $aktif): void
    {
        $m = Metrik::terakhir((int) $d['id']);
        if (! $m || time() - Waktu::detik($m['checked_at']) > max(self::SEGAR, $d['polling_interval'] * 3)) {
            return;
        }
        $awal = "device:{$d['id']}:";
        $host = $d['hostname'];

        if ($m['ping_status'] !== 'Up') {
            self::catat($d, $aktif, $awal.'offline', 'device_offline', 'critical', "{$host} is Offline");
            // Device mati: alert latency & packet loss tidak perlu ganda.
            self::pulihkan($aktif, $awal.'high_latency');
            self::pulihkan($aktif, $awal.'packet_loss');
        } else {
            self::pulihkan($aktif, $awal.'offline');
            self::ambang($d, $aktif, 'high_latency', 'latency', $m['latency_ms'], "{$host} High Latency");
            self::ambang($d, $aktif, 'packet_loss', 'packet_loss', $m['packet_loss'], "{$host} Packet Loss");
        }
        self::ambang($d, $aktif, 'high_cpu', 'cpu', $m['cpu_usage'], "{$host} High CPU");
        self::ambang($d, $aktif, 'high_memory', 'memory', $m['memory_usage'], "{$host} High RAM");
    }

    /** Nilai kosong diabaikan: belum tentu pulih. */
    private static function ambang(array $d, array $aktif, string $tipe, string $jenis, mixed $nilai, string $judul): void
    {
        $kunci = "device:{$d['id']}:{$tipe}";
        if ($nilai === null) {
            return;
        }
        if ((float) $nilai >= self::AMBANG[$jenis]) {
            self::catat($d, $aktif, $kunci, $tipe, 'warning', $judul, (float) $nilai, self::AMBANG[$jenis]);
        } else {
            self::pulihkan($aktif, $kunci);
        }
    }

    private static function periksaInterface(array $d, array $aktif): void
    {
        $daftar = DB::table('d_device_interface as i')->leftJoin(self::TABEL_EXCLUDE.' as x', 'x.interface_id', '=', 'i.id')
            ->where('i.device_id', $d['id'])->where('i.last_seen', '>=', Waktu::format('Y-m-d H:i:s', time() - self::SEGAR))
            ->get(['i.id', 'i.if_name', 'i.admin_status', 'i.oper_status', 'x.interface_id as dikecualikan']);

        foreach ($daftar as $i) {
            $kunci = "interface:{$i->id}:down";
            $down = $i->dikecualikan === null && preg_match(self::POLA_FISIK, (string) $i->if_name)
                && (int) $i->admin_status === 1 && $i->oper_status !== null && (int) $i->oper_status !== 1;
            if ($down) {
                self::catat($d, $aktif, $kunci, 'interface_down', 'warning', "{$d['hostname']} - {$i->if_name} Down", (float) $i->oper_status, 1.0, (int) $i->id);
            } else {
                self::pulihkan($aktif, $kunci); // dimatikan admin juga bukan gangguan
            }
        }
    }

    /** Alert baru + notifikasinya, atau perbarui yang masih aktif. */
    private static function catat(array $d, array $aktif, string $kunci, string $tipe, string $severity, string $judul, ?float $nilai = null, ?float $ambang = null, ?int $interface = null): void
    {
        $kini = Waktu::format('Y-m-d H:i:s');
        $isi = ['severity' => $severity, 'title' => mb_substr($judul, 0, 255), 'metric_value' => $nilai, 'threshold_value' => $ambang, 'last_seen' => $kini];
        if (isset($aktif[$kunci])) {
            DB::table(self::TABEL)->where('id', $aktif[$kunci])->update($isi);

            return;
        }
        DB::transaction(function () use ($d, $isi, $kunci, $tipe, $interface, $kini) {
            $id = DB::table(self::TABEL)->insertGetId($isi + ['device_id' => $d['id'], 'interface_id' => $interface, 'alert_key' => $kunci, 'alert_type' => $tipe, 'status' => 'open', 'first_seen' => $kini]);
            self::notifikasi($id, (int) $d['id'], 'alert', $kini);
        });
    }

    private static function pulihkan(array $aktif, string $kunci): void
    {
        if (! isset($aktif[$kunci])) {
            return;
        }
        $kini = Waktu::format('Y-m-d H:i:s');
        // 0 baris = baru saja di-resolve dari halaman.
        if (self::aktif()->where('id', $aktif[$kunci])->update(['status' => 'resolved', 'resolved_at' => $kini])) {
            self::notifikasi($aktif[$kunci], (int) DB::table(self::TABEL)->where('id', $aktif[$kunci])->value('device_id'), 'recovery', $kini);
        }
    }

    private static function notifikasi(int $alert, int $device, string $kejadian, string $waktu): void
    {
        DB::table(self::TABEL_NOTIF)->insertOrIgnore(['alert_id' => $alert, 'device_id' => $device, 'event_type' => $kejadian, 'created_at' => $waktu]);
    }

    /** Dipanggil sebelum interface device-nya dihapus. */
    public static function hapusDevice(int $device): void
    {
        DB::table(self::TABEL_EXCLUDE)->whereIn('interface_id', DB::table('d_device_interface')->select('id')->where('device_id', $device))->delete();
        DB::table(self::TABEL_NOTIF)->where('device_id', $device)->delete();
        DB::table(self::TABEL)->where('device_id', $device)->delete();
    }

    // ================= AKSI =================

    private static function aktif(): Builder
    {
        return DB::table(self::TABEL)->whereIn('status', self::AKTIF);
    }

    public static function akui(int $id, string $oleh): bool
    {
        return DB::table(self::TABEL)->where('id', $id)->where('status', 'open')
            ->update(['status' => 'acknowledged', 'acknowledged_at' => Waktu::format('Y-m-d H:i:s'), 'acknowledged_by' => $oleh]) > 0;
    }

    public static function selesaikan(int $id): bool
    {
        return self::aktif()->where('id', $id)->update(['status' => 'resolved', 'resolved_at' => Waktu::format('Y-m-d H:i:s')]) > 0;
    }

    /** Exclude juga menyelesaikan alert down yang sedang aktif. */
    public static function aturInterface(int $interface, bool $aktif, string $oleh): bool
    {
        if (! DB::table('d_device_interface')->where('id', $interface)->exists()) {
            return false;
        }
        if ($aktif) {
            DB::table(self::TABEL_EXCLUDE)->where('interface_id', $interface)->delete();
        } else {
            $kini = Waktu::format('Y-m-d H:i:s');
            DB::table(self::TABEL_EXCLUDE)->insertOrIgnore(['interface_id' => $interface, 'created_by' => $oleh, 'created_at' => $kini]);
            self::aktif()->where('interface_id', $interface)->update(['status' => 'resolved', 'resolved_at' => $kini]);
        }

        return true;
    }

    // ================= ISI HALAMAN =================

    /** Kartu: jumlah per status + critical/warning yang masih aktif. */
    public static function ringkasan(): array
    {
        $r = ['open' => 0, 'acknowledged' => 0, 'critical' => 0, 'warning' => 0, 'resolved' => 0];
        foreach (DB::table(self::TABEL)->groupBy('status', 'severity')->selectRaw('status, severity, COUNT(*) AS n')->get() as $b) {
            $r[$b->status] += $b->n;
            if ($b->status !== 'resolved' && isset($r[$b->severity])) {
                $r[$b->severity] += $b->n;
            }
        }

        return $r;
    }

    private static function kueri(array $f): Builder
    {
        return DB::table(self::TABEL.' as a')
            ->leftJoin('d_device_monitoring as d', 'd.id', '=', 'a.device_id')->leftJoin('d_device_interface as i', 'i.id', '=', 'a.interface_id')
            ->when($f['status'] === 'active', fn ($q) => $q->whereIn('a.status', self::AKTIF))
            ->when(! in_array($f['status'], ['active', 'all'], true), fn ($q) => $q->where('a.status', $f['status']))
            ->when($f['severity'] !== 'all', fn ($q) => $q->where('a.severity', $f['severity']))
            ->when($f['q'] !== '', fn ($q) => $q->where(fn ($x) => $x->whereLike('d.hostname', self::cari($f['q']))->orWhereLike('d.ip_address', self::cari($f['q']))))
            ->when($f['dari'] !== '', fn ($q) => $q->where('a.last_seen', '>=', $f['dari'].' 00:00:00'))
            ->when($f['sampai'] !== '', fn ($q) => $q->where('a.last_seen', '<=', $f['sampai'].' 23:59:59'))
            ->select('a.*', 'd.hostname', 'd.ip_address', 'i.if_name');
    }

    private static function cari(string $teks): string
    {
        return '%'.$teks.'%';
    }

    public static function daftar(array $f, int $per, int $hal): LengthAwarePaginator
    {
        $q = self::kueri($f)->orderByRaw("CASE a.status WHEN 'open' THEN 0 WHEN 'acknowledged' THEN 1 ELSE 2 END")
            ->orderByRaw("CASE a.severity WHEN 'critical' THEN 0 WHEN 'warning' THEN 1 ELSE 2 END")->orderByDesc('a.last_seen')->orderByDesc('a.id');

        return self::halaman($q, $per, $hal, 'hal');
    }

    /** @return iterable<object> untuk Export CSV */
    public static function semua(array $f): iterable
    {
        return self::kueri($f)->orderByDesc('a.last_seen')->orderByDesc('a.id')->cursor();
    }

    public static function daftarInterface(int $per, int $hal): LengthAwarePaginator
    {
        $q = DB::table('d_device_interface as i')->join('d_device_monitoring as d', 'd.id', '=', 'i.device_id')
            ->leftJoin(self::TABEL_EXCLUDE.' as x', 'x.interface_id', '=', 'i.id')
            ->select('i.id', 'i.if_name', 'i.if_alias', 'i.oper_status', 'd.hostname', 'd.ip_address', 'x.interface_id as dikecualikan')
            ->orderBy('d.hostname')->orderBy('i.if_index');

        return self::halaman($q, $per, $hal, 'hal_if');
    }

    /** Nomor halaman yang terlalu besar = halaman terakhir. */
    private static function halaman(Builder $q, int $per, int $hal, string $nama): LengthAwarePaginator
    {
        $total = $q->count();

        return $q->paginate($per, ['*'], $nama, min($hal, max(1, (int) ceil($total / $per))), $total)->withQueryString();
    }

    /** Kalimat alert disusun saat ditampilkan, jadi mengikuti bahasa akun. */
    public static function pesan(object $a): string
    {
        $isi = ['nama' => $a->hostname ?? 'Unknown device', 'ip' => $a->ip_address ?? '-', 'n' => (float) $a->metric_value, 'interface' => $a->if_name ?? '-', 'cara' => Metrik::bisaPing() ? 'ICMP' : 'SNMP'];

        return match ($a->alert_type) {
            'device_offline' => __(':nama (:ip) tidak merespons :cara.', $isi),
            'high_latency' => __('Latency :n ms pada :nama (:ip).', $isi),
            'packet_loss' => __('Packet loss :n% pada :nama (:ip).', $isi),
            'high_cpu' => __('CPU usage :n% pada :nama.', $isi),
            'high_memory' => __('Memory usage :n% pada :nama.', $isi),
            'interface_down' => __('Interface :interface pada :nama berstatus operational down.', $isi),
            default => $a->title,
        };
    }

    // ================= LONCENG =================

    /** Jumlah yang belum dibaca akun ini + notifikasi terbaru. */
    public static function lonceng(int $user, int $batas = 8): array
    {
        $baca = (int) DB::table(self::TABEL_BACA)->where('user_id', $user)->value('notifikasi_id');
        $daftar = DB::table(self::TABEL_NOTIF.' as n')->join(self::TABEL.' as a', 'a.id', '=', 'n.alert_id')->leftJoin('d_device_monitoring as d', 'd.id', '=', 'n.device_id')
            ->orderByDesc('n.id')->limit($batas)->get(['n.id', 'n.event_type', 'n.created_at', 'a.severity', 'a.title', 'd.hostname', 'd.ip_address']);

        return [
            'belum' => DB::table(self::TABEL_NOTIF)->where('id', '>', $baca)->count(),
            'daftar' => $daftar->map(fn ($n) => [
                'id' => $n->id,
                'jenis' => $n->event_type === 'recovery' ? 'pulih' : $n->severity,
                'judul' => ($n->event_type === 'recovery' ? 'Recovered: ' : '').$n->title,
                'device' => implode(' · ', array_filter([$n->hostname, $n->ip_address])),
                'waktu' => Waktu::format('d-m-Y H:i', Waktu::detik($n->created_at)),
                'baru' => $n->id > $baca,
            ])->all(),
        ];
    }

    /** $sampai = notifikasi terbaru yang sudah tampil; yang masuk sesudahnya tetap belum dibaca. */
    public static function tandaiDibaca(int $user, int $sampai): void
    {
        $sampai = min($sampai, (int) DB::table(self::TABEL_NOTIF)->max('id'));
        if ($sampai > (int) DB::table(self::TABEL_BACA)->where('user_id', $user)->value('notifikasi_id')) {
            DB::table(self::TABEL_BACA)->upsert([['user_id' => $user, 'notifikasi_id' => $sampai]], ['user_id'], ['notifikasi_id']);
        }
    }
}
