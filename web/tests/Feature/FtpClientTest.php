<?php

namespace Tests\Feature;

use App\Models\FtpAkun;
use App\Models\Role;
use App\Models\User;
use App\Services\Ftp\GalatFtp;
use App\Services\Ftp\Klien;
use App\Services\Ftp\Unggahan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class FtpClientTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER = ['protokol' => 'ftp', 'host' => '10.0.0.5', 'port' => 21, 'username' => 'backup', 'password' => ' rahasia ', 'pasif' => 1];

    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/uji-ftp-'.getmypid().'-'.uniqid();
        $this->app->useStoragePath($this->folder);
        File::ensureDirectoryExists(storage_path('app/private'));
        KlienPalsu::$file = ['/home/a.txt' => 'isi a'];
        KlienPalsu::$folder = ['/', '/home'];
        KlienPalsu::$masuk = [];
        $this->app->bind(Klien::class, fn ($app, array $p) => new KlienPalsu($p['atur']));
        $this->actingAs(User::factory()->administrator()->create(['name' => 'Rifi']));
    }

    protected function tearDown(): void
    {
        // Jangan pakai storage_path(): bila setUp gagal, itu folder storage yang asli.
        if ($this->folder !== '') {
            File::deleteDirectory($this->folder);
        }
        parent::tearDown();
    }

    public function test_sambung_simpan_akun_dan_putus(): void
    {
        $this->get('/ftp-client')->assertOk()->assertSee('<title>FTP Client</title>', false);
        $this->getJson('/ftp-client/isi?path=/')->assertStatus(409);

        $r = $this->postJson('/ftp-client/sambung', self::SERVER + ['simpan' => 1, 'nama_akun' => 'NAS'])->assertOk()
            ->assertJson(['folder' => '/home', 'isi' => [['nama' => 'a.txt']], 'akun' => [['nama' => 'NAS', 'dibuat_oleh' => 'Rifi']]]);
        $this->assertStringNotContainsString('rahasia', $r->getContent());
        $akun = FtpAkun::sole();
        $this->assertStringNotContainsString('rahasia', $akun->getRawOriginal('password'));
        $this->assertSame(' rahasia ', $akun->bukaPassword());
        $this->assertStringNotContainsString('rahasia', $this->get('/ftp-client')->assertSee('"host":"10.0.0.5"', false)->getContent());

        $this->postJson('/ftp-client/putus')->assertOk();
        $this->getJson('/ftp-client/isi?path=/')->assertStatus(409);

        // Password tersimpan dipakai tanpa diketik ulang, tetapi tidak pernah dikirim ke server lain.
        $lagi = ['akun_id' => $akun->id, 'password' => ''] + self::SERVER;
        $this->postJson('/ftp-client/sambung', $lagi)->assertOk();
        $this->assertSame(' rahasia ', end(KlienPalsu::$masuk)['password']);
        $n = count(KlienPalsu::$masuk);
        foreach (['host' => 'jahat.example', 'port' => 2121, 'username' => 'lain', 'protokol' => 'sftp'] as $k => $v) {
            $this->postJson('/ftp-client/sambung', [$k => $v] + $lagi)->assertStatus(422);
        }
        $this->assertCount($n, KlienPalsu::$masuk);

        $this->postJson('/ftp-client/sambung', self::SERVER + ['simpan' => 1, 'nama_akun' => 'NAS'])->assertStatus(422); // nama milik akun lain
        $this->postJson('/ftp-client/sambung', ['host' => 'ftp://10.0.0.5/x'] + self::SERVER)->assertJsonValidationErrors('host');
        $this->postJson('/ftp-client/sambung', ['password' => 'salah'] + self::SERVER)->assertStatus(422)->assertJson(['message' => 'Login gagal: username atau password salah.']);

        $this->deleteJson('/ftp-client/akun/'.$akun->id)->assertOk()->assertJson(['akun' => []]);
    }

    public function test_kelola_file_dan_unduh(): void
    {
        $this->postJson('/ftp-client/sambung', self::SERVER)->assertOk();
        $this->postJson('/ftp-client/folder', ['path' => '/home/', 'nama' => 'b/../c'])->assertOk();
        $this->assertContains('/home/b_.._c', KlienPalsu::$folder);
        $this->postJson('/ftp-client/folder', ['path' => '/home/', 'nama' => '..'])->assertStatus(422);
        $this->postJson('/ftp-client/nama', ['path' => '/home/a.txt/', 'nama' => 'z.txt'])->assertOk();
        $this->assertSame(['/home/z.txt' => 'isi a'], KlienPalsu::$file);

        $r = $this->get('/ftp-client/unduh?path=/home/z.txt/')->assertOk()->assertDownload('z.txt');
        $this->assertSame('isi a', $r->streamedContent());
        $this->get('/ftp-client/unduh?path=/home/tidak-ada')->assertRedirect(route('ftp-client', ['folder' => '/home']))->assertSessionHas('gagal');

        $this->postJson('/ftp-client/hapus', ['item' => [['path' => '/', 'folder' => true]]])->assertStatus(422);
        $this->postJson('/ftp-client/hapus', ['item' => [['path' => '/home/z.txt/', 'folder' => false]]])->assertOk();
        $this->assertSame([], KlienPalsu::$file);
    }

    public function test_unggah_per_potongan_dan_zip(): void
    {
        $kirim = fn (string $isi, array $lain) => $this->postJson('/ftp-client/unggah', $lain + [
            'id' => str_repeat('ab', 12), 'mulai' => 0, 'ukuran' => strlen($isi), 'path' => '/home/', 'jalur' => 'x.bin', 'potongan' => UploadedFile::fake()->createWithContent('potongan', $isi),
        ]);
        $kirim('abc', [])->assertStatus(409);
        $this->postJson('/ftp-client/sambung', self::SERVER)->assertOk();

        $kirim('abc', ['ukuran' => 5, 'jalur' => 'sub/../../x.bin'])->assertOk()->assertJson(['lanjut' => true]);
        $kirim('de', ['ukuran' => 5, 'mulai' => 3, 'jalur' => 'sub/../../x.bin'])->assertOk()->assertJsonMissing(['lanjut' => true]);
        $this->assertSame('abcde', KlienPalsu::$file['/home/sub/x.bin']);
        $kirim('', ['jalur' => 'kosong.txt'])->assertOk();
        $this->assertSame('', KlienPalsu::$file['/home/kosong.txt']);
        $kirim('zz', ['ukuran' => 9, 'mulai' => 7])->assertStatus(422); // potongan awalnya tidak pernah sampai

        $zip = new ZipArchive;
        $zip->open($f = storage_path('uji.zip'), ZipArchive::CREATE);
        $zip->addFromString('../../kabur.txt', 'aman');
        $zip->addFromString('d/isi.txt', 'dalam');
        $zip->addEmptyDir('hampa');
        $zip->close();
        $kirim(file_get_contents($f), ['jalur' => 'Backup.ZIP', 'bongkar' => 1])->assertOk();
        $this->assertSame(['aman', 'dalam'], [KlienPalsu::$file['/home/Backup/kabur.txt'], KlienPalsu::$file['/home/Backup/d/isi.txt']]);
        $this->assertContains('/home/Backup/hampa', KlienPalsu::$folder);
        $kirim('bukan zip', ['jalur' => 'b.zip', 'bongkar' => 1])->assertStatus(422);
        $this->assertSame([], File::files(Unggahan::folder())); // tidak ada sisa
    }

    public function test_membaca_jawaban_server_lama(): void
    {
        $this->travelTo('2026-02-01 00:00:00');
        $isi = Klien::bacaList([
            'total 3',
            'drwxr-xr-x   2 ftp  ftp      4096 Jan 14 10:00 dua kata',
            '-rw-r--r--   1 ftp  ftp   1234567 Nov 14  2024 a -> b.txt',
            'lrwxrwxrwx   1 ftp  ftp         7 Jan 14 10:00 kini -> /srv/x',
            '11-14-25  10:00AM       <DIR>          Data IIS',
            '11-14-2025  01:05PM                 42 log.txt',
        ]);
        $this->assertSame([['dua kata', 'folder', 4096], ['a -> b.txt', 'file', 1234567], ['kini', 'tautan', 7], ['Data IIS', 'folder', 0], ['log.txt', 'file', 42]], array_map(fn ($i) => [$i['nama'], $i['tipe'], $i['ukuran']], $isi));
        $this->assertSame(['2024-11-14 00:00', '2025-11-14 13:05'], array_map(fn ($i) => now()->setTimestamp($isi[$i]['waktu'])->timezone('Asia/Jakarta')->format('Y-m-d H:i'), [1, 4]));
        $this->assertSame(['/b/c ', '/', 'x', '/a'], [Klien::alamat("a/../b//./c \n/"), Klien::induk('/a'), Klien::nama('/a/x/'), Klien::induk('/a/b')]);
    }

    public function test_hak_akses(): void
    {
        $akun = fn (array $h) => User::factory()->create(['role_id' => Role::create(['nama' => implode($h), 'halaman' => $h])->id]);
        $this->actingAs($akun(['data-teknis']))->getJson('/ftp-client')->assertForbidden();
        $this->postJson('/ftp-client/sambung', self::SERVER)->assertForbidden();
        $this->getJson('/ftp-client/unduh?path=/')->assertForbidden();
        $this->actingAs($akun(['ftp-client']))->get('/ftp-client')->assertOk();
    }
}

