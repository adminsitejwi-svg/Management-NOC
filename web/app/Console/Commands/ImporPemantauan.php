<?php

namespace App\Console\Commands;

use App\Services\Pemantauan\Alert;
use App\Services\Pemantauan\Perangkat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menyalin Device Monitoring portal dev.jwi.id dari database lain di MySQL yang sama (hanya dibaca).
 * Untuk data hosting: ekspor database-nya, impor ke database baru lewat phpMyAdmin, lalu sebut namanya di sini.
 */
class ImporPemantauan extends Command
{
    protected $signature = 'pantau:impor {database=jwiid_dev}
        {--env= : Berkas .env portal, untuk membuka community yang terenkripsi}
        {--ganti : Hapus dulu data pemantauan yang ada}';

    protected $description = 'Salin device, judul, dan riwayat Device Monitoring dari database portal';

    private const TABEL = [
        'md_device_judul', 'd_device_monitoring', 'd_device_monitoring_log', 'd_device_interface', 'd_device_interface_traffic',
        'd_device_nms_metric', 'd_device_interface_rekap', 'd_device_nms_rekap',
    ];

    public function handle(): int
    {
        $asal = (string) $this->argument('database');
        if (! preg_match('/^\w+$/', $asal) || $asal === DB::getDatabaseName()) {
            $this->error('Nama database asal tidak valid.');

            return self::FAILURE;
        }
        $kolomAsal = DB::table('information_schema.columns')->where('table_schema', $asal)->whereIn('table_name', self::TABEL)
            ->get(['table_name as t', 'column_name as k'])->groupBy('t')->map->pluck('k');
        if (! isset($kolomAsal['d_device_monitoring'])) {
            $this->error("Tabel Device Monitoring tidak ada di database {$asal}.");

            return self::FAILURE;
        }
        if (! $this->option('ganti') && (DB::table('d_device_monitoring')->exists() || DB::table('md_device_judul')->exists())) {
            $this->error('Sudah ada data pemantauan di sini. Tambahkan --ganti untuk menggantinya.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($asal, $kolomAsal) {
            // Nomor device & interface-nya berganti, jadi alert lama tidak berlaku lagi.
            foreach ([Alert::TABEL, Alert::TABEL_NOTIF, Alert::TABEL_EXCLUDE] as $tabel) {
                DB::table($tabel)->delete();
            }
            foreach (self::TABEL as $tabel) {
                DB::table($tabel)->delete();
                if (isset($kolomAsal[$tabel])) {
                    $kolom = collect(Schema::getColumnListing($tabel))->intersect($kolomAsal[$tabel])->map(fn ($k) => "`{$k}`")->join(', ');
                    $n = DB::affectingStatement("INSERT INTO `{$tabel}` ({$kolom}) SELECT {$kolom} FROM `{$asal}`.`{$tabel}`");
                    $this->line("{$tabel}: {$n} baris");
                }
            }

            $kunci = $this->kunciPortal();
            foreach (DB::table('d_device_monitoring')->get() as $d) {
                $community = $this->buka((string) $d->snmp_community, $kunci);
                if ($community === null && $d->snmp_version === 'v2c') {
                    $urutan = Perangkat::cariCommunity($d->ip_address, (int) $d->snmp_port)['urutan'];
                    $community = $urutan === null ? null : config('pemantauan.community')[$urutan];
                }
                if ($community === null) {
                    $this->warn("{$d->hostname}: community tidak terbaca, isi ulang lewat Edit.");
                }
                DB::table('d_device_monitoring')->where('id', $d->id)->update(['snmp_community' => $community === null ? null : Perangkat::enkripsi($community)]);
            }
        });

        return self::SUCCESS;
    }

    private function kunciPortal(): ?string
    {
        $berkas = $this->option('env');
        if ($berkas && is_file($berkas) && preg_match('/^\s*encryption\.key\s*=\s*["\']?(hex2bin|base64):([^\s"\']+)/m', file_get_contents($berkas), $m)) {
            return $m[1] === 'hex2bin' ? hex2bin($m[2]) : base64_decode($m[2]);
        }

        return null;
    }

    /** Membuka enkripsi CodeIgniter 4 (OpenSSLHandler: HMAC SHA512 + AES-256-CTR). */
    private function buka(string $simpan, ?string $kunci): ?string
    {
        $isi = base64_decode($simpan, true);
        if ($kunci === null || ! $isi || strlen($isi) <= 80) {
            return null;
        }
        $data = substr($isi, 64);
        if (! hash_equals(substr($isi, 0, 64), hash_hmac('sha512', $data, hash_hkdf('sha512', $kunci), true))) {
            return null;
        }
        $hasil = openssl_decrypt(substr($data, 16), 'AES-256-CTR', hash_hkdf('sha512', $kunci), OPENSSL_RAW_DATA, substr($data, 0, 16));

        return $hasil === false || $hasil === '' ? null : $hasil;
    }
}
