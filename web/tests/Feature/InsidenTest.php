<?php

namespace Tests\Feature;

use App\Models\LaporanInsiden;
use App\Models\Role;
use App\Models\User;
use App\Services\Insiden\Surat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class InsidenTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/incident-management';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-19 05:00:00'); // 12.00 WIB
        config(['session.diam' => 0]);
    }

    private function admin(): static
    {
        return $this->actingAs(User::factory()->administrator()->create());
    }

    private function isi(array $isi = []): array
    {
        return $isi + [
            'pelanggan' => 'PT. Contoh Pelanggan', 'perusahaan' => 'PT Juragan Wifi Indonesia', 'status' => 'Resolved', 'nama_head' => 'Kepala Contoh',
            'baris' => [
                ['waktu' => '2026-05-21T08:05', 'informasi' => 'NOC cek <b>link</b>'],
                ['waktu' => '2026-06-01T00:42', 'informasi' => "Allow IP\r\n 1  * * *"],
            ],
        ];
    }

    private function laporan(array $isi = []): LaporanInsiden
    {
        $this->post(self::ALAMAT, $this->isi($isi))->assertRedirect(self::ALAMAT)->assertSessionHasNoErrors();

        return LaporanInsiden::latest('id')->first();
    }

    public function test_hak_akses(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['dashboard', 'incident-management']]);
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($user)->get(self::ALAMAT)->assertRedirect('/dashboard');
        $this->post(self::ALAMAT, $this->isi())->assertForbidden();

        $role->update(['halaman' => ['manajemen-insiden']]);
        $this->actingAs($user->fresh())->get(self::ALAMAT)->assertOk();
        $this->get('/menu/incident-management')->assertRedirect(self::ALAMAT);
    }

    public function test_halaman_dua_bahasa(): void
    {
        $this->admin();
        $l = $this->laporan();
        foreach (['', '/tambah', "/{$l->id}", "/{$l->id}/ubah"] as $x) {
            $this->withCookie('bahasa', 'en')->get(self::ALAMAT.$x)->assertOk()->assertDontSee('Kembali')->assertDontSee('Semua')->assertDontSee('Riwayat')->assertDontSee('Tambah');
            $this->withCookie('bahasa', 'id')->get(self::ALAMAT.$x)->assertOk();
        }
        $this->get(self::ALAMAT.'?tampil[]=x')->assertOk();
        $this->get(self::ALAMAT.'/999')->assertNotFound();
    }

    public function test_tambah_ubah_hapus(): void
    {
        $this->admin()->get(self::ALAMAT.'/tambah')->assertSee('IR-19/12/2026-001');
        $l = $this->laporan();
        $this->assertSame('IR-19/12/2026-001', $l->nomor);
        $this->assertSame('2026-05-31 17:42:00', $l->baris[1]->waktu->format('Y-m-d H:i:s'));
        $this->assertSame("Allow IP\n 1  * * *", $l->baris[1]->informasi);
        $this->assertSame('IR-19/12/2026-002', $this->laporan()->nomor);

        // Baris dipindah dan dihapus di form: urutan kiriman yang dipakai.
        $this->put(self::ALAMAT."/{$l->id}", $this->isi(['pelanggan' => 'PT Baru', 'baris' => [7 => ['waktu' => '2026-06-02T10:00', 'informasi' => 'B'], 3 => ['waktu' => '2026-06-01T10:00', 'informasi' => 'A']]]))->assertSessionHasNoErrors();
        $this->assertSame(['B', 'A'], $l->fresh()->baris->pluck('informasi')->all());
        $this->assertSame(['PT Baru', 'IR-19/12/2026-001'], [$l->fresh()->pelanggan, $l->fresh()->nomor]);
        $this->get(self::ALAMAT."/{$l->id}/ubah")->assertSee('value="2026-06-02T10:00"', false);

        $this->delete(self::ALAMAT."/{$l->id}")->assertSessionHas('sukses');
        $this->assertSame([1, 2], [DB::table('insiden_laporan')->count(), DB::table('insiden_baris')->count()]);

        // Nomor urut kembali ke 001 di bulan berikutnya.
        $this->travelTo('2026-12-31 18:00:00');
        $this->assertSame('IR-01/01/2027-001', LaporanInsiden::nomorBaru());
    }

    public function test_dashboard_mengambil_insiden_terbuka_dan_kronologinya(): void
    {
        $buka = LaporanInsiden::create(['nomor' => 'IR-1', 'pelanggan' => 'PT Masih Down', 'perusahaan' => 'PT Juragan Wifi Indonesia', 'nama_head' => 'Head', 'status' => 'Pending']);
        $buka->baris()->create(['urutan' => 1, 'waktu' => '2026-12-20 02:00:00', 'informasi' => '<b>Kabel putus</b>']);
        $selesai = LaporanInsiden::create(['nomor' => 'IR-2', 'pelanggan' => 'PT Sudah Normal', 'status' => 'Resolved'] + $buka->only('perusahaan', 'nama_head'));
        foreach (range(1, 12) as $n) {
            $selesai->baris()->create(['urutan' => $n, 'waktu' => "2026-12-21 {$n}:00:00", 'informasi' => "Catatan ke-{$n}."]);
        }

        // Setiap status tetap ikut walau catatan status lain lebih baru.
        $this->admin()->get('/dashboard')->assertOk()->assertSee('<strong>1</strong> <span>Insiden terbuka</span>', false)
            ->assertSeeInOrder(['Catatan ke-12.', 'Catatan ke-3.', 'PT Masih Down', '<b>Kabel putus</b>', 'Pending', '20 Des 2026, 09:00'])->assertDontSee('Catatan ke-2.')
            ->assertSeeInOrder(['<option>On Progress</option>', '<option>Monitoring</option>', '<option>Pending</option>', '<option>Resolved</option>', 'data-jenis="Resolved"', 'data-jenis="Pending"'], false);

        $tamu = User::factory()->create(['role_id' => Role::create(['nama' => 'Tamu', 'admin' => false, 'bawaan' => false, 'halaman' => ['dashboard']])->id]);
        $this->actingAs($tamu)->get('/dashboard')->assertOk()->assertSee('belum diberi akses ke Manajemen Insiden')->assertDontSee('PT Masih Down');
    }

    public function test_isian_salah(): void
    {
        $this->admin();
        $this->post(self::ALAMAT, [])->assertSessionHasErrors(['pelanggan', 'perusahaan', 'status', 'nama_head', 'baris']);
        $this->post(self::ALAMAT, $this->isi(['baris' => 'x', 'perusahaan' => 'PT Lain', 'status' => 'X']))->assertSessionHasErrors(['perusahaan', 'status', 'baris']);
        $this->from(self::ALAMAT.'/tambah')->followingRedirects()
            ->post(self::ALAMAT, $this->isi(['baris' => [5 => ['waktu' => '21-05-2026', 'informasi' => ''], 6 => 'x', 8 => ['waktu' => ['a'], 'informasi' => ['b']]]]))->assertOk()->assertSee('sla-galat', false);
        $this->assertSame(0, LaporanInsiden::count());
    }

    public function test_tanda_tangan(): void
    {
        $this->admin();
        $php = UploadedFile::fake()->createWithContent('ttd.png', '<?php echo 1;');
        $this->post(self::ALAMAT, $this->isi(['tanda_tangan' => $php]))->assertSessionHasErrors('tanda_tangan');

        $l = $this->laporan(['tanda_tangan' => UploadedFile::fake()->image('ttd.png', 300, 200)]);
        Storage::disk('local')->assertExists($lama = $l->tanda_tangan);
        $this->get(self::ALAMAT."/{$l->id}")->assertSee('Tanda tangan Kepala Contoh');

        // Tanpa memilih gambar baru, tanda tangannya tetap.
        $this->put(self::ALAMAT."/{$l->id}", $this->isi())->assertSessionHasNoErrors();
        Storage::disk('local')->assertExists($lama);
        $this->put(self::ALAMAT."/{$l->id}", $this->isi(['tanda_tangan' => UploadedFile::fake()->image('baru.jpg')]));
        Storage::disk('local')->assertMissing($lama)->assertExists($baru = $l->fresh()->tanda_tangan);
        $this->put(self::ALAMAT."/{$l->id}", $this->isi(['hapus_tanda_tangan' => 1]));
        Storage::disk('local')->assertMissing($baru);
        $this->assertNull($l->fresh()->tanda_tangan);
    }

    public function test_surat_dan_pdf(): void
    {
        $this->admin();
        foreach (Surat::PERUSAHAAN as $nama => $p) {
            $l = $this->laporan(['perusahaan' => $nama]);
            $this->withCookie('bahasa', 'en')->get(self::ALAMAT."/{$l->id}")->assertOk()
                ->assertSeeInOrder(["{$nama} ({$p['merek']})", 'MTH Square Lantai 2 No.219', 'Jl. MT Haryono Kav 10 Bidara Cina Jatinegara', 'Incident Report PT. Contoh Pelanggan', 'Tanggal Report', 'Informasi',
                    '08:05 WIB 21 Mei 2026', 'NOC cek <b>link</b>', '00:42 WIB 01 Juni 2026', 'PT. '.substr($nama, 3)." ({$p['merek']})", 'Kepala Contoh', 'Head Of NOC'])
                ->assertDontSee('<b>link</b>', false);
        }
        $isi = $this->get(self::ALAMAT."/{$l->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF', $isi);
        $this->assertStringContainsString('/Encrypt', $isi);
    }

    public function test_stempel_mengikuti_perusahaan(): void
    {
        $this->admin()->get(self::ALAMAT.'/tambah')->assertSee('name="stempel" value="1" checked', false);
        $l = $this->laporan(['stempel' => '1', 'perusahaan' => 'PT RTIGA Global Media']);
        $this->get(self::ALAMAT."/{$l->id}")->assertSee('Stempel PT RTIGA Global Media');
        $this->put(self::ALAMAT."/{$l->id}", $this->isi(['stempel' => '1', 'perusahaan' => 'PT Genezis Mitra Technology']));
        $this->get(self::ALAMAT."/{$l->id}")->assertSee('Stempel PT Genezis Mitra Technology')->assertDontSee('Stempel PT RTIGA');
        $this->put(self::ALAMAT."/{$l->id}", $this->isi(['stempel' => '0']));
        $this->assertFalse($l->fresh()->stempel);
        $this->get(self::ALAMAT."/{$l->id}")->assertDontSee('Stempel PT');
        $this->get(self::ALAMAT."/{$l->id}/ubah")->assertDontSee('name="stempel" value="1" checked', false);
    }

    public function test_latar_tanda_tangan_tembus_pandang(): void
    {
        $g = imagecreatetruecolor(300, 200);
        imagefill($g, 0, 0, 0xFFFFFF);
        imagefilledrectangle($g, 100, 50, 199, 69, 0x000080);
        imagesetpixel($g, 150, 60, 0xFFFFFF);
        ob_start();
        imagepng($g);
        Storage::disk('local')->put('insiden/x.png', ob_get_clean());
        $hasil = Surat::tandaTangan(new LaporanInsiden(['tanda_tangan' => 'insiden/x.png']));
        $this->assertSame([100, 20], [$hasil['lebar'], $hasil['tinggi']]);
        $g = imagecreatefromstring(base64_decode(Str::after($hasil['src'], 'base64,')));
        $this->assertSame([0x000080, 127], [imagecolorat($g, 0, 0), imagecolorat($g, 50, 10) >> 24]);
        $this->assertNull(Surat::tandaTangan(new LaporanInsiden(['tanda_tangan' => 'insiden/hilang.png'])));
    }
}
