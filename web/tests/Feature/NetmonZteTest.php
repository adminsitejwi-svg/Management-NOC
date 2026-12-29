<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Pemantauan\Olt;
use App\Services\Pemantauan\OltGpon;
use App\Services\Pemantauan\OltSsh;
use App\Services\Pemantauan\Perangkat;
use App\Services\Pemantauan\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** OLT-nya palsu (OltPalsu), jadi tidak ada SSH yang benar-benar dibuka. */
class NetmonZteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['pemantauan.zte' => true]);
        OltPalsu::$sidik = 'SHA256:satu';
        OltPalsu::$login = [];
        $this->app->bind(OltSsh::class, fn ($app, array $p) => new OltPalsu(...array_values($p)));
    }

    private function admin(): static
    {
        return $this->actingAs(User::factory()->administrator()->create());
    }

    private function device(array $ganti = []): int
    {
        return DB::table(Perangkat::TABEL)->insertGetId($ganti + [
            'hostname' => 'OLT-UJI', 'ip_address' => '192.0.2.20', 'vendor' => 'ZTE', 'device_group' => 'OLT', 'snmp_version' => 'v2c', 'snmp_port' => 161, 'polling_interval' => 60,
        ]);
    }

    private function simpanAkun(int $id, array $ganti = [])
    {
        return $this->postJson(route('pemantauan.zte.akun', $id), $ganti + ['ssh_user' => 'noc', 'ssh_password' => 'sandi-benar', 'ssh_host' => '', 'ssh_port' => 22]);
    }

    public function test_dinonaktifkan(): void
    {
        config(['pemantauan.zte' => false]);
        $id = $this->device();
        $this->admin();
        $this->get('/network-monitoring/netmon-zte')->assertNotFound();
        $this->getJson(route('pemantauan.zte.onu', [$id, 'pon' => '1/1/1']))->assertNotFound();
        $this->simpanAkun($id)->assertNotFound();
        $this->get(route('pemantauan.tambah', ['asal' => 'zte']))->assertOk()->assertDontSee('name="asal"', false);
        $this->artisan('pantau:zte')->expectsOutputToContain('dinonaktifkan')->assertSuccessful();
        $this->assertDatabaseHas(Perangkat::TABEL, ['id' => $id]);
    }

    public function test_mengikuti_hak_akses_network_monitoring(): void
    {
        $id = $this->device();
        $this->get(route('pemantauan.zte'))->assertRedirect(route('login'));

        $user = User::factory()->create();
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['dashboard']]);
        $user->forceFill(['role_id' => $role->id])->save();
        $this->actingAs($user)->get(route('pemantauan.zte'))->assertRedirect()->assertSessionHas('gagal');
        $this->getJson(route('pemantauan.zte.onu', [$id, 'pon' => '1/1/1']))->assertForbidden();
        $this->simpanAkun($id)->assertForbidden();

        $role->update(['halaman' => ['pemantauan-jaringan']]);
        $this->actingAs($user->fresh())->get(route('pemantauan.zte'))->assertOk();
    }

    public function test_halaman_kosong_mengarahkan_ke_tambah_olt_lalu_kembali(): void
    {
        $this->admin();
        $this->device(['hostname' => 'SW-01', 'vendor' => 'Cisco', 'device_group' => 'Switch']);
        $this->get(route('pemantauan.zte'))->assertOk()->assertSee('Belum ada OLT.')->assertSee('asal=zte', false);

        $judul = DB::table('md_device_judul')->insertGetId(['pt' => 'juragan-wifi-indonesia', 'nama' => 'Uji']);
        $this->get(route('pemantauan.tambah', ['pt' => 'juragan-wifi-indonesia', 'asal' => 'zte']))->assertOk()->assertSee('name="asal" value="zte"', false);
        $this->post(route('pemantauan.buat'), [
            'asal' => 'zte', 'pt' => 'juragan-wifi-indonesia', 'judul_id' => $judul, 'hostname' => 'OLT-BARU', 'ip_address' => '192.0.2.21', 'vendor' => 'ZTE', 'device_group' => 'OLT',
            'snmp_version' => 'v2c', 'snmp_port' => 161, 'polling_interval' => 60, 'snmp_community_pilih' => 'manual', 'snmp_community' => 'uji',
        ])->assertSessionHasNoErrors()->assertRedirect(route('pemantauan.zte', ['id' => DB::table(Perangkat::TABEL)->max('id')]));
        $this->get(route('pemantauan.zte'))->assertOk()->assertSee('OLT-BARU')->assertSee('Akun SSH OLT belum diatur.');
    }

    public function test_akun_ssh_diuji_dan_passwordnya_dijaga(): void
    {
        $this->admin();
        $id = $this->device();
        $this->simpanAkun($id, ['ssh_password' => ''])->assertJson(['ok' => false]);
        $this->simpanAkun($id, ['ssh_password' => 'salah'])->assertJson(['ok' => false]);
        $this->assertDatabaseCount('d_olt_ssh', 0);

        $this->simpanAkun($id)->assertJson(['ok' => true]);
        $akun = DB::table('d_olt_ssh')->first();
        $this->assertStringNotContainsString('sandi-benar', $akun->ssh_password);
        $this->assertSame('sandi-benar', Perangkat::dekripsi($akun->ssh_password));
        $this->get(route('pemantauan.zte'))->assertOk()->assertSee('noc@192.0.2.20')->assertDontSee('sandi-benar')->assertDontSee($akun->ssh_password);

        // Tanpa mengetik ulang, password lama hanya boleh ke tujuan dan kunci server yang sama.
        OltPalsu::$login = [];
        $this->simpanAkun($id, ['ssh_password' => '', 'ssh_host' => '192.0.2.99'])->assertJson(['ok' => false]);
        $this->simpanAkun($id, ['ssh_password' => '', 'ssh_port' => 2222])->assertJson(['ok' => false]);
        OltPalsu::$sidik = 'SHA256:dua';
        $this->simpanAkun($id, ['ssh_password' => ''])->assertJson(['ok' => false]);
        $this->getJson(route('pemantauan.zte.detail', [$id, 'onu' => '1/1/1:1']))->assertJson(['ok' => false]);
        $this->assertSame([], OltPalsu::$login);
        OltPalsu::$sidik = 'SHA256:satu';
        $this->simpanAkun($id, ['ssh_password' => ''])->assertJson(['ok' => true]);

        $this->simpanAkun($id, ['ssh_user' => 'a b'])->assertStatus(422);
        $this->simpanAkun($this->device(['hostname' => 'RTR', 'ip_address' => '192.0.2.30', 'vendor' => 'Cisco', 'device_group' => 'Router']))->assertNotFound();
    }

    public function test_sinkron_lalu_tabel_detail_dan_riwayat(): void
    {
        $this->admin();
        $id = $this->device();
        $this->simpanAkun($id)->assertJson(['ok' => true]);
        DB::table('d_device_interface')->insert([
            ['device_id' => $id, 'if_index' => 1, 'if_name' => 'gpon_olt-1/1/1', 'oper_status' => 1],
            ['device_id' => $id, 'if_index' => 2, 'if_name' => 'gpon_olt-1/1/9', 'oper_status' => 2],
        ]);
        DB::table('d_olt_onu')->insert(['device_id' => $id, 'pon' => '1/1/1', 'onu' => '1/1/1:77', 'rx' => -20]);

        $this->assertCount(1, Olt::jatuhTempo());
        Olt::sinkron(false, fn () => null);
        $this->assertSame([], Olt::jatuhTempo());
        $this->assertDatabaseHas('d_olt_sync', ['device_id' => $id, 'ok' => 1, 'jumlah_pon' => 2, 'jumlah_onu' => 4, 'nama_dibaca' => 4]);
        $this->assertDatabaseMissing('d_olt_onu', ['onu' => '1/1/1:77']);

        $this->getJson(route('pemantauan.zte.pon', $id))->assertJson(['ok' => true, 'galat' => null, 'pon' => [
            ['pon' => '1/1/1', 'onu' => 3, 'masalah' => 1, 'na' => 1, 'mati' => false], ['pon' => '1/1/2', 'onu' => 1], ['pon' => '1/1/9', 'onu' => 0, 'mati' => true],
        ]]);

        $isi = $this->getJson(route('pemantauan.zte.onu', [$id, 'pon' => '1/1/1', 'mode' => 'auto']))->assertOk()->json();
        $this->assertSame('db', $isi['sumber']);
        $this->assertSame([['1/1/1:1', -18.602, 'normal', 'Plg 1'], ['1/1/1:2', -26.1, 'lemah', 'Plg 2'], ['1/1/1:10', null, 'na', 'Plg 10']],
            array_map(fn ($b) => [$b['id'], $b['rx'], $b['mutu'], $b['nama']], $isi['baris']));
        $this->assertSame('1/1/1', DB::table('d_olt_ssh')->value('pon_default'));

        // Refresh dari OLT tidak menambah riwayat; hanya sinkron yang mencatat.
        $this->getJson(route('pemantauan.zte.onu', [$id, 'pon' => '1/1/1', 'mode' => 'live']))->assertJson(['ok' => true, 'sumber' => 'live']);
        $this->assertDatabaseCount('d_olt_onu_rx_log', 4);
        $this->post(route('pemantauan.zte.nama', $id), ['onu' => ['1/1/1:2']])->assertJson(['ok' => true, 'nama' => ['1/1/1:2' => 'Plg 2']]);

        $this->getJson(route('pemantauan.zte.detail', [$id, 'onu' => '1/1/1:1']))->assertJson([
            'ok' => true, 'detail' => ['name' => 'Plg 1'], 'redaman' => ['down' => ['onu_rx' => -18.6, 'atten' => 25.1], 'up' => ['onu_tx' => 2.4]], 'ip' => ['ip' => '198.51.100.7'], 'acs' => true,
        ]);
        $this->getJson(route('pemantauan.zte.live', [$id, 'onu' => '1/1/1:1']))->assertJsonPath('titik.0.1', -18.6);

        DB::table('d_olt_onu_rx_log')->insert(['device_id' => $id, 'onu' => '1/1/1:1', 'rx' => -20.6, 'created_at' => Waktu::format('Y-m-d H:i:s', time() - 7200)]);
        $this->assertCount(1, $this->getJson(route('pemantauan.zte.riwayat', [$id, 'onu' => '1/1/1:1', 'rentang' => '1h']))->json('titik'));
        $this->assertSame([-20.6, -18.6], array_column($this->getJson(route('pemantauan.zte.riwayat', [$id, 'onu' => '1/1/1:1', 'rentang' => '24h']))->json('titik'), 1));
    }

    public function test_masukan_tidak_valid_tidak_sampai_ke_olt(): void
    {
        $this->admin();
        $id = $this->device();
        $this->simpanAkun($id)->assertJson(['ok' => true]);
        OltPalsu::$login = [];
        foreach (["1/1/1\nreload", '1/1', ''] as $pon) {
            $this->getJson(route('pemantauan.zte.onu', [$id, 'pon' => $pon, 'mode' => 'live']))->assertStatus(422);
        }
        $this->getJson(route('pemantauan.zte.detail', [$id, 'onu' => '1/1/1:1;reload']))->assertStatus(422);
        $this->postJson(route('pemantauan.zte.nama', $id), ['onu' => ['1/1/1:1', 'reload']])->assertStatus(422);
        $this->postJson(route('pemantauan.zte.nama', $id), ['onu' => array_map(fn ($n) => "1/1/1:$n", range(1, 65))])->assertStatus(422);
        $this->assertSame([], OltPalsu::$login);
    }

    public function test_batas_redaman(): void
    {
        $this->assertSame(['kuat', 'normal', 'normal', 'lemah', 'lemah', 'sangat', 'na'], array_map(OltGpon::mutu(...), [-8.0, -8.1, -25.0, -25.1, -28.0, -28.1, null]));
    }
}

