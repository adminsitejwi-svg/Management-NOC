<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['data_rak_id', 'kode_perangkat', 'nama_perangkat', 'jenis_perangkat', 'merk', 'model', 'serial_number', 'ukuran_u', 'posisi_u', 'ip_address', 'mac_address', 'tanggal_pasang', 'status', 'keterangan'])]
class PerangkatRak extends Model
{
    protected $table = 'md_data_perangkat';

    /** Seperseratus U, supaya posisi dibandingkan sebagai bilangan bulat. */
    public static function seratus(mixed $n): int
    {
        return (int) round((float) $n * 100);
    }

    /** @return array{int, int} awal dan akhir (tidak termasuk) */
    public function rentang(): array
    {
        $awal = self::seratus($this->posisi_u);

        return [$awal, $awal + self::seratus($this->ukuran_u)];
    }

    /** Posisi 5 ukuran 2 = U5-U6. */
    public function labelU(): string
    {
        $bawah = (float) $this->posisi_u;
        $atas = round($bawah + (float) $this->ukuran_u - 1, 2);

        return 'U'.$bawah.($atas > $bawah ? '-U'.$atas : '');
    }
}
