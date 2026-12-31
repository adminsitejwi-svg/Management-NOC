<?php

namespace App\Http\Controllers;

use App\Models\FtpAkun;
use App\Services\Ftp\GalatFtp;
use App\Services\Ftp\Klien;
use App\Services\Ftp\Unggahan;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Data Teknis > FTP Client: fiturnya sama dengan FTP Client di portal dev.jwi.id, tampilannya dibuat berbeda (js/ftp-client.js).
 * Tiap permintaan membuka koneksi baru ke server FTP. Datanya (terenkripsi) disimpan di cache dengan kunci acak dari sesi,
 * bukan di sesinya: permintaan lain yang sedang berjalan bisa menimpa isi sesi.
 */
class FtpController extends Controller
{
    public function index(Request $request): View
    {
        $this->kunci($request);
        $sambungan = $this->sambungan($request);

        return view('ftp-client', [
            'akun' => FtpAkun::daftar(),
            'sambungan' => $sambungan ? collect($sambungan)->except('password') : null,
            'potongan' => max(256 * 1024, min(8 * 1024 * 1024, UploadedFile::getMaxFilesize() - 256 * 1024)),
        ]);
    }

    public function sambung(Request $request): JsonResponse
    {
        $isi = $request->validate([
            'akun_id' => ['nullable', 'integer'],
            'protokol' => ['required', Rule::in(array_keys(Klien::PROTOKOL))],
            'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._:\-]+$/'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'username' => ['nullable', 'string', 'max:150'],
            'password' => ['nullable', 'string', 'max:1000'],
            'folder_awal' => ['nullable', 'string', 'max:255'],
            'nama_akun' => ['nullable', 'string', 'max:100'],
        ], ['host.regex' => __('IP Address / Hostname tidak valid. Tulis tanpa ftp:// dan tanpa nama folder.')], ['host' => __('IP Address / Hostname'), 'port' => 'Port', 'nama_akun' => __('Nama akun')]);

        $atur = [
            'protokol' => $isi['protokol'],
            'host' => $isi['host'],
            'port' => (int) ($isi['port'] ?? Klien::PORT[$isi['protokol']]),
            'username' => $isi['username'] ?? '',
            'password' => $isi['password'] ?? '',
            'pasif' => $request->boolean('pasif'),
        ];
        $akun = empty($isi['akun_id']) ? null : FtpAkun::find($isi['akun_id']);
        $nama = $isi['nama_akun'] ?? Str::limit("{$atur['username']}@{$atur['host']}", 100, '');
        $simpan = $request->boolean('simpan');
        if ($simpan && FtpAkun::where('nama', $nama)->whereKeyNot($akun?->id)->exists()) {
            return $this->gagal(__('Nama akun ":a" sudah dipakai. Pakai nama lain.', ['a' => $nama]));
        }
        if ($akun && $atur['password'] === '') {
            // Password tersimpan hanya boleh dikirim ke server yang sama dengan saat disimpan.
            if ($akun->only('protokol', 'host', 'port', 'username') != collect($atur)->only('protokol', 'host', 'port', 'username')->all()) {
                return $this->gagal(__('Data servernya diubah, jadi password-nya perlu diisi lagi.'));
            }
            if (($atur['password'] = $akun->bukaPassword()) === null) {
                return $this->gagal(__('Password tersimpan tidak dapat dibuka. Isi password-nya lagi lalu simpan ulang akunnya.'));
            }
        }

        return $this->jalankan(function () use ($request, $isi, $atur, $akun, $nama, $simpan) {
            $ftp = $this->klien($atur);
            $folder = empty($isi['folder_awal']) ? $ftp->folderAwal() : Klien::alamat($isi['folder_awal']);
            $daftar = $ftp->isi($folder);
            if ($simpan) {
                $akun ??= new FtpAkun(['dibuat_oleh' => $request->user()->name]);
                $akun->fill(['nama' => $nama, 'folder_awal' => $isi['folder_awal'] ?? null, 'password' => Crypt::encryptString($atur['password'])] + $atur)->save();
            }
            $sambungan = $atur + ['awal' => $folder, 'akun_id' => $akun?->id];
            $this->ingat($request, $sambungan);

            return [
                'pesan' => $simpan ? __('Terhubung ke :a. Akun ":b" disimpan.', ['a' => $atur['host'], 'b' => $nama]) : __('Terhubung ke :a.', ['a' => $atur['host']]),
                'sambungan' => collect($sambungan)->except('password'),
                'folder' => $folder,
                'isi' => $daftar,
                'akun' => FtpAkun::daftar(),
            ];
        });
    }

