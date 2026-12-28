<?php

namespace Tests\Feature;

use App\Models\InstallationReport;
use App\Models\Role;
use App\Models\User;
use App\Services\Survei\Dokumen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Alur yang sama dengan Survey Report (nomor, foto, isian bersama) diuji lebih lengkap di SurveyReportTest. */
class InstallationReportTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/installation-report';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-24 05:00:00'); // 12.00 WIB
        config(['session.diam' => 0]);
    }

    private function admin(): static
    {
        return $this->actingAs(User::factory()->administrator()->create());
    }

    private function isi(array $isi = []): array
    {
        return $isi + [
            'perusahaan' => 'PT NORLEC TELEKOMUNIKASI INDONESIA', 'nama_pelanggan' => 'PT Contoh <b>X</b>', 'tipe_bisnis' => 'Corporate', 'alamat' => 'Jl. A No. 1',
            'pic_hp' => 'Budi / 0812-3456', 'email_pelanggan' => 'a@contoh.com', 'tgl_spk' => '2026-12-01', 'no_spk' => 'SPK/1', 'tanggal_pelaksanaan' => '2026-12-20',
            'pelaksana' => 'Teknisi Contoh', 'jenis_layanan' => 'FO', 'layanan' => 'Dedicated 100 Mbps', 'catatan' => "Baris satu\r\nBaris dua",
            'nama_perangkat' => 'ONT Contoh', 'dibuat_oleh' => 'Ani', 'diketahui_oleh' => 'Joko',
        ];
    }

    private function instalasi(array $isi = []): InstallationReport
    {
        $this->post(self::ALAMAT, $this->isi($isi))->assertSessionHasNoErrors()->assertRedirect(self::ALAMAT);

        return InstallationReport::latest('id')->first();
    }

    public function test_hak_akses(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        // Punya Survey Report belum berarti boleh membuka Installation Report.
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['dashboard', 'survey-report']]);
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($user)->get(self::ALAMAT)->assertRedirect('/dashboard');
        $this->post(self::ALAMAT, $this->isi())->assertForbidden();
        $role->update(['halaman' => ['installation-report']]);
        $this->actingAs($user->fresh())->get(self::ALAMAT)->assertOk()->assertSee('Installation Report');
        $this->get('/menu/installation-report')->assertRedirect(self::ALAMAT);
    }

    public function test_halaman_dua_bahasa(): void
    {
        $this->admin();
        $l = $this->instalasi();
        foreach (['', '/tambah', "/{$l->id}", "/{$l->id}/ubah"] as $x) {
            $this->withCookie('bahasa', 'en')->get(self::ALAMAT.$x)->assertOk()->assertDontSee('Kembali')->assertDontSee('Tambah')->assertDontSee('Kirim Email')->assertDontSee('Survey ID');
            $this->withCookie('bahasa', 'id')->get(self::ALAMAT.$x)->assertOk();
        }
        $this->get(self::ALAMAT.'?tampil=bulan-ini')->assertOk()->assertViewHas('baris', fn ($b) => $b->count() === 1);
        $this->get(self::ALAMAT.'?tampil[]=x')->assertOk();
        $this->get(self::ALAMAT.'/999')->assertNotFound();
        $this->get(self::ALAMAT.'/99999999999999999999')->assertNotFound();
    }

    public function test_tambah_ubah_hapus(): void
    {
        $this->admin()->get(self::ALAMAT.'/tambah')->assertSee('INS-24/12/2026-001');
        $l = $this->instalasi();
        $this->assertSame(['INS-24/12/2026-001', 'Budi / 0812-3456', "Baris satu\nBaris dua", 'ONT Contoh', 'Ani', 'Joko'],
            [$l->install_id, $l->pic_hp, $l->catatan, $l->nama_perangkat, $l->dibuat_oleh, $l->diketahui_oleh]);

        $this->put(self::ALAMAT."/{$l->id}", $this->isi(['jenis_layanan' => 'Dll', 'jenis_layanan_lain' => 'Radio', 'diketahui_oleh' => '', 'install_id' => 'X']))->assertSessionHasNoErrors();
        $this->assertSame(['Radio', null, 'INS-24/12/2026-001'], [$l->fresh()->jenis_layanan, $l->fresh()->diketahui_oleh, $l->fresh()->install_id]);
        $this->get(self::ALAMAT."/{$l->id}/ubah")->assertSee('value="Radio"', false);
        $this->delete(self::ALAMAT."/{$l->id}")->assertSessionHas('sukses');
        $this->assertSame(0, InstallationReport::count());
    }

    public function test_isian_salah(): void
    {
        $this->admin();
        $this->post(self::ALAMAT, [])->assertSessionHasErrors(['perusahaan', 'nama_pelanggan', 'tipe_bisnis', 'alamat', 'tanggal_pelaksanaan', 'pelaksana', 'jenis_layanan', 'layanan']);
        $this->from(self::ALAMAT.'/tambah')->followingRedirects()->post(self::ALAMAT, $this->isi(['email_pelanggan' => 'salah', 'pic_hp' => ['x']]))
            ->assertOk()->assertSee('galat-email_pelanggan', false)->assertSee('aria-invalid', false);
        $this->assertSame(0, InstallationReport::count());
    }

    public function test_foto_dokumen_dan_pdf(): void
    {
        $this->admin();
        $l = $this->instalasi(['lampiran' => [UploadedFile::fake()->image('a.png', 300, 200)], 'ket_baru' => ['Hasil speedtest']]);
        $foto = $l->lampiran[0]['file'];
        Storage::disk('local')->assertExists("instalasi/{$foto}");
        $this->get(self::ALAMAT."/{$l->id}/foto/{$foto}")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get("/survey-report/{$l->id}/foto/{$foto}")->assertNotFound();

        $this->withCookie('bahasa', 'en')->get(self::ALAMAT."/{$l->id}")->assertOk()->assertSee('background:#04619C', false)->assertDontSee('<b>X</b>', false)
            ->assertSeeInOrder(['INSTALLATION REPORT', '1. DATA PELANGGAN', 'PT Contoh <b>X</b>', 'Budi / 0812-3456', '01 Desember 2026 / SPK/1', '20 Desember 2026', 'Teknisi Contoh', '2. KETERANGAN INSTALASI', 'Dedicated 100 Mbps',
                '3. INTERFACE PARAMETER', 'ONT Contoh', 'Dibuat Oleh', '( Ani )', '( Joko )', '6. LAMPIRAN TESTLINK', 'Hasil speedtest']);
        $isi = $this->get(self::ALAMAT."/{$l->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF', $isi);
        $this->assertStringContainsString('/Encrypt', $isi);
        $this->assertSame('INS-24-12-2026-001.pdf', Dokumen::namaFile($l));
        $this->delete(self::ALAMAT."/{$l->id}");
        Storage::disk('local')->assertMissing("instalasi/{$foto}");
    }
}
