<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\KodeVerifikasi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EmailVerificationController extends Controller
{
    public function __construct(private KodeVerifikasi $kode) {}

    public function notice(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect($user->halamanAwal());
        }

        // 'tetap' = kembali dari form di halaman ini sendiri, jadi waktunya tidak diulang.
        $gagal = $request->session()->has('tetap') ? null : $this->coba($request, fn () => $this->kode->mulaiUlang($user));

        // no-store: tombol Kembali di browser harus memuat ulang halaman, bukan menampilkan hitungan lama.
        return response()
            ->view('auth.verify-email', ['sisa' => $this->kode->sisaDetik($user), 'galatKirim' => $gagal])
            ->header('Cache-Control', 'no-store');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect($user->halamanAwal());
        }

        $kode = preg_replace('/\D/', '', $request->string('kode')->value());

        if (strlen($kode) !== 6) {
            return $this->kembali()->withErrors(['kode' => __('Masukkan 6 angka dari email.')]);
        }

        if ($this->kode->cocok($user, $kode)) {
            $user->markEmailAsVerified();

            // Pengguna masuk sendiri lewat halaman login dengan akun yang sudah aktif.
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')
                ->withInput(['email' => $user->email])
                ->with('sukses', __('Email berhasil diverifikasi. Silakan login.'));
        }

        return $this->kembali()->withErrors(['kode' => match (true) {
            $this->kode->sisaPercobaan($user) < 1 => __('Terlalu banyak kode salah. Minta kode baru.'),
            $this->kode->sisaDetik($user) < 1 => __('Kode sudah kedaluwarsa. Minta kode baru.'),
            default => __('Kode salah. Sisa percobaan: :n.', ['n' => $this->kode->sisaPercobaan($user)]),
        }]);
    }

    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect($user->halamanAwal());
        }

        $gagal = $this->coba($request, fn () => $this->kode->kirimBaru($user));

        return $gagal
            ? $this->kembali()->with('gagal', $gagal)
            : $this->kembali()->with('sukses', __('Kode baru sudah dikirim.'));
    }

    /** Menjalankan pengiriman; mengembalikan pesan bila gagal. */
    private function coba(Request $request, callable $kirim): ?string
    {
        try {
            return $kirim() ? null : __('Terlalu sering meminta kode. Coba lagi dalam :n menit.', ['n' => $this->kode->menitTunggu($request->user())]);
        } catch (TransportExceptionInterface $e) {
            report($e);

            return __('Email gagal dikirim. Coba lagi sebentar lagi.');
        }
    }

    private function kembali(): RedirectResponse
    {
        return to_route('verification.notice')->with('tetap', true);
    }
}
