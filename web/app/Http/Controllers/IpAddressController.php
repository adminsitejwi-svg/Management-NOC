<?php

namespace App\Http\Controllers;

use App\Models\IpHost;
use App\Models\IpJudul;
use App\Models\IpSubJudul;
use App\Models\IpSubnet;
use App\Services\IpAddress\ImporHostname;
use App\Services\IpAddress\Subnet;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * Data Teknis > Data IP Address: Perusahaan > Judul > Sub Judul (boleh bertingkat) > Subnet > Hostname.
 * Data dan aturannya sama dengan Data IP Public di portal dev.jwi.id; tampilannya sengaja dibuat berbeda (js/ip-address.js).
 */
class IpAddressController extends Controller
{
    public const PERUSAHAAN = [
        'PT JURAGAN WIFI INDONESIA',
        'PT ANAGRAM DATA TEKNOLOGI',
        'PT NORLEC TELEKOMUNIKASI INDONESIA',
        'PT GENESIS TELEKOMUNIKASI INDONESIA',
    ];

    public function index(Request $request): View
    {
        $urut = fn (Collection $c, string $kolom) => $c->sortBy($kolom, SORT_NATURAL | SORT_FLAG_CASE)->values();

        return view('ip-address', [
            'perusahaan' => self::PERUSAHAAN,
            'judul' => $urut(IpJudul::get(['id', 'perusahaan', 'judul']), 'judul'),
            'sub' => $urut(IpSubJudul::get(['id', 'judul_id', 'parent_id', 'sub_judul']), 'sub_judul'),
            'subnet' => IpSubnet::get(['id', 'judul_id', 'subjudul_id', 'subnet', 'deskripsi'])
                ->sortBy(fn (IpSubnet $s) => Subnet::urutan(Str::before($s->subnet, '/')).$s->subnet, SORT_STRING)->values()
                ->map(fn (IpSubnet $s) => $s->toArray() + Subnet::info($s->subnet)),
            'host' => IpHost::get(['id', 'subnet_id', 'ip_address', 'hostname', 'deskripsi'])->sortBy(fn (IpHost $h) => Subnet::urutan($h->ip_address), SORT_STRING)->values(),
            // Ditolak server: pop up-nya dibuka lagi dengan isian terakhir.
            'lama' => session()->has('errors') ? array_filter(Arr::only($request->old(), ['jenis', 'id', 'perusahaan', 'judul', 'judul_id', 'parent_id', 'sub_judul', 'subjudul_id', 'subnet', 'subnet_id', 'ip_address', 'hostname', 'deskripsi']), is_string(...)) : null,
        ]);
    }

    // ---------- Judul ----------

    public function simpanJudul(Request $request, ?IpJudul $judul = null): RedirectResponse
    {
        $this->rapikan($request, 'judul');
        $isi = $request->validate([
            'perusahaan' => ['required', Rule::in(self::PERUSAHAAN)],
            'judul' => ['required', 'string', 'max:150', Rule::unique(IpJudul::class)->where('perusahaan', $request->input('perusahaan'))->ignore($judul)],
        ], ['judul.unique' => __('Judul ini sudah ada di perusahaan tersebut.')], ['perusahaan' => __('Perusahaan'), 'judul' => __('Judul')]);

        return $this->simpan($judul ?? new IpJudul, $isi, 'judul', __('Judul'), $isi['judul']);
    }

    public function hapusJudul(IpJudul $judul): RedirectResponse
    {
        if (IpSubJudul::where('judul_id', $judul->id)->exists() || IpSubnet::where('judul_id', $judul->id)->exists()) {
            return to_route('ip-address', ['judul' => $judul->id])->with('gagal', __('Judul masih dipakai Sub Judul / Subnet, hapus data tersebut dulu.'));
        }
        $judul->delete();

        return to_route('ip-address', ['perusahaan' => $judul->perusahaan])->with('sukses', __(':jenis :x berhasil dihapus.', ['jenis' => __('Judul'), 'x' => $judul->judul]));
    }

    // ---------- Sub Judul ----------

