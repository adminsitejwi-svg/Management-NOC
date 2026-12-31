<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Data Toko: satu baris = satu toko dengan salah satu dari tiga jenis koneksi (kolom kategori).
 * Isian dan susunannya sama dengan Data Toko di portal dev.jwi.id; tiap toko punya tabel sendiri (TokoMidi).
 */
abstract class DataToko extends Model
{
    /** Isi kolom toko, diganti di tiap model. */
    public const TOKO = '';

    /** Folder dokumen unggahan di disk 'local'; tersimpan di kolomnya sebagai "folder/nama.ext". */
    public const FOLDER = '';

    protected $guarded = ['id'];

    public const PERUSAHAAN = ['PT Juragan Wifi Indonesia', 'PT Genezis Mitra Technology'];

    /** Pilihan dropdown; keduanya boleh juga diisi manual. */
    public const BRANCH = ['Bitung', 'Bekasi', 'Palu', 'Makassar', 'Manado', 'Samarinda', 'Pasuruan', 'Yogyakarta', 'Ambon', 'Kendari', 'Medan'];

    public const TIPE_MODEM = ['Huawei B310', 'Huawei B311', 'Huawei B312', 'Huawei B315', 'Huawei B320', 'Advan V1 pro', 'Tidak ada modem GSM dilokasi'];

    /** Kolom yang sama di semua koneksi. */
    public const UMUM = [
        'tanggal' => 'Tanggal', 'nama_pengisi' => 'Nama Pengisi', 'perusahaan' => 'Perusahaan', 'toko' => 'Toko',
        'branch' => 'Branch', 'kode_toko' => 'Kode Toko', 'nama_toko' => 'Nama Toko',
    ];

    /** Kolom => [judul di form, jenis, panjang maksimal, judul di tabel]. dok = link / teks atau file unggahan. */
    public const ISIAN = [
        'foto_sn_fortigate' => ['Foto Fortigate', 'dok', 255, 'Foto Fortigate'],
        'id_pelanggan_fo' => ['ID Pelanggan', 'teks', 100, 'ID Pelanggan'],
        'sn_ont_fo' => ['SN ONT FO', 'dok', 255, 'SN ONT FO'],
        'tipe_modem_gsm_1' => ['Tipe Modem GSM 1', 'modem', 100, 'Tipe Modem GSM 1'],
        'foto_imei_modem_1' => ['Foto IMEI Modem 1', 'dok', 255, 'Foto IMEI Modem 1'],
        'msisdn_modem_1' => ['Nomor Telepon / Nomor MSISDN (Modem 1)', 'teks', 150, 'MSISDN Modem 1'],
        'iccid_modem_1' => ['Nomor ICCID / 16 Angka di Kartu (Modem 1)', 'teks', 150, 'ICCID Modem 1'],
        'tipe_modem_gsm_2' => ['Tipe Modem GSM 2', 'modem', 100, 'Tipe Modem GSM 2'],
        'foto_imei_modem_2' => ['Foto IMEI Modem 2', 'dok', 255, 'Foto IMEI Modem 2'],
        'msisdn_modem_2' => ['Nomor Telepon / Nomor MSISDN (Modem 2)', 'teks', 150, 'MSISDN Modem 2'],
        'iccid_modem_2' => ['Nomor ICCID / 16 Angka di Kartu (Modem 2)', 'teks', 150, 'ICCID Modem 2'],
        'sharelock_tikor_alamat' => ['Alamat / Patokan (opsional)', 'area', 5000, 'Sharelock / Tikor / Alamat'],
        'kategori_koneksi_vsat' => ['Kategori Koneksi VSAT', 'teks', 100, 'Kategori Koneksi VSAT'],
        'nama_vendor' => ['Nama Vendor', 'teks', 150, 'Nama Vendor'],
        'nomor_inet' => ['Nomor Inet', 'teks', 100, 'Nomor Inet'],
        'kategori_produk' => ['Kategori Produk', 'teks', 100, 'Kategori Produk'],
    ];

    private const MODEM_1 = ['tipe_modem_gsm_1', 'foto_imei_modem_1', 'msisdn_modem_1', 'iccid_modem_1'];

    private const MODEM_2 = ['tipe_modem_gsm_2', 'foto_imei_modem_2', 'msisdn_modem_2', 'iccid_modem_2'];

    /** Koneksi => nama, ikon, isian wajib, dan susunan formnya. */
    public const BAGIAN = [
        'fo' => ['nama' => 'FO + Modem 2', 'ikon' => 'topologi', 'wajib' => [], 'grup' => [
            'Fortigate' => ['foto_sn_fortigate'],
            'Fiber Optic (FO)' => ['id_pelanggan_fo', 'sn_ont_fo'],
            'Modem GSM 1 (Jika Ada)' => self::MODEM_1,
            'Modem GSM 2 (Jika Ada)' => self::MODEM_2,
            'Lokasi' => ['sharelock_tikor_alamat'],
        ]],
        'modem' => ['nama' => 'Modem 1 + Modem 2', 'ikon' => 'ruter', 'wajib' => ['tipe_modem_gsm_1'], 'grup' => [
            'Fortigate' => ['foto_sn_fortigate'],
            'Modem GSM 1' => self::MODEM_1,
            'Modem GSM 2' => self::MODEM_2,
            'Lokasi' => ['sharelock_tikor_alamat'],
        ]],
        'vsat' => ['nama' => 'VSAT + Modem', 'ikon' => 'antena', 'wajib' => [], 'grup' => [
            'Fortigate' => ['foto_sn_fortigate'],
            'Modem GSM 1 (Jika Ada)' => self::MODEM_1,
            'Modem GSM 2 (Jika Ada)' => self::MODEM_2,
            'Lokasi' => ['sharelock_tikor_alamat'],
            'VSAT' => ['kategori_koneksi_vsat', 'nama_vendor', 'nomor_inet', 'kategori_produk'],
        ]],
    ];

    /** @return list<string> kolom isian satu koneksi, urut sesuai formnya */
    public static function kolomIsian(string $bagian): array
    {
        return array_merge(...array_values(self::BAGIAN[$bagian]['grup']));
    }

    /** @return list<string> */
    public static function kolomDok(): array
    {
        return array_keys(array_filter(self::ISIAN, fn (array $i) => $i[1] === 'dok'));
    }

    /** Unggahan di folder halaman ini, bukan link atau teks. Hanya berkas seperti ini yang boleh dibuka dan dihapus. */
    public static function berkas(?string $nilai): bool
    {
        return preg_match('~^'.preg_quote(static::FOLDER, '~').'/[\w-]+\.[a-z]{3,4}$~D', (string) $nilai) === 1;
    }

    /** @return list<string> semua unggahan milik baris ini */
    public function semuaBerkas(): array
    {
        return array_values(array_filter($this->only(self::kolomDok()), static::berkas(...)));
    }

    public function teksTitik(): ?string
    {
        return $this->latitude === null ? null : $this->latitude.', '.$this->longitude;
    }
}
