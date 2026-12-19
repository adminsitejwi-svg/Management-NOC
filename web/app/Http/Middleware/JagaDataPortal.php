<?php

namespace App\Http\Middleware;

use App\Services\Sinkron;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Data hasil sinkron dari dev.jwi.id tidak bisa diubah atau dihapus di sini, karena akan tertimpa di sinkron berikutnya.
 * Data yang dibuat di sini tetap bebas diubah.
 */
class JagaDataPortal
{
    private const PARAMETER = ['dc', 'rak', 'perangkat', 'topologi', 'lokasi', 'interkoneksi'];

    public function handle(Request $request, Closure $next): Response
    {
        $rute = (string) $request->route()->getName();
        if (! Str::is(['infrastruktur*', 'topologi*'], $rute)) {
            return $next($request);
        }
        $baca = $request->isMethod('get');
        // Termasuk permintaan berkala dari halaman yang dibiarkan terbuka.
        if ($baca) {
            Sinkron::bangunkan();
        }

        if ((! $baca || $rute === 'topologi.editor')) {
            $id = array_map(fn ($p) => $p instanceof Model ? $p->getKey() : $p, $request->route()->parameters());
            $id = array_intersect_key($id, array_flip(self::PARAMETER));
            if (array_filter($id, fn ($i) => is_numeric($i) && Sinkron::milikPortal((int) $i))) {
                return $this->tolak($request, Str::before($rute, '.'));
            }
        }

        return $next($request);
    }

    private function tolak(Request $request, string $menu): Response
    {
        $pesan = __('Data ini berasal dari :portal. Ubah atau hapus di sana; perubahannya otomatis masuk ke sini.', ['portal' => Sinkron::portal()]);
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'status' => 'error', 'message' => $pesan, 'pesan' => $pesan], 409);
        }
        $asal = url()->previous(route($menu));

        return redirect()->to($asal === $request->fullUrl() ? route($menu) : $asal)->with('gagal', $pesan);
    }
}