    public function simpanSub(Request $request, ?IpSubJudul $sub = null): RedirectResponse
    {
        $this->rapikan($request, 'sub_judul');
        $induk = is_numeric($request->input('parent_id')) ? IpSubJudul::find($request->input('parent_id')) : null;
        $isi = $request->validate([
            'judul_id' => ['required', 'integer', Rule::exists(IpJudul::class, 'id')],
            'parent_id' => ['nullable', 'integer', function (string $a, mixed $v, Closure $gagal) use ($request, $induk, $sub) {
                $pesan = match (true) {
                    ! $induk => 'Induk Sub Judul tidak ditemukan.',
                    $induk->judul_id !== (int) $request->input('judul_id') => 'Induk Sub Judul harus berada di Judul yang sama.',
                    $sub && in_array($induk->id, $this->turunan($sub->id), true) => 'Induk Sub Judul tidak boleh sub judul itu sendiri atau turunannya.',
                    default => null,
                };
                $pesan && $gagal(__($pesan));
            }],
            'sub_judul' => ['required', 'string', 'max:150', Rule::unique(IpSubJudul::class)->where('judul_id', $request->input('judul_id'))->where('parent_id', $induk?->id)->ignore($sub)],
        ], ['sub_judul.unique' => __('Sub Judul ini sudah ada di tempat tersebut.')], ['judul_id' => __('Judul'), 'parent_id' => __('Induk Sub Judul'), 'sub_judul' => __('Sub Judul')]);
        $isi['parent_id'] ??= null;

        return DB::transaction(function () use ($sub, $isi) {
            if ($sub && $sub->judul_id !== (int) $isi['judul_id']) { // pindah judul: semua isinya ikut
                $semua = $this->turunan($sub->id);
                IpSubJudul::whereKey($semua)->whereKeyNot($sub->id)->update(['judul_id' => $isi['judul_id']]);
                IpSubnet::whereIn('subjudul_id', $semua)->update(['judul_id' => $isi['judul_id']]);
            }

            return $this->simpan($sub ?? new IpSubJudul, $isi, 'sub', __('Sub Judul'), $isi['sub_judul']);
        });
    }

    public function hapusSub(IpSubJudul $sub): RedirectResponse
    {
        $gagal = match (true) {
            IpSubJudul::where('parent_id', $sub->id)->exists() => 'Sub Judul masih punya Sub Judul di dalamnya, hapus / pindahkan dulu.',
            IpSubnet::where('subjudul_id', $sub->id)->exists() => 'Sub Judul masih dipakai Subnet, hapus / pindahkan subnet tersebut dulu.',
            default => null,
        };
        if ($gagal) {
            return to_route('ip-address', ['sub' => $sub->id])->with('gagal', __($gagal));
        }
        $sub->delete();

        return to_route('ip-address', $sub->parent_id ? ['sub' => $sub->parent_id] : ['judul' => $sub->judul_id])
            ->with('sukses', __(':jenis :x berhasil dihapus.', ['jenis' => __('Sub Judul'), 'x' => $sub->sub_judul]));
    }

    // ---------- Subnet ----------

    public function simpanSubnet(Request $request, ?IpSubnet $subnet = null): RedirectResponse
    {
        if (is_string($request->input('subnet'))) {
            $request->merge(['subnet' => Subnet::rapikan($request->input('subnet')) ?? $request->input('subnet')]);
        }
        $isi = $request->validate([
            'judul_id' => ['required', 'integer', Rule::exists(IpJudul::class, 'id')],
            'subjudul_id' => ['nullable', 'integer', Rule::exists(IpSubJudul::class, 'id')],
            'subnet' => ['bail', 'required', 'string', 'max:50', function (string $a, mixed $v, Closure $gagal) use ($subnet) {
                if (Subnet::rapikan($v) === null) {
                    return $gagal(__('Subnet tidak valid. Gunakan format IP/prefix, contoh 103.10.20.0/29.'));
                }
                $luar = $subnet ? IpHost::where('subnet_id', $subnet->id)->pluck('ip_address')->reject(fn (string $ip) => Subnet::memuat($v, $ip)) : collect();
                if ($luar->isNotEmpty()) {
                    $gagal(__(':n hostname (contoh :ip) berada di luar subnet :x. Pindahkan / hapus hostname tersebut dulu.', ['n' => $luar->count(), 'ip' => $luar->first(), 'x' => $v]));
                }
            }, Rule::unique(IpSubnet::class)->ignore($subnet)],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
        ], ['subnet.unique' => __('Subnet ini sudah terdaftar.')], ['judul_id' => __('Judul'), 'subjudul_id' => __('Sub Judul'), 'subnet' => 'Subnet', 'deskripsi' => __('Keterangan')]);
        $isi += ['subjudul_id' => null, 'deskripsi' => null];
        if ($isi['subjudul_id']) { // judulnya selalu mengikuti sub judul
            $isi['judul_id'] = IpSubJudul::find($isi['subjudul_id'])->judul_id;
        }

        return $this->simpan($subnet ?? new IpSubnet, $isi, 'subnet', 'Subnet', $isi['subnet']);
    }

