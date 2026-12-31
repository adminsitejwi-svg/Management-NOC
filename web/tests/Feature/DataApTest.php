<?php

namespace Tests\Feature;

use App\Models\DataAp;
use App\Models\Role;
use App\Models\TokoLawson;
use App\Models\User;
use App\Services\Toko\ImporAp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class DataApTest extends TestCase
{
    use RefreshDatabase;

    private const ISI = [
        'tanggal' => '2026-12-31', 'nama_support' => 'Rifi', 'toko' => 'Lawson', 'kode_toko' => '6a3e', 'nama_toko' => 'Kartini <Raya>', 'merk' => 'Tenda', 'sn_ap' => 'E0682012137001619',
        'link_kondisi' => 'https://drive.google.com/open?id=1', 'whitelist_edc' => '1', 'ip' => '7.59.2.1', 'port' => '9211', 'status_remote' => 'Sudah ganti IP 250',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->administrator()->create());
    }

    public function test_tambah_ubah_hapus(): void
    {
        $this->get('/data-ap')->assertOk();
        $this->get('/data-ap/tambah')->assertOk()->assertSee('name="whitelist_pdt"', false);
        $this->post('/data-ap', ['foto_kondisi' => UploadedFile::fake()->image('a.JPG')] + self::ISI)->assertRedirect('/data-ap')->assertSessionHas('sukses');
        $a = DataAp::sole();
        $this->assertSame(['6A3E', true, false, '7.59.2.1', 9211, 'https://drive.google.com/open?id=1'], array_values($a->only('kode_toko', 'whitelist_edc', 'whitelist_pdt', 'ip', 'port', 'link_kondisi')));
        Storage::disk('local')->assertExists($foto = $a->foto_kondisi);
        $this->get('/data-ap')->assertSee('Kartini \u003CRaya\u003E', false)->assertDontSee($foto);
        $this->get("/data-ap/{$a->id}/berkas/foto_kondisi")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("/data-ap/{$a->id}/berkas/foto_sn")->assertNotFound();
        $this->get("/data-ap/{$a->id}/berkas/nama_toko")->assertNotFound();

        // Tanpa foto baru, foto lama tetap; centang yang dilepas ikut tersimpan.
        $this->get("/data-ap/{$a->id}/ubah")->assertOk()->assertSee('Kartini &lt;Raya&gt;', false);
        $this->put("/data-ap/{$a->id}", ['whitelist_edc' => null] + self::ISI)->assertRedirect('/data-ap');
        $this->assertSame([$foto, false], array_values($a->refresh()->only('foto_kondisi', 'whitelist_edc')));
        $this->put("/data-ap/{$a->id}", ['hapus_foto_kondisi' => '1', 'foto_sn' => UploadedFile::fake()->image('b.png')] + self::ISI)->assertRedirect('/data-ap');
        Storage::disk('local')->assertMissing($foto);
        $this->assertNull($a->refresh()->foto_kondisi);

        // Dikirim seperti js/data-ap.js: server hosting hanya menerima GET dan POST.
        $this->postJson("/data-ap/{$a->id}/whitelist", ['kolom' => 'whitelist_pdt', 'nilai' => true], ['X-HTTP-Method-Override' => 'PATCH'])->assertOk();
        $this->assertTrue($a->refresh()->whitelist_pdt);
        $this->patchJson("/data-ap/{$a->id}/whitelist", ['kolom' => 'nama_toko', 'nilai' => true])->assertStatus(422);

        $this->delete("/data-ap/{$a->id}")->assertRedirect('/data-ap');
        Storage::disk('local')->assertMissing($a->foto_sn);
        $this->assertSame(0, DataAp::count());
    }

    public function test_isian_salah_ditolak(): void
    {
        $salah = [
            'toko' => 'Indomaret', 'kode_toko' => '', 'nama_toko' => '', 'link_kondisi' => 'javascript:alert(1)', 'foto_sn' => UploadedFile::fake()->create('a.php', 1), 'ip' => '7.59.2.1:9211', 'port' => 70000, 'status_remote' => 'lain',
        ];
        $this->post('/data-ap', $salah + self::ISI)->assertSessionHasErrors(array_keys($salah));
        $this->post('/data-ap', ['ip' => ''] + self::ISI)->assertSessionHasErrors('ip'); // port tanpa IP
        $this->assertSame(0, DataAp::count());
    }

    public function test_toko_diambil_dari_data_toko(): void
    {
        TokoLawson::create(['nama_pengisi' => 'a', 'perusahaan' => 'b', 'tanggal' => '2026-12-01', 'toko' => 'Lawson', 'branch' => 'c', 'kode_toko' => '6A1F', 'nama_toko' => 'Cinere', 'sharelock_tikor_alamat' => '']);
        $this->get('/data-ap/tambah')->assertSee('"Lawson":{"6A1F":"Cinere"}', false)->assertSee('"Alfamidi":{}', false);
        $a = DataAp::create(['kode_toko' => '6A1F', 'nama_toko' => ''] + array_diff_key(self::ISI, ['link_kondisi' => 1]));
        $this->get('/data-ap')->assertSee('"nama_toko":"Cinere"', false);
        $this->get("/data-ap/{$a->id}/ubah")->assertSee('value="Cinere"', false);
    }

    public function test_impor_google_sheet_dan_hasil_ekspor(): void
    {
        $file = fn (array $data) => $this->excel($data);
        $sheet = [
            ['Column 8', 'Timestamp', 'Nama Support ', 'Kode dan nama toko', 'Merk AP', 'SN AP 1', 'Foto kondisi AP ', 'Foto SN AP ', 'Sudah Whitelist EDC dan PDT ', 'Column 2'],
            [1, '8/18/2026 13:06:06', 'Angga', 'LAWSON 6A3E KARTINI RAYA', 'TENDA', 'E068', 'https://drive.google.com/open?id=1', 'https://drive.google.com/open?id=2', true, ''],
            [2, 46000.5, 'Hayyiil', '6A1E-EMERALD-BINTARO', 'Tp-link', '225C', '', '', false, 'DI DATA TIDAK ADA'],
            [3, 46000.5, 'Hayyiil', 'tanpa kode', 'Tp-link', '1', '', '', false, ''],
            ['', 'SUDAH GANTI IP 250', '', '', '', '', '', '', false, ''],
        ];
        $r = $this->postJson('/data-ap/impor', ['file' => $file($sheet), 'toko' => 'Alfamidi'])->assertOk()->assertJson(['masuk' => 2]);
        $this->assertCount(1, $r->json('dilewati'));
        [$a, $b] = DataAp::orderBy('id')->get()->all();
        $this->assertSame(['Lawson', '6A3E', 'KARTINI RAYA', true, true, 'https://drive.google.com/open?id=2', '2026-08-18'], [$a->toko, $a->kode_toko, $a->nama_toko, $a->whitelist_edc, $a->whitelist_pdt, $a->link_sn, substr($a->tanggal, 0, 10)]);
        $this->assertSame(['Alfamidi', '6A1E', 'EMERALD-BINTARO', false, 'DI DATA TIDAK ADA'], [$b->toko, $b->kode_toko, $b->nama_toko, $b->whitelist_edc, $b->keterangan]);
        $this->postJson('/data-ap/impor', ['file' => $file($sheet), 'toko' => 'Alfamidi'])->assertJson(['masuk' => 0]);

        $ekspor = [['No', ...array_values(DataAp::KOLOM)], ['1', '2026-12-30', 'Rifi', 'Lawson', '6A20', 'Pamulang', 'Tenda', 'X1', route('data-ap').'/1/berkas/foto_kondisi', '', 'Sudah', 'Belum', '7.59.2.1:9211', 'IP AP tidak terbaca', '']];
        $this->postJson('/data-ap/impor', ['file' => $file($ekspor), 'toko' => 'Alfamidi'])->assertJson(['masuk' => 1, 'dilewati' => []]);
        $c = DataAp::where('kode_toko', '6A20')->sole();
        $this->assertSame(['Lawson', null, true, false, '7.59.2.1', 9211, 'IP AP tidak terbaca'], [$c->toko, $c->link_kondisi, $c->whitelist_edc, $c->whitelist_pdt, $c->ip, $c->port, $c->status_remote]);

        $this->postJson('/data-ap/impor', ['file' => $file([['a', 'b'], [1, 2]]), 'toko' => 'Lawson'])->assertStatus(422);
        $this->assertSame([['', '6A3S', 'PASKAL 23'], ['LAWSON', '6A1F', ''], ['', 'MJ03', 'X'], ['', '', '']], array_map(ImporAp::pisah(...), ['6A3S_PASKAL 23', 'LAWSON 6A1F', 'mj03 X', 'LAWSON KARTINI']));
        $this->assertSame([[null, null], ['1.2.3.4', null]], array_map(ImporAp::ip(...), ['999.1.1.1:80', 'http://1.2.3.4/']));
    }

    public function test_hanya_yang_dicentang_boleh_membuka(): void
    {
        $akun = fn (array $halaman) => User::factory()->create(['role_id' => Role::create(['nama' => 'Uji '.implode($halaman), 'akses' => 'pilih', 'halaman' => $halaman])->id]);
        $this->actingAs($akun(['lawson']))->patchJson('/data-ap/1/whitelist', [])->assertForbidden();
        $this->actingAs($akun(['data-ap']))->get('/data-ap/tambah')->assertOk();
    }

    private function excel(array $baris): UploadedFile
    {
        $buku = new Spreadsheet;
        $buku->getActiveSheet()->fromArray($baris, null, 'A1', true);
        (new Xlsx($buku))->save($f = tempnam(sys_get_temp_dir(), 'uji'));
        $isi = file_get_contents($f);
        unlink($f);

        return UploadedFile::fake()->createWithContent('a.xlsx', $isi);
    }
}