/** Server FTP di memori. */
class KlienPalsu extends Klien
{
    public static array $file = [];

    public static array $folder = [];

    public static array $masuk = [];

    public function __construct(private array $masukan)
    {
        parent::__construct($masukan);
    }

    public function sambung(): static
    {
        self::$masuk[] = $this->masukan;

        return $this->masukan['password'] === ' rahasia ' ? $this : throw new GalatFtp(__('Login gagal: username atau password salah.'));
    }

    public function folderAwal(): string
    {
        return '/home';
    }

    public function isi(string $folder): array
    {
        return array_map(fn (string $f) => ['nama' => self::nama($f), 'tipe' => 'file', 'ukuran' => strlen(self::$file[$f]), 'waktu' => null, 'izin' => ''],
            array_values(array_filter(array_keys(self::$file), fn (string $f) => self::induk($f) === self::alamat($folder))));
    }

    public function buatFolder(string $folder): void
    {
        self::$folder[] = self::alamat($folder);
    }

    public function unggah(string $lokal, string $tujuan): void
    {
        self::$file[self::alamat($tujuan)] = file_get_contents($lokal);
    }

    public function unduh(string $asal, string $lokal): void
    {
        file_put_contents($lokal, self::$file[$asal] ?? throw new GalatFtp('tidak ada'));
    }

    public function hapus(string $alamat, bool $folder): void
    {
        if (self::alamat($alamat) === '/') {
            throw new GalatFtp('tidak boleh');
        }
        unset(self::$file[self::alamat($alamat)]);
    }

    public function gantiNama(string $dari, string $ke): void
    {
        self::$file[$ke] = self::$file[$dari];
        unset(self::$file[$dari]);
    }
}
