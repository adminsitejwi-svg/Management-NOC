<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Wiki\WikiData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** wiki.jwi.id-nya palsu (Http::fake), dan berkasnya di folder sementara. */
class WikiTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private User $admin;

    private string $folder;

    /** Isi wiki sumber: jenis API => baris */
    private array $sumber;

    private int $kode = 200;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Sleep::fake();
        $this->folder = sys_get_temp_dir().'/uji-wiki-'.getmypid().'-'.bin2hex(random_bytes(4));
        File::makeDirectory($this->folder.'/framework', recursive: true);
        $this->app->useStoragePath($this->folder);
        config(['wiki.url' => 'https://wiki.test', 'wiki.token_id' => 'a', 'wiki.token_secret' => 'b']);
        $this->admin = User::factory()->administrator()->create();
        $this->actingAs($this->admin);

        $w = ['created_at' => '2026-12-01T02:00:00.000000Z', 'updated_at' => '2026-12-02T03:00:00.000000Z'];
        $this->sumber = [
            'shelves' => [['id' => 5, 'name' => 'SOP', 'slug' => 'sop', 'description' => 'Rak SOP', 'books' => [['id' => 7]]] + $w],
            'books' => [['id' => 7, 'name' => 'Buku NOC', 'slug' => 'buku-noc', 'description' => ''] + $w],
            'chapters' => [['id' => 9, 'name' => 'Bab Satu', 'slug' => 'bab-satu', 'description' => '', 'book_id' => 7, 'priority' => 1] + $w],
            'pages' => [
                ['id' => 11, 'name' => 'Cara Ping', 'slug' => 'cara-ping', 'book_id' => 7, 'chapter_id' => 9, 'book_slug' => 'buku-noc', 'priority' => 1, 'draft' => false, 'template' => false, 'editor' => 'wysiwyg', 'updated_by' => ['name' => 'Fahri'],
                    'html' => '<p>Ping <b>gateway</b> dulu</p><img src="https://wiki.test/uploads/images/gallery/2026-12/scaled-1680-/peta.png"><script>alert(1)</script><a href="https://wiki.test/books/buku-noc/page/cek-kabel">kabel</a>'] + $w,
                ['id' => 12, 'name' => 'Cek Kabel', 'slug' => 'cek-kabel', 'book_id' => 7, 'chapter_id' => 0, 'book_slug' => 'buku-noc', 'priority' => 2, 'draft' => false, 'template' => false, 'editor' => 'markdown', 'updated_by' => ['name' => 'Fahri'], 'markdown' => "# Kabel\n\n    kode", 'html' => '<h1>Kabel</h1><pre><code>kode</code></pre>'] + $w,
            ],
            'attachments' => [],
        ];
        Http::fake(function (Request $r) {
            $jalur = parse_url($r->url(), PHP_URL_PATH);
            if (str_starts_with($jalur, '/uploads/')) {
                $this->assertFalse($r->hasHeader('Authorization'), 'Token tidak dikirim bersama unduhan gambar');

                return Http::response(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png']);
            }
            $this->assertSame('GET', $r->method());
            $this->assertSame(['Token a:b'], $r->header('Authorization'));
            if ($this->kode !== 200) {
                return Http::response('{}', $this->kode);
            }
            [, , $jenis, $id] = explode('/', $jalur) + [3 => null];
            $baris = $this->sumber[$jenis];
            if ($id !== null) {
                return Http::response(collect($baris)->firstWhere('id', (int) $id) ?? [], 200);
            }

            return Http::response(['data' => array_map(fn ($b) => array_diff_key($b, ['html' => 1, 'markdown' => 1, 'books' => 1]), $baris), 'total' => count($baris)]);
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function sinkron(): void
    {
        $this->artisan('wiki:sinkron')->assertSuccessful();
        $this->app['config']->set('app.timezone', 'UTC');
        date_default_timezone_set('UTC');
    }

    private function id(string $judul): int
    {
        return (int) DB::table('d_wiki')->where('judul', $judul)->value('id');
    }

    private function teknisi(array $halaman = ['wiki-jwi']): User
    {
        return User::factory()->create(['role_id' => Role::create(['nama' => 'Teknisi '.bin2hex(random_bytes(3)), 'halaman' => $halaman])->id]);
    }

    private function buku(string $judul = 'Buku Lokal'): int
    {
        $this->post('/wiki/simpan', ['tipe' => 'buku', 'judul' => $judul])->assertRedirect();

        return $this->id($judul);
    }

    private function tulis(int $buku, string $judul, string $html, array $lain = []): int
    {
        $this->post('/wiki/simpanHalaman', $lain + ['buku_id' => $buku, 'judul' => $judul, 'html' => $html, 'editor' => 'wysiwyg'])->assertOk()->assertJson(['ok' => true]);

        return $this->id($judul);
    }

    public function test_menu_di_management_dan_mengikuti_hak_akses(): void
    {
        $this->assertContains('wiki-jwi', array_column(config('menu.Management'), 'slug'));
        $this->assertNotContains('wiki-jwi', array_column(config('menu.Operations'), 'slug'));
        $this->assertContains('link-gdoc', array_column(config('menu.Operations'), 'slug'));

        $this->actingAs($this->teknisi([]))->getJson('/wiki')->assertForbidden();
        $this->actingAs($this->teknisi())->get('/wiki')->assertOk()->assertSee('<title>Wiki JWI</title>', false);
        $this->get('/wiki/pengaturan')->assertRedirect('/wiki')->assertSessionHas('gagal');
        $this->post('/wiki/sinkron', [], ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden()->assertJson(['ok' => false]);
        auth()->logout();
        $this->get('/wiki')->assertRedirect('/login');
    }

    public function test_sinkron_pertama_menyalin_semua_isi(): void
    {
        $this->sinkron();
        $this->assertSame(['bab' => 1, 'buku' => 1, 'halaman' => 2, 'rak' => 1], DB::table('d_wiki')->selectRaw('tipe, count(*) as n')->groupBy('tipe')->orderBy('tipe')->pluck('n', 'tipe')->all());
        $ping = $this->id('Cara Ping');
        $this->get('/wiki')->assertOk()->assertSee('Buku NOC')->assertSee('Cara Ping');
        $this->get('/wiki/rak/'.$this->id('SOP'))->assertOk()->assertSee('Buku NOC');
        $isi = $this->get("/wiki/halaman/{$ping}")->assertOk()->assertSee('<title>Cara Ping</title>', false)->assertSee('<b>gateway</b>', false)
            ->assertDontSee('alert(1)', false)->assertSee('/wiki/halaman/'.$this->id('Cek Kabel'), false)->getContent();
        $this->assertMatchesRegularExpression('~/wiki/gambar/(\d+)~', $isi);
        $gambar = (int) DB::table('d_wiki_gambar')->value('id');
        $this->get("/wiki/gambar/{$gambar}")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame('2026-12-02 10:00:00', (string) DB::table('d_wiki')->where('id', $ping)->value('updated_at'));
        $this->assertStringContainsString("\n    kode", DB::table('d_wiki')->where('judul', 'Cek Kabel')->value('markdown'));
        $this->get('/wiki/pengaturan')->assertOk()->assertSee('2 halaman tersambung');
    }

    public function test_sinkron_berikutnya_hanya_yang_berubah(): void
    {
        $this->sinkron();
        $this->sinkron();
        $this->assertSame(2, DB::table('d_wiki_revisi')->count());

        // Diubah dan dihapus di sumber.
        $this->sumber['pages'][0] = ['html' => '<p>Isi terbaru</p>', 'updated_at' => '2026-12-05T03:00:00.000000Z'] + $this->sumber['pages'][0];
        $kabel = $this->id('Cek Kabel');
        array_pop($this->sumber['pages']);
        $this->sinkron();
        $this->get('/wiki/halaman/'.$this->id('Cara Ping'))->assertSee('Isi terbaru');
        $this->assertSame($kabel, (int) DB::table('d_wiki')->where('id', $kabel)->value('hapus_id'));
        $this->get('/wiki/sampah')->assertOk()->assertSee('Cek Kabel');
        $this->assertSame(0, DB::transactionLevel() - 1);
    }

    public function test_halaman_yang_diubah_di_sini_tidak_ditimpa(): void
    {
        $this->sinkron();
        $ping = $this->id('Cara Ping');
        $this->post('/wiki/simpanHalaman', ['id' => $ping, 'judul' => 'Cara Ping', 'html' => '<p>Versi kami</p>', 'editor' => 'wysiwyg', 'versi' => DB::table('d_wiki')->where('id', $ping)->value('updated_at')])->assertOk();
        $this->sumber['pages'][0] = ['html' => '<p>Versi sumber</p>', 'updated_at' => '2026-12-06T03:00:00.000000Z'] + $this->sumber['pages'][0];
        $this->sinkron();
        $this->get("/wiki/halaman/{$ping}")->assertSee('Versi kami')->assertDontSee('Versi sumber');
        $this->get('/wiki/pengaturan')->assertSee('Berubah di kedua tempat');

        $this->post("/wiki/sinkron/sumber/{$ping}")->assertRedirect('/wiki/pengaturan');
        $this->sinkron();
        $this->get("/wiki/halaman/{$ping}")->assertSee('Versi sumber');
    }

    public function test_sinkron_gagal_tidak_mengosongkan_wiki(): void
    {
        $this->sinkron();
        $this->kode = 401;
        $this->artisan('wiki:sinkron')->assertFailed();
        $this->get('/wiki/pengaturan')->assertSee('WIKI_TOKEN_ID');
        $this->kode = 200;
        // Izin akun token berkurang: hampir semua isi tidak terlihat lagi.
        for ($i = 20; $i < 30; $i++) {
            $this->sumber['pages'][] = ['id' => $i, 'name' => "H{$i}", 'slug' => "h{$i}", 'html' => '<p>x</p>'] + $this->sumber['pages'][0];
        }
        $this->sinkron();
        $this->sumber = array_map(fn () => [], $this->sumber);
        $this->artisan('wiki:sinkron')->assertSuccessful();
        $this->assertSame(0, DB::table('d_wiki')->whereNotNull('deleted_at')->count());

        config(['wiki.token_id' => '']);
        $this->artisan('wiki:sinkron')->assertFailed();
        $this->get('/wiki/pengaturan')->assertOk()->assertSee('API Tokens');
        $this->postJson('/wiki/sinkron/otomatis')->assertOk()->assertJson(['jalan' => false]);
    }

    public function test_sinkron_dari_browser_mengikuti_jadwal(): void
    {
        $kirim = fn () => $this->postJson('/wiki/sinkron/otomatis')->assertOk();
        $kirim()->assertJson(['jalan' => true, 'sisa' => 0]);
        $kirim()->assertJson(['jalan' => false]);
        $this->assertSame(2, DB::table('d_wiki')->where('tipe', 'halaman')->count());
        $this->post('/wiki/sinkron', [], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJson(['ok' => true, 'baru' => 0, 'sisa' => 0]);
        $this->assertSame('UTC', date_default_timezone_get());
    }

    public function test_menulis_revisi_komentar_cari_dan_ekspor(): void
    {
        $buku = $this->buku();
        $id = $this->tulis($buku, 'Reset ONU', '<p onclick="x()">Tekan 100% tombol</p>', ['tag_nama' => ['jenis'], 'tag_nilai' => ['SOP'], 'lampiran' => [UploadedFile::fake()->createWithContent('catatan 50%.txt', 'isi lampiran')]]);
        $this->get("/wiki/halaman/{$id}")->assertOk()->assertSee('Tekan 100% tombol')->assertDontSee('onclick="x()"', false)->assertSee('catatan 50%.txt');
        $lampiran = (int) DB::table('d_wiki_lampiran')->value('id');
        $this->assertSame('isi lampiran', $this->get("/wiki/lampiran/{$lampiran}")->assertOk()->streamedContent() ?: file_get_contents($this->get("/wiki/lampiran/{$lampiran}")->baseResponse->getFile()));

        $versi = DB::table('d_wiki')->where('id', $id)->value('updated_at');
        $this->post('/wiki/simpanHalaman', ['id' => $id, 'judul' => 'Reset ONU', 'html' => '<p>Isi kedua</p>', 'editor' => 'wysiwyg', 'tag_nama' => ['jenis'], 'tag_nilai' => ['SOP'], 'versi' => $versi])->assertOk();
        $revisi = DB::table('d_wiki_revisi')->where('halaman_id', $id)->orderBy('nomor')->pluck('id');
        $this->assertCount(2, $revisi);
        $this->get("/wiki/revisi/banding/{$revisi[1]}")->assertOk();
        $this->post("/wiki/revisi/pulihkan/{$revisi[0]}")->assertRedirect();
        $this->get("/wiki/halaman/{$id}")->assertSee('Tekan 100% tombol');

        $this->get('/wiki/cari?q=100%25')->assertOk()->assertSee('Reset ONU');
        $this->get('/wiki/cari?q=100_')->assertOk()->assertDontSee('Reset ONU');
        $this->get('/wiki/cari?q='.urlencode("[jenis=SOP] o'neil"))->assertOk();
        $this->get('/wiki/cari?q='.urlencode('[jenis=SOP]'))->assertSee('Reset ONU');
        $this->getJson('/wiki/cari/cepat?q=reset')->assertOk()->assertJsonPath('hasil.0.judul', 'Reset ONU');

        $teknisi = $this->teknisi();
        $this->actingAs($teknisi)->post('/wiki/komentar', ['halaman_id' => $id, 'isi' => 'Sudah <b>dicoba</b>'])->assertRedirect();
        $this->get("/wiki/halaman/{$id}")->assertSee('Sudah &lt;b&gt;dicoba', false);
        $this->actingAs($this->admin)->get('/wiki/notifikasi')->assertOk()->assertSee($teknisi->name);

        foreach (['html' => 'Tekan', 'txt' => 'Tekan', 'md' => 'Tekan', 'pdf' => '%PDF', 'zip' => 'PK'] as $format => $isi) {
            $this->assertStringContainsString($isi, $this->get("/wiki/ekspor/{$buku}/{$format}")->assertOk()->streamedContent(), $format);
        }
    }

    public function test_susunan_salin_pindah_dan_sampah(): void
    {
        $a = $this->buku('Buku A');
        $b = $this->buku('Buku B');
        $id = $this->tulis($a, 'Halaman Satu', '<p>satu</p>');
        $this->post('/wiki/simpan', ['tipe' => 'bab', 'judul' => 'Bab X', 'buku_id' => $b])->assertRedirect();
        $this->post("/wiki/pindah/{$id}", ['tujuan' => 'bab:'.$this->id('Bab X')])->assertRedirect();
        foreach (["/wiki/buku/{$b}", '/wiki/bab/'.$this->id('Bab X'), "/wiki/urut/{$b}", "/wiki/salin/{$b}", "/wiki/izin/{$b}", '/wiki/audit', '/wiki/tag', '/wiki/impor', "/wiki/tulis?buku={$a}", "/wiki/ubah/{$id}", "/wiki/ubah/{$a}", '/wiki/buku', '/wiki/terbaru', '/wiki/favorit'] as $u) {
            $this->get($u)->assertOk();
        }
        $this->post("/wiki/favorit/{$id}")->assertRedirect();
        $this->get('/wiki/favorit')->assertSee('Halaman Satu');
        $this->post("/wiki/hapus/{$b}")->assertRedirect('/wiki/buku')->assertSessionHas('sukses');
        $this->get("/wiki/buku/{$b}")->assertRedirect('/wiki')->assertSessionHas('gagal');
        $this->post("/wiki/sampah/pulihkan/{$b}")->assertRedirect('/wiki/sampah')->assertSessionHas('sukses');
        $this->get("/wiki/buku/{$b}")->assertOk();
    }

    public function test_izin_per_isi(): void
    {
        $buku = $this->buku('Rahasia');
        $id = $this->tulis($buku, 'Isi Rahasia', '<p>x</p>');
        $user = $this->teknisi();
        $this->actingAs($user)->get("/wiki/halaman/{$id}")->assertOk();
        $this->actingAs($this->admin)->post("/wiki/izin/{$buku}", ['khusus' => 1, 'izin' => [0 => ['buat' => 0]]])->assertRedirect()->assertSessionHas('sukses');
        $this->actingAs($user)->get("/wiki/halaman/{$id}")->assertRedirect('/wiki');
        $this->get('/wiki/cari?q=Rahasia')->assertDontSee('Isi Rahasia');
        $this->actingAs($this->admin)->get("/wiki/halaman/{$id}")->assertOk();
    }

    public function test_unggah_gambar_dan_draft(): void
    {
        $id = $this->tulis($this->buku(), 'Bergambar', '<p>x</p>');
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $r = $this->post('/wiki/gambar/unggah', ['halaman_id' => $id, 'gambar' => UploadedFile::fake()->createWithContent('peta.png', base64_decode(self::PNG))], $ajax)->assertOk()->json();
        $this->get('/wiki/gambar/'.$r['id'])->assertOk();
        $this->post('/wiki/gambar/unggah', ['gambar' => UploadedFile::fake()->createWithContent('a.png', '<svg onload=x>')], $ajax)->assertStatus(422)->assertJson(['ok' => false]);
        $this->getJson('/wiki/gambar')->assertOk()->assertJsonPath('gambar.0.nama', 'peta.png');

        $this->post('/wiki/draft', ['id' => $id, 'judul' => 'Bergambar', 'html' => '<p>draft saya</p>', 'editor' => 'wysiwyg', 'versi' => DB::table('d_wiki')->where('id', $id)->value('updated_at')], $ajax)->assertOk();
        $this->get("/wiki/ubah/{$id}")->assertSee('draft saya');
        $this->assertDirectoryExists(WikiData::folder('gambar'));
        $this->assertStringStartsWith($this->folder, WikiData::folder('gambar'));
    }
}