    public function putus(Request $request): JsonResponse
    {
        Cache::forget($this->kunci($request));

        return $this->jawab(['pesan' => __('Koneksi FTP diputus.')]);
    }

    public function isi(Request $request): JsonResponse
    {
        return $this->jalankan(function () use ($request) {
            $folder = Klien::alamat($request->string('path')->value());

            return ['folder' => $folder, 'isi' => $this->klien($this->sambungan($request))->isi($folder)];
        });
    }

    public function buatFolder(Request $request): JsonResponse
    {
        $nama = Unggahan::namaAman($request->string('nama')->value());
        if ($nama === '') {
            return $this->gagal(__('Nama tidak valid.'));
        }

        return $this->jalankan(function () use ($request, $nama) {
            $this->klien($this->sambungan($request))->buatFolder(Klien::gabung($request->string('path')->value(), $nama));

            return ['pesan' => __('Folder ":a" dibuat.', ['a' => $nama])];
        });
    }

    public function gantiNama(Request $request): JsonResponse
    {
        $dari = Klien::alamat($request->string('path')->value());
        $nama = Unggahan::namaAman($request->string('nama')->value());
        if ($nama === '' || $dari === '/') {
            return $this->gagal(__('Nama tidak valid.'));
        }

        return $this->jalankan(function () use ($request, $dari, $nama) {
            $this->klien($this->sambungan($request))->gantiNama($dari, Klien::gabung(Klien::induk($dari), $nama));

            return ['pesan' => __('Nama diganti menjadi ":a".', ['a' => $nama])];
        });
    }

    /** Bisa banyak sekaligus: item[] = {path, folder}. */
    public function hapus(Request $request): JsonResponse
    {
        $item = $request->validate(['item' => ['required', 'array', 'max:5000'], 'item.*.path' => ['required', 'string'], 'item.*.folder' => ['required', 'boolean']])['item'];

        return $this->jalankan(function () use ($request, $item) {
            $ftp = $this->klien($this->sambungan($request));
            foreach ($item as $i) {
                $ftp->hapus($i['path'], (bool) $i['folder']);
            }

            return ['pesan' => count($item) === 1 ? __('":a" dihapus.', ['a' => Klien::nama($item[0]['path'])]) : __(':n item dihapus.', ['n' => count($item)])];
        });
    }

    /** Dibuka sebagai tautan biasa, jadi galatnya kembali ke halaman dengan pesan. */
    public function unduh(Request $request): BinaryFileResponse|RedirectResponse
    {
        $asal = Klien::alamat($request->string('path')->value());
        $lokal = Unggahan::berkasBaru();
        $jawaban = $this->jalankan(function () use ($request, $asal, $lokal) {
            Unggahan::bersihkan();
            $this->klien($this->sambungan($request))->unduh($asal, $lokal);

            return [];
        });
        if (! $jawaban->isOk()) {
            @unlink($lokal);

            return to_route('ftp-client', ['folder' => Klien::induk($asal)])->with('gagal', $jawaban->getData()->message);
        }

        return response()->download($lokal, Unggahan::namaAman(Klien::nama($asal)), ['Content-Type' => 'application/octet-stream'])->deleteFileAfterSend();
    }