    public function hapusSubnet(IpSubnet $subnet): RedirectResponse
    {
        if ($n = IpHost::where('subnet_id', $subnet->id)->count()) {
            return to_route('ip-address', ['subnet' => $subnet->id])->with('gagal', __('Subnet masih punya :n hostname, hapus hostname tersebut dulu.', ['n' => $n]));
        }
        $subnet->delete();

        return to_route('ip-address', $subnet->subjudul_id ? ['sub' => $subnet->subjudul_id] : ['judul' => $subnet->judul_id])
            ->with('sukses', __(':jenis :x berhasil dihapus.', ['jenis' => 'Subnet', 'x' => $subnet->subnet]));
    }

    // ---------- Hostname ----------

    public function simpanHost(Request $request, ?IpHost $host = null): RedirectResponse
    {
        $this->rapikan($request, 'hostname');
        if (is_string($ip = $request->input('ip_address'))) {
            $ip = str_replace(' ', '', $ip);
            $request->merge(['ip_address' => filter_var($ip, FILTER_VALIDATE_IP) ? inet_ntop(inet_pton($ip)) : $ip]);
        }
        $subnet = is_numeric($request->input('subnet_id')) ? IpSubnet::find($request->input('subnet_id')) : null;
        // Hasil impor bisa tanpa hostname (hanya description): boleh tetap kosong sewaktu diubah.
        $bolehKosong = $host && $host->hostname === '' && $request->filled('deskripsi');
        $isi = $request->validate([
            'subnet_id' => ['required', 'integer', Rule::exists(IpSubnet::class, 'id')],
            'ip_address' => ['bail', 'required', 'string', 'ip', function (string $a, mixed $ip, Closure $gagal) use ($subnet) {
                if ($subnet && ! Subnet::memuat($subnet->subnet, $ip)) {
                    $gagal(__('IP :ip tidak berada di dalam subnet :x.', ['ip' => $ip, 'x' => $subnet->subnet]));
                } elseif ($subnet && $khusus = Subnet::khusus($subnet->subnet, $ip)) {
                    $gagal(__('IP :ip adalah alamat :x subnet, pilih IP lain.', ['ip' => $ip, 'x' => $khusus]));
                }
            }, Rule::unique(IpHost::class)->where('subnet_id', $subnet?->id)->ignore($host)],
            'hostname' => [$bolehKosong ? 'nullable' : 'required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
        ], [
            'ip_address.ip' => __('IP Address tidak valid, contoh 103.10.20.2.'),
            'ip_address.unique' => __('IP ini sudah dipakai hostname lain di subnet ini.'),
        ], ['subnet_id' => 'Subnet', 'ip_address' => 'IP Address', 'hostname' => 'Hostname', 'deskripsi' => __('Keterangan')]);
        $isi['hostname'] = (string) ($isi['hostname'] ?? '');

        return $this->simpan($host ?? new IpHost, $isi + ['deskripsi' => null], 'subnet', 'Hostname', $isi['hostname'] ?: $isi['ip_address'], (int) $isi['subnet_id']);
    }

    public function hapusHost(IpHost $host): RedirectResponse
    {
        $host->delete();

        return to_route('ip-address', ['subnet' => $host->subnet_id])->with('sukses', __(':jenis :x berhasil dihapus.', ['jenis' => 'Hostname', 'x' => $host->hostname ?: $host->ip_address]));
    }

    /** Impor hostname: aksi=simpan menyimpan, selain itu hanya pratinjau. */
    public function impor(Request $request): JsonResponse
    {
        $request->validate([
            'subnet_id' => ['required', 'integer', Rule::exists(IpSubnet::class, 'id')],
            'berkas' => ['required', 'file', 'extensions:xls,xlsx,csv', 'max:5120'],
        ], [
            'berkas.extensions' => __('File harus berformat Excel (.xls / .xlsx) atau CSV.'),
            'berkas.max' => __('Ukuran file maksimal 5 MB.'),
        ], ['subnet_id' => 'Subnet', 'berkas' => 'File']);
        $subnet = IpSubnet::find($request->input('subnet_id'));
        $berkas = $request->file('berkas');
        try {
            $isi = ImporHostname::baca($berkas->getRealPath(), strtolower($berkas->getClientOriginalExtension()));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['berkas' => $e->getMessage()]);
        }

        $baris = ImporHostname::periksa($isi['baris'], $subnet, $request->input('mode') === 'perbarui');
        $jumlah = array_count_values(array_column($baris, 'status')) + ['baru' => 0, 'ubah' => 0, 'lewati' => 0, 'tolak' => 0];

        if ($request->input('aksi') !== 'simpan') {
            $urutan = ['tolak' => 0, 'ubah' => 1, 'lewati' => 2, 'baru' => 3]; // yang bermasalah paling atas
            usort($baris, fn (array $a, array $b) => [$urutan[$a['status']], $a['no']] <=> [$urutan[$b['status']], $b['no']]);

            return response()->json([
                'subnet' => $subnet->subnet,
                'subnet_file' => $isi['subnet'] !== null && ! Subnet::sama($isi['subnet'], $subnet->subnet) ? $isi['subnet'] : null,
                'jumlah' => $jumlah,
                'total' => count($baris),
                'baris' => array_slice($baris, 0, 500),
            ]);
        }
        if ($jumlah['baru'] + $jumlah['ubah'] === 0) {
            throw ValidationException::withMessages(['berkas' => __('Tidak ada hostname yang bisa disimpan dari file ini.')]);
        }
        try {
            ImporHostname::simpan($baris, $subnet);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['berkas' => __('Hostname gagal disimpan, tidak ada data yang berubah. Coba lagi.')]);
        }
        $request->session()->flash('sukses', __('Import hostname ke :x: :baru ditambahkan, :ubah diperbarui, :lewati dilewati, :tolak ditolak.', ['x' => $subnet->subnet] + $jumlah));

