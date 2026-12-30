<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Dude\Basisdata;
use App\Services\Dude\M2;
use App\Services\Dude\Server;
use App\Services\Dude\Simpanan;
use App\Services\Dude\Susunan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;
use UnexpectedValueException;

class DudeTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/dude-tes-'.getmypid().'-'.uniqid();
        File::ensureDirectoryExists($this->folder);
        config(['dude' => ['host' => '192.0.2.1', 'port' => 22, 'user' => 'baca', 'sandi' => 'RahasiaServer', 'sidik' => 'SHA256:x', 'folder' => $this->folder]]);
    }

    protected function tearDown(): void
    {
        gc_collect_cycles(); // lepaskan file SQLite sebelum foldernya dihapus
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    // ---- Sambungan ----

    public function test_hasil_dude_print_dan_log_diuraikan(): void
    {
        $this->assertSame(['enabled' => 'yes', 'data-directory' => 'disk1/dude', 'status' => 'running'],
            Server::uraikan("         enabled: yes\r\n  data-directory: disk1/dude\r\n          status: running\r\n\r\n"));
        $this->assertSame([['2026-12-21 09:19:55', 'Device A added']],
            Server::uraikanLog(" 2026-12-21 09:19:55 dude,info Device A added\r\n 2026-12-21 09:20:00 system,info user masuk\r\n"));
    }

    public function test_tanpa_sidik_password_tidak_dikirim(): void
    {
        $this->expectExceptionMessage('password tidak dikirim');
        (new Server(['host' => '127.0.0.1', 'port' => 1, 'user' => 'x', 'sandi' => 'y', 'sidik' => '']))->login();
    }

    public function test_perintah_menolak_kalau_belum_diatur(): void
    {
        config(['dude.host' => '']);
        $this->artisan('dude:uji')->expectsOutputToContain('DUDE_HOST')->assertFailed();
        $this->artisan('dude:pantau --sekali')->expectsOutputToContain('DUDE_HOST')->assertFailed();
    }

    // ---- Membaca dude.db ----

    public function test_tabel_sqlite_terbaca_sama_dengan_pustaka_aslinya(): void
    {
        [$file, $db] = $this->sqlite();
        $db->exec('CREATE TABLE besar (id INTEGER PRIMARY KEY, isi BLOB, angka, teks)');
        $s = $db->prepare('INSERT INTO besar VALUES (?, ?, ?, ?)');
        $db->beginTransaction();
        for ($i = 1; $i <= 6000; $i++) {
            foreach ([$i * 7_000_000_000, $i % 500 ? 'x'.$i : random_bytes(9000 + $i), [null, 0, 1, -5, 200, -70000, 0.125, 1 << 40][$i % 8], str_repeat('a', $i % 90)] as $k => $v) {
                $s->bindValue($k + 1, $v, is_int($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
            }
            $s->execute();
        }
        $db->commit();
        $db->exec('UPDATE besar SET angka = 0.125 WHERE angka = \'0.125\'');
        $aslinya = fn (string $syarat = '1') => $db->query("SELECT * FROM besar WHERE {$syarat} ORDER BY id")->fetchAll(PDO::FETCH_NUM);
        $dibaca = 0;
        $b = $this->basisdata($file, $dibaca);
        // Kolom kunci tersimpan kosong di barisnya.
        $rapi = fn (iterable $x) => array_map(fn ($r) => [$r[0], ...array_slice($r[1], 1)], iterator_to_array($x, false));

        $this->assertTrue($aslinya() === $rapi($b->baris('besar')));

        $dibaca = 0;
        [$a, $z] = [3000 * 7_000_000_000, 3010 * 7_000_000_000];
        $this->assertTrue($aslinya("id BETWEEN {$a} AND {$z} OR id = 7000000000") === $rapi($b->baris('besar', [[$a, $z], [7_000_000_000, 7_000_000_000]])));
        $this->assertLessThan(14, $dibaca, 'Rentang kecil tidak boleh membaca seluruh tabel.');
    }

    public function test_halaman_yang_sedang_ditulis_ditolak(): void
    {
        [$file, $db] = $this->sqlite();
        $db->exec('CREATE TABLE t (id INTEGER PRIMARY KEY)');
        $db->exec('INSERT INTO t VALUES (1)');
        $b = new Basisdata(fn ($nomor, $ukuran) => array_combine($nomor, array_map(fn ($n) => $n === 1 ? substr(file_get_contents($file), 0, $ukuran) : str_repeat("\0", $ukuran), $nomor)));
        $this->expectException(UnexpectedValueException::class);
        iterator_to_array($b->baris('t'), false);
    }

    public function test_objek_m2_diuraikan(): void
    {
        $this->assertSame([1 => true, 2 => false, 3 => 7, 4 => 0xFFFFFFFF, 5 => 'Halo', 6 => str_repeat('p', 300), 7 => [1, 2], 8 => ['a', 'bc'], 9 => 1 << 40],
            M2::urai('M2'."\1\0\0\1"."\2\0\0\0"."\3\0\0\x09\7"."\4\0\0\x08\xFF\xFF\xFF\xFF"."\5\0\0\x21\4Halo"."\6\0\0\x20".pack('v', 300).str_repeat('p', 300)
                ."\7\0\0\x88\2\0".pack('VV', 1, 2)."\x08\0\0\xA0\2\0\1\0a\2\0bc"."\x09\0\0\x10".pack('P', 1 << 40)));
        $this->expectException(UnexpectedValueException::class);
        M2::urai('M2'."\1\0\0\x21\x09abc");
    }

    public function test_username_dan_password_device_tidak_ikut_disalin(): void
    {
        $device = [0xFF0001 => [15], 0xFE0010 => "RO \xE9 PUSAT", 0x101F40 => [unpack('V', pack('C4', 10, 1, 2, 3))[1]], 0x101F41 => [], 0x101F44 => "\x00\x0C\x42\xAA\xBB\xCC", 0x101F46 => 'penggunaRahasia',
            0x101F47 => 'sandiRahasia', 0x101F4A => true, 0x101F4C => 0xFFFFFFFF, 0x101F4E => 0xFFFFFFFF, 0x101F51 => true, 0x101F57 => [], 0x101F58 => 'kolomRahasia'];
        $snmp = [0xFF0001 => [58], 0xFE0010 => 'v2', 0x113C68 => 1, 0x113C6A => 161, 0x113C69 => 'communityRahasia'];
        $s = (new Susunan([5 => $device, 6 => $snmp]))->struktur();
        $this->assertSame(['n' => 'RO é PUSAT', 'ip' => ['10.1.2.3'], 'mac' => ['00:0C:42:AA:BB:CC'], 'ros' => true], $s['device'][5]);
        $this->assertStringNotContainsString('Rahasia', Simpanan::json($s));
    }

    // ---- Gangguan ----

    public function test_gangguan_dibaca_ulang_hanya_yang_perlu(): void
    {
        $this->assertNull(Simpanan::rentangGangguan([]));
        $lama = 1_700_000_000 << 32 | 11;
        $down = 1_700_000_000 << 32 | 12;
        $baru = 1_797_000_000 << 32 | 13;
        Simpanan::simpanGangguan([[$lama, [null, 11, 1, 9, 1_700_000_000, 1, 0]], [$down, [null, 12, 2, 9, 1_700_000_000, 1, 0]], [$baru, [null, 13, 3, 9, 1_797_000_000, 0, 60]]], true);
        // Layanan 11 sudah up, jadi barisnya perlu dibaca ulang; layanan 12 masih down.
        $this->assertSame([[(1_797_000_000 - 600) << 32, PHP_INT_MAX], [$lama, $lama]], Simpanan::rentangGangguan([11 => [1, 0], 12 => [2, 0], 13 => [1, 0]]));
        Simpanan::simpanGangguan([[$lama, [null, 11, 1, 9, 1_700_000_000, 0, 500]]], false);
        [$jumlah, $baris] = Simpanan::cariGangguan(['status' => 0], 0, 10);
        $this->assertSame([2, [1_797_000_000, 60, 0, 3, 13, 9], 500], [$jumlah, $baris[0], $baris[1][1]]);
    }

    public function test_sinkron_berhenti_setelah_halaman_ditutup(): void
    {
        $this->assertFalse(Simpanan::dilihat());
        touch($this->folder.'/dilihat', time() - 100);
        clearstatcache();
        $this->assertTrue(Simpanan::dilihat());
        touch($this->folder.'/dilihat', time() - 130);
        clearstatcache();
        $this->assertFalse(Simpanan::dilihat());
    }

    public function test_cron_menyalin_tiap_5_menit_walau_halaman_tidak_dibuka(): void
    {
        config(['dude.host' => '127.0.0.1', 'dude.port' => 1]);
        $this->assertTrue(Simpanan::waktunya());
        touch($this->folder.'/dicoba', time() - Simpanan::SELANG - 1);
        $this->artisan('dude:pantau --tunggu=1 --sekali')->assertFailed();
        $this->assertNotEmpty(Simpanan::data('info.json')['galat']);
        // Percobaan yang gagal juga dihitung, jadi tidak langsung diulang.
        $this->assertFalse(Simpanan::waktunya());
    }

    public function test_cron_selesai_kalau_halaman_tidak_dibuka_dan_salinannya_baru(): void
    {
        touch($this->folder.'/dicoba');
        $this->artisan('dude:pantau --tunggu=1')->assertSuccessful();
        $this->assertFileDoesNotExist($this->folder.'/info.json');
    }

    // ---- Halaman ----

    public function test_halaman_hanya_untuk_yang_diberi_akses(): void
    {
        $this->get('/the-dude')->assertRedirect(route('login'));
        // Centang lama 'the-dude-senior' dibuat sewaktu halamannya masih "Coming soon", jadi tidak membuka halaman ini.
        $biasa = User::factory()->create(['role_id' => Role::create(['nama' => 'Tamu', 'admin' => false, 'bawaan' => false, 'halaman' => ['dashboard', 'the-dude-senior']])->id]);
        $this->actingAs($biasa)->get('/the-dude')->assertRedirect(route('dashboard'));
        foreach (['data', 'toko', 'gangguan', 'riwayat/1/jam', 'ikon/router.svg'] as $x) {
            $this->actingAs($biasa)->getJson('/the-dude/'.$x)->assertForbidden();
        }
        $isi = $this->actingAs($this->admin())->get('/the-dude')->assertOk()->assertSee('Jumlah device yang down')->getContent();
        $this->assertStringNotContainsString('RahasiaServer', $isi);
        $this->get('/menu/the-dude-senior')->assertRedirect('/the-dude');
    }

    public function test_tanpa_pengaturan_halaman_memberi_tahu(): void
    {
        config(['dude.sandi' => '']);
        $this->actingAs($this->admin())->get('/the-dude')->assertOk()->assertSee('DUDE_PASSWORD')->assertDontSee('data-dude');
    }

    public function test_data_hanya_mengirim_bagian_yang_berubah(): void
    {
        $this->actingAs($this->admin())->getJson('/the-dude/data')->assertOk()->assertJsonMissingPath('struktur')->assertJsonStructure(['info' => ['sekarang']]);
        $this->isi();
        $this->getJson('/the-dude/data')->assertOk()->assertJsonPath('struktur.device.1.n', 'TOKO A')->assertJsonPath('status.11.0', 2);
        $this->getJson('/the-dude/data?struktur=s1&status=t0')->assertOk()->assertJsonMissingPath('struktur')->assertJsonPath('status.11.0', 2)->assertJsonPath('info.struktur', 's1');
    }

    public function test_persen_toko_up_dan_down_di_dashboard(): void
    {
        config(['dude.peta_toko' => ['toko a ', 'TOKO B']]);
        $device = fn (int ...$id) => array_map(fn ($i) => ['i' => $i, 't' => 0, 'o' => $i], $id);
        Simpanan::tulis('struktur.json', Simpanan::json([
            'peta' => [9 => ['n' => 'TOKO A'], 8 => ['n' => 'TOKO B'], 7 => ['n' => 'BACKBONE']],
            // Device 1 ada dua kali di satu map dan juga di map lain: dihitung sekali.
            'item' => [9 => [...$device(1, 1, 2, 3, 5, 6), ['i' => 90, 't' => 1, 'o' => 4]], 8 => $device(1, 4), 7 => $device(7)],
            'device' => [1 => ['n' => 'SATU'], 2 => ['n' => 'DUA'], 3 => ['n' => 'TIGA', 'mati' => true], 4 => ['n' => 'EMPAT'], 5 => ['n' => 'LIMA'], 6 => ['n' => 'BELUM'], 7 => ['n' => 'BUKAN TOKO']],
            'layanan' => [11 => [1, 5, 1], 12 => [2, 5, 1], 13 => [3, 5, 1], 14 => [4, 5, 1], 15 => [4, 6, 1], 16 => [5, 5, 1], 17 => [6, 5, 1], 18 => [7, 5, 1]],
        ]));
        // EMPAT masih membalas di satu layanan; BELUM belum pernah diperiksa.
        Simpanan::tulis('status.json', Simpanan::json([11 => [2, 100], 12 => [1, 50], 13 => [2, 1], 14 => [2, 90], 15 => [1, 80], 16 => [3, 200], 17 => [0, 0], 18 => [2, 300]]));
        Simpanan::catat(['struktur' => 's1', 'status' => 't1', 'dibaca' => time()]);

        $this->actingAs($this->admin())->getJson('/the-dude/toko')->assertOk()
            ->assertJsonPath('jumlah', 4)->assertJsonPath('up', 2)->assertJsonPath('down', 2)
            ->assertJsonPath('peta', [['nama' => 'TOKO A', 'jumlah' => 3, 'up' => 1, 'down' => 2], ['nama' => 'TOKO B', 'jumlah' => 2, 'up' => 1, 'down' => 1]])
            ->assertJsonPath('down_baru.0', ['nama' => 'LIMA', 'peta' => 'TOKO A', 'sejak' => 200])->assertJsonPath('up_baru.0.nama', 'EMPAT');
        $this->getJson('/the-dude/toko?versi=s1t1')->assertOk()->assertJsonMissingPath('peta')->assertJsonStructure(['dibaca', 'sekarang']);
        $this->get('/dashboard')->assertOk()->assertSee('Toko up')->assertSee('Mau Lihat Map The dude?')->assertSee('dasbor-peta.js')->assertSee('data-dasbor-dude', false)->assertDontSee('Uptime jaringan')->assertDontSee('Trafik puncak');

        config(['dude.sandi' => '']);
        $this->get('/dashboard')->assertOk()->assertSee('Server The Dude belum diatur.')->assertDontSee('Mau Lihat Map The dude?')->assertDontSee('data-dasbor-dude', false);
        $biasa = User::factory()->create(['role_id' => Role::create(['nama' => 'Tamu', 'admin' => false, 'bawaan' => false, 'halaman' => ['dashboard']])->id]);
        $this->actingAs($biasa)->get('/dashboard')->assertOk()->assertSee('Akun Anda belum diberi akses ke The Dude.')->assertDontSee('Mau Lihat Map The dude?')->assertDontSee('dasbor-peta.js')->assertDontSee('data-dasbor-dude', false);
    }

    public function test_daftar_gangguan_disaring_dan_diekspor(): void
    {
        $this->isi();
        $this->actingAs($this->admin())->getJson('/the-dude/gangguan')->assertOk()->assertJsonPath('jumlah', 2)->assertJsonPath('baris.0.3', 2);
        $this->getJson('/the-dude/gangguan?cari=toko+a')->assertJsonPath('jumlah', 1)->assertJsonPath('baris.0.3', 1);
        $this->getJson('/the-dude/gangguan?cari=10.0.0.2')->assertJsonPath('jumlah', 1)->assertJsonPath('baris.0.3', 2);
        $this->getJson('/the-dude/gangguan?cari=tidakada')->assertJsonPath('jumlah', 0);
        $this->getJson('/the-dude/gangguan?status=1')->assertJsonPath('jumlah', 1);
        $this->getJson('/the-dude/gangguan?perangkat=2&urut=lama&naik=1')->assertJsonPath('jumlah', 1);
        $this->getJson('/the-dude/gangguan?banyak=9999')->assertUnprocessable();
        $csv = $this->get('/the-dude/gangguan?csv=1')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=RUMUS", $csv);
        $this->assertStringContainsString('"TOKO A",ping,"PETA UTAMA"', $csv);
    }

    public function test_grafik_dan_ikon(): void
    {
        $this->isi();
        $this->actingAs($this->admin())->getJson('/the-dude/riwayat/99/jam')->assertNotFound();
        $this->getJson('/the-dude/riwayat/11/abad')->assertNotFound();
        file_put_contents($this->folder.'/ikon-router.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->get('/the-dude/ikon/router.svg')->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->assertHeader('Content-Security-Policy');
        $this->get('/the-dude/ikon/..%2Finfo.json')->assertNotFound();
        $this->get('/the-dude/ikon/tidakada.svg')->assertNotFound();
    }

    // ---- Pembantu ----

    private function admin(): User
    {
        return User::factory()->create(['role_id' => Role::where('admin', true)->value('id')]);
    }

    /** @return array{string, PDO} */
    private function sqlite(): array
    {
        $file = $this->folder.'/uji.db';

        return [$file, new PDO('sqlite:'.$file)];
    }

    private function basisdata(string $file, int &$dibaca): Basisdata
    {
        $isi = file_get_contents($file);

        return new Basisdata(function (array $nomor, int $ukuran) use ($isi, &$dibaca) {
            $dibaca += count($nomor);

            return array_combine($nomor, array_map(fn ($n) => substr($isi, ($n - 1) * $ukuran, $ukuran), $nomor));
        });
    }

    private function isi(): void
    {
        Simpanan::tulis('struktur.json', Simpanan::json([
            'device' => [1 => ['n' => 'TOKO A', 'ip' => ['10.0.0.1']], 2 => ['n' => '=RUMUS', 'ip' => ['10.0.0.2']]],
            'layanan' => [11 => [1, 5, 1], 12 => [2, 5, 1]], 'probe' => [5 => ['ping', 1, 0]], 'peta' => [9 => ['n' => 'PETA UTAMA']],
        ]));
        Simpanan::tulis('status.json', Simpanan::json([11 => [2, 100], 12 => [1, 50]]));
        Simpanan::tulis('sumber.json', Simpanan::json([11 => 21]));
        Simpanan::catat(['struktur' => 's1', 'status' => 't1', 'waktu' => time()]);
        Simpanan::simpanGangguan([[1 << 32 | 11, [null, 11, 1, 9, time() - 900, 1, 0]], [2 << 32 | 12, [null, 12, 2, 9, time() - 300, 0, 120]]], true);
    }
}
