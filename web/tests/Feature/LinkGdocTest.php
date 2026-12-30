<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Sinkron;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Portalnya palsu (Http::fake), jadi dev.jwi.id tidak pernah dihubungi. */
class LinkGdocTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $budi;

    private User $sari;

    private array $portal;

    private int $kode = 200;

    private bool $pakaiIndex = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sinkron.aktif' => false, 'sinkron.link_gdoc' => true, 'sinkron.url' => 'https://portal.test/index.php', 'sinkron.kunci' => str_repeat('k', 40)]);
        $role = Role::create(['nama' => 'Teknisi', 'halaman' => ['link-gdoc']]);
        $this->admin = User::factory()->administrator()->create();
        [$this->budi, $this->sari] = User::factory()->count(2)->create(['role_id' => $role->id]);
        $this->portal = [
            'judul' => ['kolom' => ['id', 'user_id', 'publik', 'judul', 'created_at', 'updated_at', 'pemilik'], 'baris' => [
                [1, 24, 1, 'Dokumen Umum', '2026-12-24 10:00:00', null, 'nasher'],
                [2, $this->budi->id, 0, 'Catatan Pribadi', '2026-12-24 10:00:00', null, 'user'],
            ]],
            'subjudul' => ['kolom' => ['id', 'judul_id', 'parent_id', 'sub_judul', 'created_at', 'updated_at'], 'baris' => [[3, 1, null, 'Laporan', null, null]]],
            'link' => ['kolom' => ['id', 'judul_id', 'subjudul_id', 'nama', 'link', 'keterangan', 'created_at', 'updated_at'], 'baris' => [
                [5, 1, 3, 'Rekap Bulanan', 'https://docs.google.com/spreadsheets/d/abc', null, null, null],
                [6, 2, null, 'Rahasia User', 'https://docs.google.com/document/d/xyz', null, null, null],
                [7, 1, null, 'Jahat', 'javascript:alert(1)', null, null, null],
            ]],
        ];
        Http::preventStrayRequests();
        Http::fake(function (Request $r) {
            $this->assertSame('GET', $r->method());
            $this->assertContains($r->url(), ['https://portal.test/index.php/sinkron-data/link-gdoc', 'https://portal.test/sinkron-data/link-gdoc']);
            $this->assertSame([str_repeat('k', 40)], $r->header('X-Sinkron-Kunci'));

            return Http::response($this->portal, str_contains($r->url(), '/index.php/') === $this->pakaiIndex ? $this->kode : 404);
        });
    }

    /** dev.jwi.id pernah berhenti melayani /index.php/ sesudah diperbarui (30 Desember 2026). */
    public function test_bentuk_alamat_portal_berubah_tidak_memutus_sinkron(): void
    {
        $this->pakaiIndex = false;
        $this->assertTrue($this->sinkron());
        Http::assertSentCount(2);
        $this->assertDatabaseHas('d_link_gdoc', ['id' => 5]);

        $this->pakaiIndex = true;
        config(['sinkron.url' => 'https://portal.test']);
        $this->assertTrue($this->sinkron());
        $this->assertNull(Sinkron::catatan('gdoc_galat'));
    }

    private function sinkron(): bool
    {
        return (new Sinkron)->linkGdoc(fn () => null);
    }

    private function isi(User $user): array
    {
        $h = $this->actingAs($user)->get('/link-gdoc')->assertOk()->getContent();
        $this->assertSame(1, preg_match('~window\.GDOC_DATA = (.*?);</script>~s', $h, $m));

        return json_decode($m[1], true);
    }

    private function judul(string $judul): int
    {
        $this->post('/link-gdoc/judul/save', ['judul' => $judul])->assertRedirect()->assertSessionHas('sukses');

        return (int) DB::table('md_link_gdoc_judul')->where('judul', $judul)->max('id');
    }

    public function test_data_dev_masuk_dan_hanya_bisa_dilihat(): void
    {
        $this->assertTrue($this->sinkron());
        $this->assertFalse(Sinkron::diatur(), 'Topologi, Rak DC, dan Interkoneksi tetap mati');
        $this->assertDatabaseMissing('d_link_gdoc', ['nama' => 'Jahat']);

        $admin = $this->isi($this->admin);
        $this->assertSame(['Catatan Pribadi', 'Dokumen Umum'], array_column($admin['judul'], 'judul'));
        $this->assertSame([false, false], array_column($admin['judul'], 'ubah'));
        $this->assertSame(['user', 'nasher'], array_column($admin['judul'], 'pemilik'));

        // id akun portal kebetulan sama dengan id Budi di sini: data pribadinya tetap tidak terlihat.
        $budi = $this->isi($this->budi);
        $this->assertSame(['Dokumen Umum'], array_column($budi['judul'], 'judul'));
        $this->assertSame(['Rekap Bulanan'], array_column($budi['link'], 'nama'));

        $this->actingAs($this->admin);
        $this->post('/link-gdoc/judul/update', ['id' => 1, 'judul' => 'Ganti'])->assertSessionHas('galat_gdoc');
        $this->post('/link-gdoc/link/delete/5')->assertSessionHas('galat_gdoc');
        $this->post('/link-gdoc/subjudul/save', ['judul_id' => 1, 'sub_judul' => 'Baru'])->assertSessionHas('galat_gdoc');
        $this->assertDatabaseHas('d_link_gdoc', ['id' => 5]);
    }

    public function test_perubahan_di_dev_ikut_masuk_dan_data_lokal_tetap(): void
    {
        $this->sinkron();
        $this->actingAs($this->budi);
        $lokal = $this->judul('Punya Budi');
        $this->portal['judul']['baris'][0][3] = 'Dokumen Baru';
        $this->portal['link']['baris'] = [$this->portal['link']['baris'][0]];
        $this->assertTrue($this->sinkron());
        $this->assertDatabaseHas('md_link_gdoc_judul', ['id' => 1, 'judul' => 'Dokumen Baru']);
        $this->assertDatabaseMissing('d_link_gdoc', ['id' => 6]);
        $this->assertDatabaseHas('md_link_gdoc_judul', ['id' => $lokal, 'judul' => 'Punya Budi']);
        $this->assertGreaterThanOrEqual(Sinkron::BATAS, $lokal);
    }

    public function test_dev_bermasalah_tidak_menghapus_data(): void
    {
        $this->sinkron();
        $this->kode = 404;
        $this->assertFalse($this->sinkron());
        $this->assertDatabaseCount('d_link_gdoc', 2);
        $this->actingAs($this->admin)->get('/link-gdoc')->assertSee('belum terpasang');
        $this->actingAs($this->budi)->get('/link-gdoc')->assertDontSee('belum terpasang');
        $this->kode = 200;
        $this->portal['link'] = ['kolom' => null, 'baris' => []];
        $this->assertFalse($this->sinkron());
        $this->assertDatabaseCount('d_link_gdoc', 2);

        config(['sinkron.link_gdoc' => false]);
        $this->artisan('sinkron:link-gdoc')->assertFailed();
        $this->actingAs($this->admin)->post('/link-gdoc/sinkron')->assertNotFound();
    }

    public function test_tambah_ubah_pindah_dan_hapus(): void
    {
        $this->actingAs($this->budi)->get('/link-gdoc')->assertOk()->assertSee('<title>Link GDOC</title>', false);
        $a = $this->judul('Project');
        $b = $this->judul('Arsip');
        $this->post('/link-gdoc/judul/save', ['judul' => '  Project '])->assertSessionHas('popup', 'judul')->assertSessionHas('galat_gdoc');
        $this->post('/link-gdoc/subjudul/save', ['judul_id' => $a, 'sub_judul' => 'Induk']);
        $induk = (int) DB::table('md_link_gdoc_subjudul')->value('id');
        $this->post('/link-gdoc/subjudul/save', ['judul_id' => $a, 'parent_id' => $induk, 'sub_judul' => 'Anak']);
        $anak = (int) DB::table('md_link_gdoc_subjudul')->max('id');
        $this->post('/link-gdoc/link/save', ['judul_id' => $a, 'subjudul_id' => $anak, 'nama' => ['Satu', '', 'Dua'], 'link' => ['docs.google.com/document/d/1', '', 'https://drive.google.com/x'], 'keterangan' => ['', '', 'ket']])
            ->assertRedirect(route('link-gdoc').'?sub='.$anak)->assertSessionHas('sukses', '2 link berhasil ditambahkan.');
        $this->assertDatabaseHas('d_link_gdoc', ['nama' => 'Satu', 'link' => 'https://docs.google.com/document/d/1', 'keterangan' => null]);
        foreach (['javascript:alert(1)', 'ftp://x.test/a', 'javascript://x.test/%0aalert(1)'] as $jahat) {
            $this->post('/link-gdoc/link/save', ['judul_id' => $a, 'nama' => ['X'], 'link' => [$jahat], 'keterangan' => ['']])->assertSessionHas('popup', 'link');
        }
        $this->assertDatabaseCount('d_link_gdoc', 2);

        // Tidak bisa masuk ke turunannya sendiri; pindah judul membawa isinya.
        $this->post('/link-gdoc/subjudul/update', ['id' => $induk, 'judul_id' => $a, 'parent_id' => $anak, 'sub_judul' => 'Induk'])->assertSessionHas('galat_gdoc');
        $this->post('/link-gdoc/subjudul/update', ['id' => $induk, 'judul_id' => $b, 'sub_judul' => 'Induk'])->assertSessionHas('sukses');
        $this->assertSame(2, DB::table('d_link_gdoc')->where('judul_id', $b)->count());
        $this->post("/link-gdoc/judul/delete/{$b}")->assertSessionHas('galat_gdoc');
        $this->post("/link-gdoc/judul/delete/{$a}")->assertSessionHas('sukses');

        $link = (int) DB::table('d_link_gdoc')->value('id');
        $this->post('/link-gdoc/link/update', ['id' => $link, 'judul_id' => $b, 'nama' => ['Ganti'], 'link' => ['https://x.test/'], 'keterangan' => ['']])->assertSessionHas('sukses');
        $this->assertDatabaseHas('d_link_gdoc', ['id' => $link, 'nama' => 'Ganti', 'subjudul_id' => null]);
    }

    public function test_data_pribadi_dan_publik(): void
    {
        $this->actingAs($this->budi);
        $pribadi = $this->judul('Pribadi Budi');
        $this->actingAs($this->admin);
        $publik = $this->judul('Untuk Semua');

        $sari = $this->isi($this->sari);
        $this->assertSame([[$publik, false]], array_map(fn ($j) => [$j['id'], $j['ubah']], $sari['judul']));
        $this->post("/link-gdoc/judul/delete/{$pribadi}")->assertSessionHas('galat_gdoc');
        $this->post('/link-gdoc/judul/update', ['id' => $publik, 'judul' => 'Diubah'])->assertSessionHas('galat_gdoc');
        $this->assertSame([true, true], array_column($this->isi($this->admin)['judul'], 'ubah'));

        // Data pribadi tidak bisa dipindah ke judul publik, walau oleh Administrator.
        $this->post('/link-gdoc/link/save', ['judul_id' => $pribadi, 'nama' => ['L'], 'link' => ['https://x.test/'], 'keterangan' => ['']]);
        $this->post('/link-gdoc/link/update', ['id' => DB::table('d_link_gdoc')->value('id'), 'judul_id' => $publik, 'nama' => ['L'], 'link' => ['https://x.test/'], 'keterangan' => ['']])->assertSessionHas('galat_gdoc');
        $this->actingAs(User::factory()->create(['role_id' => Role::create(['nama' => 'Kosong', 'halaman' => []])->id]))->getJson('/link-gdoc')->assertForbidden();
    }
}
