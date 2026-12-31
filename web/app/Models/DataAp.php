<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Data Toko > Data AP: access point yang terpasang di toko. */
class DataAp extends Model
{
    protected $table = 'd_data_ap';

    protected $guarded = ['id'];

    protected $casts = ['whitelist_edc' => 'boolean', 'whitelist_pdt' => 'boolean', 'port' => 'integer'];

    public const FOLDER = 'uploads/data_ap';

    /** Toko => sumber kode dan nama tokonya. */
    public const TOKO = ['Alfamidi' => TokoMidi::class, 'Lawson' => TokoLawson::class];

    public const MERK = ['TP-Link', 'Tenda'];

    /** Di Google Sheet ditandai dengan warna kuning, merah, dan biru. */
    public const STATUS = ['Sudah ganti IP 250', 'IP AP tidak terbaca', 'AP tidak bisa diremote'];

    /** Kolom tabel => judulnya, juga dipakai form, export, dan import. */
    public const KOLOM = [
        'tanggal' => 'Tanggal', 'nama_support' => 'Nama Support', 'toko' => 'Toko', 'kode_toko' => 'Kode Toko', 'nama_toko' => 'Nama Toko', 'merk' => 'Merk AP', 'sn_ap' => 'SN AP 1',
        'foto_kondisi' => 'Foto Kondisi AP', 'foto_sn' => 'Foto SN AP', 'whitelist_edc' => 'Whitelist EDC', 'whitelist_pdt' => 'Whitelist PDT', 'ip' => 'IP Remote AP',
        'status_remote' => 'Status Remote', 'keterangan' => 'Keterangan',
    ];

    /** @return Collection<string, Collection<string, string>> toko => [KODE => nama], dari Data Toko Alfamidi dan Lawson */
    public static function daftarToko(): Collection
    {
        return collect(self::TOKO)->map(fn (string $model) => $model::orderBy('id')->pluck('nama_toko', 'kode_toko')
            ->mapWithKeys(fn ($nama, $kode) => [mb_strtoupper(trim($kode)) => trim($nama)]));
    }
}