        return response()->json(['alamat' => route('ip-address', ['subnet' => $subnet->id])]);
    }

    // ---------- Bersama ----------

    /** Menyimpan lalu membuka tempat datanya. $buka = parameter alamat; $id = isinya kalau bukan data itu sendiri. */
    private function simpan(Model $data, array $isi, string $buka, string $jenis, string $nama, ?int $id = null): RedirectResponse
    {
        $baru = ! $data->exists;
        try {
            $data->fill($isi)->save();
        } catch (UniqueConstraintViolationException) { // didahului akun lain, atau hanya beda huruf besar/kecil
            throw ValidationException::withMessages(['nama' => __(':x sudah ada.', ['x' => $nama])]);
        }

        return to_route('ip-address', [$buka => $id ?? $data->getKey()])
            ->with('sukses', __($baru ? ':jenis :x berhasil ditambahkan.' : ':jenis :x berhasil diperbarui.', ['jenis' => $jenis, 'x' => $nama]));
    }

    /** Spasi ganda di nama dijadikan satu. */
    private function rapikan(Request $request, string $kolom): void
    {
        if (is_string($request->input($kolom))) {
            $request->merge([$kolom => Str::squish($request->input($kolom)) ?: null]);
        }
    }

    /** @return list<int> id sub judul itu dan semua sub judul di dalamnya */
    private function turunan(int $id): array
    {
        $anak = IpSubJudul::pluck('parent_id', 'id');
        $semua = [$id];
        for ($i = 0; $i < count($semua); $i++) {
            array_push($semua, ...array_diff($anak->filter(fn ($induk) => $induk === $semua[$i])->keys()->all(), $semua));
        }

        return $semua;
    }
}
