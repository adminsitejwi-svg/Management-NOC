<?php

namespace App\Services\Pemantauan;

use Illuminate\Support\Facades\DB;

/**
 * Data halaman Screen (Network Wallboard): grafik banyak interface dari banyak device dalam satu layar.
 *
 * Satu device bisa punya belasan ribu interface, jadi daftar interface selalu diambil per device atau per id.
 * Jangan pernah memuat semuanya sekaligus: di portal hal itu membuat halamannya putih kosong.
 */
class Layar
{
    /** Grafik paling banyak dalam satu layar (layout 4 x 4). */
    public const MAKS = 16;

    /** Device yang dipantau dan sudah punya interface: [id, hostname, ip]. */
    public static function device(): array
    {
        return DB::table(Perangkat::TABEL.' as d')->where('d.monitoring_enabled', 1)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('d_device_interface as i')->whereColumn('i.device_id', 'd.id'))
            ->orderBy('d.hostname')->get(['d.id', 'd.hostname', 'd.ip_address'])
            ->map(fn ($d) => [(int) $d->id, (string) $d->hostname, (string) $d->ip_address])->all();
    }

    /**
     * Interface dari device yang dipantau: [id, device, nama, alias, ifIndex, status].
     *
     * @param  'device_id'|'id'  $kolom
     * @param  list<int>  $nilai
     */
    public static function antarmuka(string $kolom, array $nilai): array
    {
        return DB::table('d_device_interface as i')->join(Perangkat::TABEL.' as d', 'd.id', '=', 'i.device_id')
            ->where('d.monitoring_enabled', 1)->whereIn('i.'.$kolom, $nilai)->orderBy('i.if_index')
            ->get(['i.id', 'i.device_id', 'i.if_name', 'i.if_alias', 'i.if_index', 'i.admin_status', 'i.oper_status', 'd.status'])
            ->map(fn ($i) => [(int) $i->id, (int) $i->device_id, (string) $i->if_name, (string) $i->if_alias, (int) $i->if_index, Antarmuka::statusTampil((array) $i, $i->status)])->all();
    }

    /** Grafik dari riwayat untuk interface yang masih dipantau: [id => status + deret]. $rentang null = statusnya saja. */
    public static function grafik(array $ids, ?string $rentang): array
    {
        $status = array_column(self::antarmuka('id', $ids), 5, 0);
        $hasil = [];
        foreach (self::baris(array_keys($status)) as $i) {
            $id = (int) $i['id'];
            $hasil[$id] = ['status' => $status[$id]] + ($rentang === null ? [] : array_diff_key(Trafik::grafik($i, $rentang), ['ringkas' => 1]));
        }

        return $hasil;
    }

    /** Baris lengkap d_device_interface. */
    public static function baris(array $ids): array
    {
        return Basis::larik(DB::table('d_device_interface')->whereIn('id', $ids)->get());
    }
}
