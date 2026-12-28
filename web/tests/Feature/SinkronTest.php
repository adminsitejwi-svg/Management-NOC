<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Pemantauan\Perangkat;
use App\Services\Sinkron;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Portalnya palsu (Http::fake), jadi dev.jwi.id tidak pernah dihubungi. */
class SinkronTest extends TestCase
{
    use RefreshDatabase;

    private const KUNCI = 'kunci-uji-yang-panjangnya-lebih-dari-32-karakter';

    /** Isi portal: nama di API => baris */
    private array $portal;

    private int $kode = 200;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['sinkron.aktif' => true, 'sinkron.url' => 'https://portal.test/index.php', 'sinkron.kunci' => self::KUNCI]);
        $this->portal = [
            'dc' => [['id' => 3, 'kode_dc' => 'DC001', 'nama_dc' => 'APJII', 'status' => 1]],
            'rak' => [['id' => 4, 'data_center_id' => 3, 'kode_rak' => 'R1', 'nama_rak' => 'Rak 1', 'ukuran_u' => '42.00', 'status' => 1]],
            'perangkat' => [['id' => 6, 'data_rak_id' => 4, 'kode_perangkat' => 'P1', 'nama_perangkat' => 'Router', 'jenis_perangkat' => 'Router', 'ukuran_u' => '1.00', 'status' => 1]],
            'lokasi_dc' => [['id' => 20, 'nama_dc' => 'APJII', 'alamat_dc' => 'Cyber', 'lokasi_rak' => 'B3']],
            'interkoneksi' => [['id' => 2, 'kode_interkoneksi' => '030SY', 'customer' => 'A', 'data_center_id' => 20, 'sumber' => 'S', 'tujuan' => 'T', 'file_dokumen' => null, 'file_dokumen_asli' => null]],
            // Portal masih mengirim device, tetapi tidak dipakai lagi.
            'device' => [['id' => 8, 'hostname' => 'OLT JWI', 'ip_address' => '192.0.2.54']],
            'topologi' => [['id' => 1, 'nama' => 'Tes', 'keterangan' => null, 'sidik' => 'a']],
        ];
        Http::preventStrayRequests();
        Http::fake(fn (Request $r) => $r->hasHeader('X-Sinkron-Kunci', self::KUNCI) && $this->kode === 200
            ? Http::response(str_contains($r->url(), 'interkoneksi-dokumen/') ? '%PDF-1.4 '.$this->portal['interkoneksi'][0]['file_dokumen'] : $this->jawab($r)) : Http::response('Not Found', 404));
    }

    private function bungkus(array $baris, array $kolom = ['id']): array
    {
        return ['kolom' => $baris ? array_keys($baris[0]) : $kolom, 'baris' => array_map(array_values(...), $baris)];
    }

    private function jawab(Request $r): array
    {
        return match (basename(parse_url($r->url(), PHP_URL_PATH))) {
            'utama' => array_map($this->bungkus(...), $this->portal),
            default => ['xml' => '<mxfile>a</mxfile>', 'ada_gambar' => false],
        };
    }

    private function sinkron(): bool
    {
        return (new Sinkron)->jalankan(fn () => null);
    }

    public function test_menambah_mengubah_menghapus_tanpa_dobel(): void
    {
        $this->assertTrue($this->sinkron(), (string) Sinkron::catatan('galat'));
        $this->assertTrue($this->sinkron());
        foreach (['md_data_center_dc', 'md_data_rak', 'md_data_perangkat', 'd_topologi', 'md_data_center', 'd_interkoneksi'] as $tabel) {
            $this->assertSame(1, DB::table($tabel)->count(), $tabel);
        }

        $this->portal['perangkat'][0]['nama_perangkat'] = 'Router Baru';
        $this->portal['topologi'] = [];
        $this->assertTrue($this->sinkron(), (string) Sinkron::catatan('galat'));
        $this->assertDatabaseHas('md_data_perangkat', ['id' => 6, 'nama_perangkat' => 'Router Baru']);
        $this->assertSame(0, DB::table('d_topologi')->count());
    }

    public function test_data_lokal_yang_sama_digabung_dan_yang_lain_aman(): void
    {
        $b = Sinkron::BATAS;
        DB::table('md_data_center_dc')->insert([['id' => $b, 'kode_dc' => 'DC001', 'nama_dc' => 'apjii'], ['id' => $b + 1, 'kode_dc' => 'DC009', 'nama_dc' => 'Sini']]);
        DB::table('md_data_rak')->insert(['id' => $b, 'data_center_id' => $b, 'kode_rak' => 'LOKAL', 'nama_rak' => 'Lokal', 'ukuran_u' => 42]);

        $this->assertTrue($this->sinkron(), (string) Sinkron::catatan('galat'));
        $this->assertEqualsCanonicalizing([3, $b + 1], DB::table('md_data_center_dc')->pluck('id')->all());
        $this->assertDatabaseHas('md_data_rak', ['id' => $b, 'data_center_id' => 3]);
    }

    public function test_portal_gagal_atau_kosong_tidak_menghapus_data(): void
    {
        for ($i = 10; $i < 14; $i++) {
            $this->portal['perangkat'][] = ['id' => $i, 'kode_perangkat' => "P{$i}"] + $this->portal['perangkat'][0];
        }
        // urutan kolom harus sama untuk semua baris
        $this->portal['perangkat'] = array_map(fn ($p) => array_replace(array_flip(array_keys($this->portal['perangkat'][0])), $p), $this->portal['perangkat']);
        $this->assertTrue($this->sinkron(), (string) Sinkron::catatan('galat'));

        $this->portal['perangkat'] = [];
        $this->assertFalse($this->sinkron());
        $this->assertSame(5, DB::table('md_data_perangkat')->count());

        $this->kode = 404;
        $this->assertFalse($this->sinkron());
        $this->assertStringContainsString('404', Sinkron::catatan('galat'));
    }

    public function test_data_portal_hanya_bisa_dibaca(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        $this->assertTrue($this->sinkron(), (string) Sinkron::catatan('galat'));
        $this->deleteJson(route('topologi.hapus', 1))->assertStatus(409);
        $this->assertSame(1, DB::table('d_topologi')->count());
        foreach (['infrastruktur', 'infrastruktur.interkoneksi', 'topologi'] as $rute) {
            $this->get(route($rute))->assertOk()->assertSee('Data dari portal.test');
        }
    }

    public function test_pemantauan_tidak_ikut_sinkron_dan_bebas_diubah(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        $isi = ['vendor' => 'Mikrotik', 'device_group' => 'Router', 'status' => 'Up'];
        DB::table(Perangkat::TABEL)->insert([
            ['id' => 5, 'hostname' => 'Manual', 'ip_address' => '192.0.2.5', 'snmp_community' => 'x'] + $isi,
            ['id' => 6, 'hostname' => 'Tanpa community', 'ip_address' => '192.0.2.6', 'snmp_community' => null] + $isi,
        ]);
        $this->assertTrue($this->sinkron(), (string) Sinkron::catatan('galat'));
        $this->assertSame([5, 6], DB::table(Perangkat::TABEL)->orderBy('id')->pluck('id')->all());
        $this->assertSame([5], array_column(Perangkat::jatuhTempo(), 'id'));

        $this->get(route('pemantauan.ubah', 5))->assertOk();
        foreach (['pemantauan', 'pemantauan.zte', 'trafik'] as $rute) {
            $this->followingRedirects()->get(route($rute))->assertOk()->assertDontSee('Data dari portal.test');
        }
        $this->delete(route('pemantauan.hapus', 5));
        $this->assertSame([6], DB::table(Perangkat::TABEL)->pluck('id')->all());
    }

    public function test_rak_lokal_dengan_kode_sama_ikut_digabung(): void
    {
        $b = Sinkron::BATAS;
        DB::table('md_data_center_dc')->insert(['id' => $b, 'kode_dc' => 'DC001', 'nama_dc' => 'APJII']);
        DB::table('md_data_rak')->insert(['id' => $b, 'data_center_id' => $b, 'kode_rak' => 'r1', 'nama_rak' => 'Lokal', 'ukuran_u' => 42]);
        DB::table('md_data_perangkat')->insert(['id' => $b, 'data_rak_id' => $b, 'kode_perangkat' => 'LOKAL', 'nama_perangkat' => 'L', 'jenis_perangkat' => 'L', 'ukuran_u' => 1]);

        $this->assertTrue($this->sinkron(), (string) Sinkron::catatan('galat'));
        $this->assertSame([4], DB::table('md_data_rak')->pluck('id')->all());
        $this->assertDatabaseHas('md_data_perangkat', ['id' => $b, 'data_rak_id' => 4]);
    }

    public function test_dokumen_interkoneksi_ikut_masuk_berganti_dan_terhapus(): void
    {
        $dokumen = fn () => DB::table('d_interkoneksi')->where('id', 2)->first(['file_dokumen', 'file_dokumen_asli']);
        $this->portal['interkoneksi'][0] = ['file_dokumen' => 'a.pdf', 'file_dokumen_asli' => 'Kontrak.pdf'] + $this->portal['interkoneksi'][0];
        $this->assertTrue($this->sinkron(), (string) Sinkron::catatan('galat'));
        $pertama = $dokumen();
        $this->assertSame('Kontrak.pdf', $pertama->file_dokumen_asli);
        $this->assertSame('%PDF-1.4 a.pdf', Storage::disk('local')->get($pertama->file_dokumen));

        // Tidak diunduh ulang selama berkasnya sama.
        $this->assertTrue($this->sinkron());
        $this->assertEquals($pertama, $dokumen());

        $this->portal['interkoneksi'][0]['file_dokumen'] = 'b.pdf';
        $this->assertTrue($this->sinkron());
        $this->assertSame('%PDF-1.4 b.pdf', Storage::disk('local')->get($dokumen()->file_dokumen));
        $this->assertCount(1, Storage::disk('local')->files('interkoneksi'));

        $this->actingAs(User::factory()->administrator()->create());
        $this->get(route('infrastruktur.interkoneksi.dokumen', 2))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->delete(route('infrastruktur.interkoneksi.hapus', 2))->assertSessionHas('gagal');
        $this->put(route('infrastruktur.interkoneksi.dc.ubah', 20), [])->assertSessionHas('gagal');

        $this->portal['interkoneksi'] = $this->portal['lokasi_dc'] = [];
        $this->assertTrue($this->sinkron(), (string) Sinkron::catatan('galat'));
        $this->assertSame([0, 0], [DB::table('d_interkoneksi')->count(), DB::table('md_data_center')->count()]);
        $this->assertSame([], Storage::disk('local')->files('interkoneksi'));
    }

    public function test_interkoneksi_lokal_yang_sama_digabung_bersama_dokumennya(): void
    {
        $b = Sinkron::BATAS;
        DB::table('md_data_center')->insert([['id' => $b, 'nama_dc' => 'apjii', 'alamat_dc' => 'X', 'lokasi_rak' => 'b3'], ['id' => $b + 1, 'nama_dc' => 'APJII', 'alamat_dc' => 'X', 'lokasi_rak' => 'Lain']]);
        $isi = ['customer' => 'L', 'data_center_id' => $b, 'sumber' => 'S', 'tujuan' => 'T'];
        DB::table('d_interkoneksi')->insert([['id' => $b, 'kode_interkoneksi' => '030sy', 'file_dokumen' => 'interkoneksi/l.pdf'] + $isi, ['id' => $b + 1, 'kode_interkoneksi' => 'SINI', 'file_dokumen' => null] + $isi]);
        Storage::disk('local')->put('interkoneksi/l.pdf', 'isi');

        $this->assertTrue($this->sinkron(), (string) Sinkron::catatan('galat'));
        $this->assertEqualsCanonicalizing([20, $b + 1], DB::table('md_data_center')->pluck('id')->all());
        $this->assertEqualsCanonicalizing([[2, 20], [$b + 1, 20]], DB::table('d_interkoneksi')->get()->map(fn ($i) => [$i->id, $i->data_center_id])->all());
        $this->assertDatabaseHas('d_interkoneksi', ['id' => 2, 'customer' => 'A', 'file_dokumen' => 'interkoneksi/l.pdf']);
        Storage::disk('local')->assertExists('interkoneksi/l.pdf');
    }

    public function test_portal_dengan_api_versi_lama_tetap_jalan(): void
    {
        $this->assertTrue($this->sinkron());
        unset($this->portal['lokasi_dc'], $this->portal['interkoneksi']);
        $this->assertTrue($this->sinkron(), (string) Sinkron::catatan('galat'));
        $this->assertSame(1, DB::table('d_interkoneksi')->count());
    }

    public function test_sinkron_dimatikan_datanya_tetap_ada_dan_bisa_diubah(): void
    {
        $this->assertTrue($this->sinkron());
        $admin = User::factory()->administrator()->create();
        $this->actingAs($admin)->get('/infrastructure')->assertSee('info-sinkron', false);

        config(['sinkron.aktif' => false]);
        $this->portal['dc'][0]['nama_dc'] = 'Berubah di portal';
        $this->artisan('sinkron:portal --paksa')->assertSuccessful();
        $this->assertFalse(Sinkron::jatuhTempo());
        $this->assertFalse(Sinkron::milikPortal(3));
        $this->assertSame('APJII', DB::table('md_data_center_dc')->where('id', 3)->value('nama_dc'));
        foreach (['/infrastructure', '/infrastructure/interkoneksi', '/network-topology'] as $alamat) {
            $this->get($alamat)->assertOk()->assertDontSee('info-sinkron', false);
        }
        $this->post('/sinkron')->assertNotFound();
    }

    public function test_tombol_sinkron_hanya_untuk_administrator(): void
    {
        $this->actingAs(User::factory()->create())->post(route('sinkron'))->assertForbidden();
        $this->actingAs(User::factory()->administrator()->create())->post(route('sinkron'))->assertSessionHas('sukses');
    }
}
