<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Cadangan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class KeamananTest extends TestCase
{
    use RefreshDatabase;

    private string $folder = '';

    protected function tearDown(): void
    {
        if ($this->folder !== '') {
            File::deleteDirectory($this->folder);
        }
        parent::tearDown();
    }

    public function test_header_keamanan_di_semua_halaman(): void
    {
        $this->get('/login')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("object-src 'none'", $this->get('/tidak-ada')->headers->get('Content-Security-Policy'));
        $this->assertFalse($this->get('/login')->headers->has('Strict-Transport-Security'));

        config(['app.url' => 'https://lead.jwi.id']);
        $this->get('/login')->assertHeader('Strict-Transport-Security');
    }

    public function test_sumber_luar_hanya_di_halaman_yang_memakainya(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        $csp = fn (string $u) => $this->get($u)->headers->get('Content-Security-Policy');
        foreach (['/wiki', '/link-gdoc'] as $u) {
            $this->assertMatchesRegularExpression('#script-src [^;]*cdn\.jsdelivr\.net/npm/tinymce@6\.8\.5/#', $csp($u));
        }
        $this->assertStringNotContainsString('cdn.jsdelivr.net ', $csp('/wiki'));
        $this->assertStringContainsString('tile.openstreetmap.org', $csp('/lawson/tambah/fo'));
        $this->assertStringContainsString('geolocation=(self)', $this->get('/alfamidi/tambah/fo')->headers->get('Permissions-Policy'));
        $this->assertStringContainsString('geolocation=()', $this->get('/dashboard')->headers->get('Permissions-Policy'));
        $this->assertDoesNotMatchRegularExpression('/jsdelivr|openstreetmap/', $csp('/dashboard').$csp('/alfamidi').$csp('/wikipedia'));
    }

    public function test_eval_hanya_di_halaman_galat_saat_debug(): void
    {
        Route::get('/uji-galat', fn () => throw new RuntimeException('uji'));
        config(['app.debug' => true]);
        $this->assertStringContainsString('unsafe-eval', $this->get('/uji-galat')->assertStatus(500)->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('unsafe-eval', $this->get('/login')->headers->get('Content-Security-Policy'));
        config(['app.debug' => false]);
        $this->assertStringNotContainsString('unsafe-eval', $this->get('/uji-galat')->headers->get('Content-Security-Policy'));
    }

    public function test_banyak_email_dari_satu_ip_ditolak(): void
    {
        $user = User::factory()->create(['password' => 'sandi-uji-1']);
        foreach (range(1, 30) as $n) {
            $this->post('/login', ['email' => "coba{$n}@example.com", 'password' => 'salah'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'sandi-uji-1'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->post('/login', ['email' => $user->email, 'password' => 'sandi-uji-1'])->assertRedirect('/dashboard');
    }

    public function test_cadangan_lengkap_dan_yang_lama_dirapikan(): void
    {
        $this->siapkanCadangan();
        File::ensureDirectoryExists($this->folder.'/a');
        foreach (range(1, 9) as $n) {
            File::put($this->folder."/a/noc-2020010{$n}-010101.zip", 'x');
        }
        File::put($this->folder.'/a/foto-keluarga.zip', 'jangan dihapus');

        $this->artisan('cadangan:buat')->assertSuccessful();

        foreach (['a', 'b'] as $f) {
            $zip = collect(File::files("{$this->folder}/{$f}"))->map->getFilename()->filter(fn ($n) => preg_match('/^noc-20(?!20)/', $n))->sole();
            $z = new ZipArchive;
            $this->assertTrue($z->open("{$this->folder}/{$f}/{$zip}"));
            $this->assertSame('isi database', $z->getFromName('database.sql'));
            $this->assertSame('foto', $z->getFromName('berkas/insiden/ttd.png'));
            $this->assertSame(2, $z->numFiles); // salinan The Dude tidak ikut
            $z->close();
        }
        $this->assertCount(8, File::files($this->folder.'/a')); // 7 cadangan terbaru + berkas lain yang tidak disentuh
        $this->assertFileExists($this->folder.'/a/foto-keluarga.zip');
        $this->assertSame([], File::directories($this->folder.'/storage/framework'));
    }

    public function test_cadangan_lama_tidak_dihapus_saat_isinya_mendadak_menyusut(): void
    {
        $this->siapkanCadangan();
        File::ensureDirectoryExists($this->folder.'/a');
        foreach (range(1, 9) as $n) {
            File::put($this->folder."/a/noc-2020010{$n}-010101.zip", str_repeat('x', 100_000));
        }
        $this->artisan('cadangan:buat')->assertSuccessful();
        $this->assertCount(10, File::files($this->folder.'/a'));
    }

    public function test_cadangan_gagal_dilaporkan(): void
    {
        $this->siapkanCadangan(gagal: true);
        $this->artisan('cadangan:buat')->assertFailed();
        $this->assertDirectoryDoesNotExist($this->folder.'/a');

        $this->siapkanCadangan();
        File::put($this->folder.'/berkas', '');
        config(['cadangan.folder' => [$this->folder.'/berkas/x', $this->folder.'/b']]);
        $this->artisan('cadangan:buat')->expectsOutputToContain('Tidak tersimpan di')->assertSuccessful();
        config(['cadangan.folder' => []]);
        $this->artisan('cadangan:buat')->assertFailed();
    }

    private function siapkanCadangan(bool $gagal = false): void
    {
        $this->folder = $this->folder ?: sys_get_temp_dir().'/uji-cadangan-'.bin2hex(random_bytes(6));
        $this->app->useStoragePath($this->folder.'/storage');
        foreach (['framework/.ada' => '', 'app/private/insiden/ttd.png' => 'foto', 'app/private/dude/info.json' => '{}'] as $f => $isi) {
            File::ensureDirectoryExists(dirname(storage_path($f)));
            File::put(storage_path($f), $isi);
        }
        config(['cadangan.folder' => [$this->folder.'/a', $this->folder.'/b']]);
        $this->app->bind(Cadangan::class, fn () => new class($gagal) extends Cadangan
        {
            public function __construct(private bool $gagal) {}

            protected function dump(string $tujuan): void
            {
                $this->gagal ? throw new RuntimeException('mysqldump gagal') : file_put_contents($tujuan, 'isi database');
            }
        });
    }
}