class OltPalsu extends OltSsh
{
    public static string $sidik;

    /** @var list<string> tujuan yang sudah dikirimi password */
    public static array $login = [];

    public function __construct(private string $alamat, int $port, string $user, private string $kataSandi)
    {
        parent::__construct($alamat, $port, $user, $kataSandi);
    }

    public function sidik(): string
    {
        return self::$sidik;
    }

    public function login(string $sidik): void
    {
        if ($sidik !== self::$sidik) {
            throw new RuntimeException('Kunci berubah');
        }
        self::$login[] = $this->alamat;
        if ($this->kataSandi !== 'sandi-benar') {
            throw new RuntimeException('Login gagal');
        }
    }

    public function jalankan(array $perintah, float $batasDetik): array
    {
        return array_map(function (string $p) {
            preg_match('/:(\d+)$/', $p, $m);

            return match (true) {
                str_contains($p, 'onu state') => "OnuIndex  Admin\n1/1/1:1   enable\n1/1/1:2   enable\n1/1/2:1   enable\nOLT#",
                str_ends_with($p, 'onu-rx gpon_olt-1/1/1') => "gpon_onu-1/1/1:1   -18.602(dbm)\ngpon_onu-1/1/1:2   -26.100(dbm)\ngpon_onu-1/1/1:10   N/A\nOLT#",
                str_contains($p, 'onu-rx') => "gpon_onu-1/1/2:1   -19.000(dbm)\nOLT#",
                str_contains($p, 'detail-info') => "  Name:   Plg {$m[1]}\n  Serial number:   ZTEG{$m[1]}\nOLT#",
                str_contains($p, 'attenuation') => " up   Rx :-20.5(dbm)  Tx:2.4(dbm)  22.9(dB)\n down Tx :6.5(dbm)  Rx:-18.6(dbm)  25.1(dB)\nOLT#",
                default => "  Current IP address:   198.51.100.7\nOLT#",
            };
        }, $perintah);
    }

    public function tutup(): void {}
}
