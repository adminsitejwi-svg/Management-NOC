<?php

namespace App\Services\Sla;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Semua angka SLA yang tidak diisi tangan. */
class Hitung
{
    public const ZONA = 'Asia/Jakarta';

    /** Durasi dan status SLA satu tiket. Tiket yang belum direspons atau belum selesai dihitung sampai sekarang. */
    public static function tiket(array $t): array
    {
        $batas = DB::table('sla_priorities')->find($t['priority_id']);
        $respons = self::menit($t['waktu_laporan'], $t['waktu_respons']);
        $selesai = self::menit($t['waktu_laporan'], $t['waktu_penyelesaian']);
        $berjalan = self::berjalan($t['waktu_laporan']);
        $langgar = ($respons ?? $berjalan) > $batas->response_time || ($selesai ?? $berjalan) > $batas->resolution_time;

        return ['response_duration' => $respons, 'resolution_duration' => $selesai, 'status_sla' => $langgar ? 'Breached' : 'Within SLA'];
    }

    /** Yang berubah karena waktu berjalan: tiket terbuka yang lewat batas, dan kontrak yang habis masa berlakunya. */
    public static function segarkan(): void
    {
        foreach (DB::table('sla_incidents')->whereNull('waktu_penyelesaian')->get() as $t) {
            $status = self::tiket((array) $t)['status_sla'];
            if ($status !== $t->status_sla) {
                DB::table('sla_incidents')->where('id', $t->id)->update(['status_sla' => $status, 'updated_at' => now()]);
            }
        }
        DB::table('sla_contracts')->where('status', 'Active')->where('tanggal_berakhir', '<', now(self::ZONA)->toDateString())
            ->update(['status' => 'Expired', 'updated_at' => now()]);
    }

    /** Level eskalasi yang sudah tercapai oleh tiket yang belum selesai: [id tiket => teks]. */
    public static function eskalasi(): array
    {
        $aturan = DB::table('sla_escalations')->where('status', 'Active')->orderBy('level')->get()->groupBy('priority_id');

        return DB::table('sla_incidents')->whereNull('waktu_penyelesaian')->get()->mapWithKeys(function ($t) use ($aturan) {
            $level = $aturan->get($t->priority_id)?->where('batas_waktu', '<=', self::berjalan($t->waktu_laporan))->last();

            return [$t->id => $level ? "Level {$level->level} - {$level->penanggung_jawab}" : null];
        })->all();
    }

    public static function kepatuhan(int $total, int $langgar): float
    {
        return $total ? round(($total - $langgar) / $total * 100, 2) : 100.0;
    }

    /** Isi laporan dari tiket yang dilaporkan dalam periode itu (tanggal WIB). */
    public static function laporan(int $kontrak, string $mulai, string $akhir): array
    {
        self::segarkan();
        $dari = CarbonImmutable::parse($mulai, self::ZONA)->startOfDay()->utc();
        $sampai = CarbonImmutable::parse($akhir, self::ZONA)->addDay()->startOfDay()->utc();
        $tiket = DB::table('sla_incidents')->where('contract_id', $kontrak)->where('waktu_laporan', '>=', $dari)->where('waktu_laporan', '<', $sampai)->get();

        return [
            'total_ticket' => $tiket->count(),
            'ticket_selesai' => $tiket->whereNotNull('waktu_penyelesaian')->count(),
            'ticket_breached' => $tiket->where('status_sla', 'Breached')->count(),
            'uptime_percentage' => self::uptime($kontrak, $dari, $sampai),
            'rata_response_time' => self::rata($tiket->whereNotNull('response_duration')->avg('response_duration')),
            'rata_resolution_time' => self::rata($tiket->whereNotNull('resolution_duration')->avg('resolution_duration')),
        ];
    }

    /** Lama gangguan yang bertumpuk dihitung sekali. Gangguan dari periode sebelumnya yang belum selesai ikut dihitung. */
    private static function uptime(int $kontrak, CarbonImmutable $dari, CarbonImmutable $sampai): ?float
    {
        $kini = CarbonImmutable::now();
        $ujung = $sampai->min($kini);
        if ($ujung->lte($dari)) {
            return null; // periodenya belum mulai
        }

        $mati = 0;
        $terakhir = $dari;
        $gangguan = DB::table('sla_incidents')->where('contract_id', $kontrak)->where('waktu_laporan', '<', $sampai)
            ->where(fn ($q) => $q->whereNull('waktu_penyelesaian')->orWhere('waktu_penyelesaian', '>', $dari))->orderBy('waktu_laporan')->get();
        foreach ($gangguan as $t) {
            $a = CarbonImmutable::parse($t->waktu_laporan)->max($terakhir);
            $b = ($t->waktu_penyelesaian ? CarbonImmutable::parse($t->waktu_penyelesaian) : $kini)->min($ujung);
            if ($b->gt($a)) {
                $mati += $b->timestamp - $a->timestamp;
                $terakhir = $b;
            }
        }
        $panjang = $ujung->timestamp - $dari->timestamp;

        return round(($panjang - $mati) / $panjang * 100, 2);
    }

    private static function rata(int|float|null $n): ?int
    {
        return $n === null ? null : (int) round($n);
    }

    private static function berjalan(string $mulai): int
    {
        return self::menit($mulai, now()->toDateTimeString());
    }

    private static function menit(string $dari, ?string $sampai): ?int
    {
        return $sampai === null ? null : max(0, intdiv(CarbonImmutable::parse($sampai)->timestamp - CarbonImmutable::parse($dari)->timestamp, 60));
    }
}