    /** Satu potongan file. Setelah potongan terakhir diterima, filenya dikirim ke server FTP (ZIP: dibongkar dulu kalau diminta). */
    public function unggah(Request $request): JsonResponse
    {
        $request->validate([
            'id' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'mulai' => ['required', 'integer', 'min:0'],
            'ukuran' => ['required', 'integer', 'min:0'],
            'jalur' => ['required', 'string', 'max:4000'],
            'potongan' => ['required', 'file'],
        ]);
        $jalur = Unggahan::jalurAman($request->string('jalur')->value());
        if ($jalur === '') {
            return $this->gagal(__('Nama tidak valid.'));
        }
        $berkas = Unggahan::folder().'/'.hash('sha256', $this->kunci($request).$request->input('id'));

        return $this->jalankan(function () use ($request, $jalur, $berkas) {
            $sambungan = $this->sambungan($request) ?? throw $this->belumTerhubung();
            $lanjut = false;
            try {
                if ($request->integer('mulai') === 0) {
                    Unggahan::bersihkan();
                }
                if (Unggahan::tambah($berkas, $request->file('potongan')->getPathname(), $request->integer('mulai')) < $request->integer('ukuran')) {
                    $lanjut = true; // potongan berikutnya masih memerlukan berkasnya

                    return ['lanjut' => true];
                }
                $tujuan = Klien::gabung($request->string('path')->value(), $jalur);
                $ftp = $this->klien($sambungan);
                if ($request->boolean('bongkar') && str_ends_with(strtolower($jalur), '.zip')) {
                    return ['pesan' => __(':n file dari ZIP diunggah.', ['n' => Unggahan::zip($ftp, $berkas, substr($tujuan, 0, -4))])];
                }
                $ftp->unggah($berkas, $tujuan);

                return ['pesan' => __('Terunggah.')];
            } finally {
                if (! $lanjut) {
                    @unlink($berkas);
                }
            }
        });
    }

    public function hapusAkun(FtpAkun $akun): JsonResponse
    {
        $akun->delete();

        return $this->jawab(['pesan' => __('Akun ":a" dihapus.', ['a' => $akun->nama]), 'akun' => FtpAkun::daftar()]);
    }

    /** Kunci acak milik sesi ini; hilang bersama sesinya saat keluar. */
    private function kunci(Request $request): string
    {
        $sesi = $request->session();
        if (! $sesi->has('ftp')) {
            $sesi->put('ftp', Str::random(40));
        }

        return 'ftp:'.$request->user()->id.':'.$sesi->get('ftp');
    }

    private function ingat(Request $request, array $sambungan): void
    {
        Cache::put($this->kunci($request), Crypt::encrypt($sambungan), now()->addMinutes((int) config('session.lifetime')));
    }

    private function sambungan(Request $request): ?array
    {
        $isi = Cache::get($this->kunci($request));
        if (! $isi) {
            return null;
        }
        $sambungan = Crypt::decrypt($isi);
        $this->ingat($request, $sambungan); // berlaku lagi selama masih dipakai

        return $sambungan;
    }

    private function klien(?array $sambungan): Klien
    {
        return app()->makeWith(Klien::class, ['atur' => $sambungan ?? throw $this->belumTerhubung()])->sambung();
    }

    private function belumTerhubung(): GalatFtp
    {
        return new GalatFtp(__('Belum terhubung ke server FTP. Hubungkan dulu.'), 409);
    }

    private function jalankan(Closure $kerja): JsonResponse
    {
        set_time_limit(0);
        try {
            return $this->jawab($kerja());
        } catch (GalatFtp $e) {
            return $this->gagal($e->getMessage(), $e->getCode() ?: 422);
        } catch (Throwable $e) { // sambungannya putus di tengah jalan
            report($e);

            return $this->gagal(__('Koneksi ke server FTP bermasalah. Coba lagi.'));
        }
    }

    /** Nama file di server lama belum tentu UTF-8. */
    private function jawab(array $isi, int $kode = 200): JsonResponse
    {
        return response()->json($isi, $kode, options: JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    }

    private function gagal(string $pesan, int $kode = 422): JsonResponse
    {
        return $this->jawab(['message' => $pesan], $kode);
    }
}
