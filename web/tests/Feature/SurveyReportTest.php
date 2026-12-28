<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SurveyReport;
use App\Models\User;
use App\Services\DaftarEmail;
use App\Services\Survei\Dokumen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SurveyReportTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/survey-report';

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
            'perusahaan' => 'PT JURAGAN WIFI INDONESIA', 'nama_pelanggan' => 'PT  Contoh <b>X</b>', 'tipe_bisnis' => 'Corporate', 'alamat' => "Jl. A\r\nNo. 1",
            'telepon' => '0812-3456', 'email_pelanggan' => 'a@contoh.com, b@contoh.com', 'tgl_spk' => '2026-12-01', 'no_spk' => 'SPK/1', 'tanggal_pelaksanaan' => '2026-12-20',
            'jenis_layanan' => 'FO', 'layanan' => 'Manage Service', 'catatan' => "1) Lantai 6\n\n- 25 Unit\n5.8 GHz", 'resume' => 'Layak dipasang', 'pelaksana' => 'Teknisi Contoh',
            'rek_internal' => ['', 'Tarik kabel', ''], 'rek_klien' => ['', '', 'Siapkan rak'],
        ];
    }

    private function survei(array $isi = []): SurveyReport
    {
        $this->post(self::ALAMAT, $this->isi($isi))->assertSessionHasNoErrors()->assertRedirect(self::ALAMAT);

        return SurveyReport::latest('id')->first();
    }

    public function test_hak_akses(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['dashboard']]);
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($user)->get(self::ALAMAT)->assertRedirect('/dashboard');
        $this->post(self::ALAMAT, $this->isi())->assertForbidden();
        $role->update(['halaman' => ['survey-report']]);
        $this->actingAs($user->fresh())->get(self::ALAMAT)->assertOk()->assertSee('Survey Report');
        $this->get('/menu/survey-report')->assertRedirect(self::ALAMAT);
    }

    public function test_halaman_dua_bahasa(): void
    {
        $this->admin();
        $s = $this->survei();
        foreach (['', '/tambah', "/{$s->id}", "/{$s->id}/ubah"] as $x) {
            $this->withCookie('bahasa', 'en')->get(self::ALAMAT.$x)->assertOk()->assertDontSee('Kembali')->assertDontSee('Riwayat')->assertDontSee('Tambah')->assertDontSee('Pelanggan"', false);
            $this->withCookie('bahasa', 'id')->get(self::ALAMAT.$x)->assertOk();
        }
        foreach (['bulan-ini', 'x'] as $t) {
            $this->get(self::ALAMAT."?tampil={$t}")->assertOk()->assertViewHas('baris', fn ($b) => $b->count() === 1);
        }
        $this->get(self::ALAMAT.'?tampil[]=x')->assertOk();
        $this->get(self::ALAMAT.'/999')->assertNotFound();
    }

    public function test_tambah_ubah_hapus(): void
    {
        $this->admin()->get(self::ALAMAT.'/tambah')->assertSee('SVR-24/12/2026-001');
        $s = $this->survei();
        $this->assertSame(['SVR-24/12/2026-001', 'PT Contoh <b>X</b>', "Jl. A\nNo. 1", [['Tarik kabel', ''], ['', 'Siapkan rak']], null],
            [$s->survey_id, $s->nama_pelanggan, $s->alamat, $s->rekomendasi, $s->lampiran]);
        $this->assertSame(['Lantai 6', '25 Unit', '5.8 GHz'], $s->poin('catatan'));

        $lain = $this->survei(['tipe_bisnis' => 'Dll', 'tipe_bisnis_lain' => 'Sekolah', 'jenis_layanan' => 'Dll', 'jenis_layanan_lain' => 'Radio']);
        $this->assertSame(['SVR-24/12/2026-002', 'Sekolah', 'Radio'], [$lain->survey_id, $lain->tipe_bisnis, $lain->jenis_layanan]);
        $this->get(self::ALAMAT."/{$lain->id}/ubah")->assertSee('value="Sekolah"', false)->assertSee('value="Radio"', false);

        $this->put(self::ALAMAT."/{$s->id}", $this->isi(['nama_pelanggan' => 'PT Baru', 'rek_internal' => [], 'rek_klien' => []]))->assertSessionHasNoErrors();
        $this->assertSame(['PT Baru', 'SVR-24/12/2026-001', null], [$s->fresh()->nama_pelanggan, $s->fresh()->survey_id, $s->fresh()->rekomendasi]);
        $this->delete(self::ALAMAT."/{$s->id}")->assertSessionHas('sukses');
        $this->assertSame(1, SurveyReport::count());

        // Nomor urut kembali ke 001 di bulan berikutnya (WIB).
        $this->travelTo('2026-12-31 18:00:00');
        $this->assertSame('SVR-01/01/2027-001', SurveyReport::nomorBaru());
    }

    public function test_isian_salah(): void
    {
        $this->admin();
        $this->post(self::ALAMAT, [])->assertSessionHasErrors(['perusahaan', 'nama_pelanggan', 'tipe_bisnis', 'alamat', 'tanggal_pelaksanaan', 'jenis_layanan', 'layanan']);
        $salah = $this->isi(['perusahaan' => 'PT Lain', 'tipe_bisnis' => 'Dll', 'telepon' => 'abc', 'email_pelanggan' => 'a@b.co, salah', 'nama_pelanggan' => ['x'], 'rek_internal' => [['x']], 'rek_klien' => 'x', 'hapus_foto' => [['x']]]);
        $this->post(self::ALAMAT, $salah)->assertSessionHasErrors(['perusahaan', 'tipe_bisnis_lain', 'telepon', 'email_pelanggan', 'nama_pelanggan', 'rek_internal.0', 'rek_klien']);
        $this->from(self::ALAMAT.'/tambah')->followingRedirects()->post(self::ALAMAT, $salah)->assertOk()->assertSee('sla-galat', false);
        $this->assertSame(0, SurveyReport::count());
    }

    public function test_foto(): void
    {
        $this->admin();
        $foto = fn (string $nama) => UploadedFile::fake()->image($nama, 300, 200);
        $this->post(self::ALAMAT, $this->isi(['lampiran' => [UploadedFile::fake()->createWithContent('a.png', '<?php echo 1;')]]))->assertSessionHasErrors('lampiran.0');
        $this->post(self::ALAMAT, $this->isi(['lampiran' => array_fill(0, 11, $foto('a.png'))]))->assertSessionHasErrors('lampiran');
        $this->assertSame([], Storage::disk('local')->files('survei'));

        $s = $this->survei(['lampiran' => [$foto('a.png'), $foto('b.jpg')], 'ket_baru' => ['Server  lama', '']]);
        [$a, $b] = array_column($s->lampiran, 'file');
        $this->assertSame(['Server lama', ''], array_column($s->lampiran, 'ket'));
        $this->get(self::ALAMAT."/{$s->id}/foto/{$a}")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(self::ALAMAT."/{$s->id}/foto/lain.png")->assertNotFound();
        $this->get(self::ALAMAT."/{$this->survei()->id}/foto/{$a}")->assertNotFound();
        $this->get(self::ALAMAT."/{$s->id}")->assertSee('Server lama')->assertSee('data:image/jpeg;base64', false);

        $this->put(self::ALAMAT."/{$s->id}", $this->isi(['hapus_foto' => [$a, '../x'], 'ket_lama' => [$b => 'Tiang'], 'lampiran' => [$foto('c.webp')], 'ket_baru' => ['Baru']]))->assertSessionHasNoErrors();
        $this->assertSame(['Tiang', 'Baru'], array_column($s->fresh()->lampiran, 'ket'));
        Storage::disk('local')->assertMissing("survei/{$a}")->assertExists("survei/{$b}");
        $this->delete(self::ALAMAT."/{$s->id}");
        $this->assertSame([], Storage::disk('local')->files('survei'));
    }

    public function test_dokumen_dan_pdf(): void
    {
        $this->admin();
        foreach (Dokumen::PERUSAHAAN as $nama => $p) {
            $s = $this->survei(['perusahaan' => $nama]);
            $this->withCookie('bahasa', 'en')->get(self::ALAMAT."/{$s->id}")->assertOk()->assertSee("background:{$p['warna']}", false)
                ->assertSeeInOrder(['SURVEY REPORT', '1. DATA CALON PELANGGAN', 'PT Contoh <b>X</b>', '01 Desember 2026 / SPK/1', '20 Desember 2026', '2. KETERANGAN SURVEY', 'Manage Service', 'Lantai 6',
                    'Sisi Internal/Teknisi', 'Tarik kabel', 'Siapkan rak', '3. RESUME/REKOMENDASI', 'Layak dipasang', 'Dilaksanakan Oleh', 'Teknisi Contoh', 'NOC'])
                ->assertDontSee('<b>X</b>', false);
        }
        $isi = $this->get(self::ALAMAT."/{$s->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF', $isi);
        $this->assertStringContainsString('/Encrypt', $isi);
        $this->assertSame('SVR-24-12-2026-004.pdf', Dokumen::namaFile($s));
    }

    public function test_tanpa_kirim_email(): void
    {
        $this->admin();
        $s = $this->survei();
        $this->get(self::ALAMAT)->assertDontSee('Riwayat Email')->assertDontSee('Kirim Email');
        $this->get(self::ALAMAT.'/riwayat-email')->assertNotFound();
        $this->post(self::ALAMAT."/{$s->id}/email")->assertMethodNotAllowed();
    }

    public function test_daftar_email(): void
    {
        $this->assertSame(['valid' => ['a@b.co', 'c@d.co'], 'salah' => ['x']], DaftarEmail::urai("A@b.co;\u{200B}C <c@d.co>\na@b.co, x"));
    }
}
