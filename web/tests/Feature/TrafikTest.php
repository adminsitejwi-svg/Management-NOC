<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Pemantauan\Perangkat;
use App\Services\Pemantauan\PerDetik;
use App\Services\Pemantauan\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TrafikTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/traffic-analytics';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        foreach ([24 => 'BPKAD', 25 => 'AAA'] as $id => $nama) {
            DB::table(Perangkat::TABEL)->insert(['id' => $id, 'hostname' => $nama, 'ip_address' => "192.0.2.{$id}", 'vendor' => 'Mikrotik', 'device_group' => 'Router', 'snmp_version' => 'v2c', 'snmp_port' => 161,
                'polling_interval' => 60, 'monitoring_enabled' => 1, 'snmp_enabled' => 1, 'status' => 'Up']);
        }
        foreach ([[1, 'ether1', 1, 1, 5e8, 1e6], [2, 'ppp', 1, 2, 0, 0], [3, 'ppp', 2, 2, null, null]] as [$n, $nama, $admin, $oper, $rx, $tx]) {
            DB::table('d_device_interface')->insert(['id' => 100 + $n, 'device_id' => 24, 'if_index' => $n, 'if_name' => $nama, 'if_descr' => 'ether1', 'if_alias' => $n === 1 ? '</script><b>TIF' : null, 'speed_mbps' => 1000,
                'admin_status' => $admin, 'oper_status' => $oper, 'rx_bps' => $rx, 'tx_bps' => $tx, 'traffic_at' => $rx === null ? null : '2026-12-19 09:00:00', 'created_at' => '2026-01-01 00:00:00']);
        }
    }

    private function admin(): static
    {
        return $this->actingAs(User::factory()->administrator()->create());
    }

    public function test_hak_akses(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        // Centang lama dibuat sewaktu halamannya masih "Coming soon".
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['dashboard', 'traffic-analytics']]);
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($user)->get(self::ALAMAT)->assertRedirect('/dashboard');
        $this->getJson(self::ALAMAT.'/device/24')->assertForbidden();

        $role->update(['halaman' => ['analisis-trafik']]);
        $this->actingAs($user->fresh())->get(self::ALAMAT)->assertOk()->assertDontSee('href="'.route('pemantauan').'"', false);
        $this->get('/menu/traffic-analytics')->assertRedirect(self::ALAMAT);
    }

    public function test_device_dan_interface_dari_alamat(): void
    {
        $this->admin();
        // Tanpa pilihan = device pertama menurut nama; hanya interface = device-nya mengikuti.
        $this->assertSame('AAA', $this->get(self::ALAMAT)->assertOk()->viewData('d')['hostname']);
        $this->assertSame('AAA', $this->get(self::ALAMAT.'?device=999')->assertOk()->viewData('d')['hostname']);
        $this->assertSame('BPKAD', $this->get(self::ALAMAT.'?interface=101')->assertOk()->viewData('d')['hostname']);

        $r = $this->get(self::ALAMAT.'?device=24&interface=101')->assertOk()->assertDontSee('</script><b>TIF', false);
        $this->assertSame([
            [101, 'ether1', '</script><b>TIF', '', 1000, 'Up', 500000000, 1000000, '2026-12-19 09:00:00'],
            [102, 'ppp #2', '', 'ether1', 1000, 'Down', 0, 0, '2026-12-19 09:00:00'],
            [103, 'ppp #3', '', 'ether1', 1000, 'Disabled', null, null, null],
        ], $r->viewData('baris'));

        DB::table(Perangkat::TABEL)->delete();
        $this->get(self::ALAMAT)->assertOk()->assertSee('Belum ada device.');
    }

    public function test_data_hanya_dikirim_kalau_berubah(): void
    {
        $this->admin();
        $versi = $this->getJson(self::ALAMAT.'/device/24')->assertOk()->assertJsonCount(3, 'baris')->json('versi');
        $this->getJson(self::ALAMAT.'/device/24?versi='.$versi)->assertExactJson(['sama' => true]);
        DB::table(Perangkat::TABEL)->where('id', 24)->update(['status' => 'Down']);
        $this->getJson(self::ALAMAT.'/device/24?versi='.$versi)->assertJsonPath('baris.0.5', 'Unknown');
        $this->getJson(self::ALAMAT.'/device/999')->assertNotFound();
        $this->getJson(self::ALAMAT.'/interface/999/grafik')->assertNotFound();
        $this->getJson(self::ALAMAT.'/interface/999/detik')->assertNotFound();
    }

    public function test_analisis_trafik_di_dashboard(): void
    {
        $akun = fn (array $halaman) => User::factory()->create(['role_id' => Role::create(['nama' => implode($halaman), 'halaman' => $halaman])->id]);
        $this->actingAs($akun(['dashboard']))->get('/dashboard')->assertOk()->assertSee('Akun Anda belum diberi akses ke Analisis Trafik.')->assertDontSee('BPKAD')->assertDontSee('dasbor-trafik.js');
        $this->actingAs($akun(['dashboard', 'analisis-trafik']))->get('/dashboard')->assertOk()->assertDontSee('Periode sebelumnya')->assertDontSee('Trafik jaringan')
            ->assertSeeInOrder(['id="dt-judul">Analisis Trafik', 'dt-buka', 'interface/0/detik', 'Traffic Monitoring', 'nms/0/detik', 'NMS Management', 'AAA (192.0.2.25)', 'BPKAD (192.0.2.24)', 'dt-vlan', '<canvas id="dt-grafik"'], false)->assertDontSee('rata-rata tiap 5 menit');

        DB::table(Perangkat::TABEL)->delete();
        $this->get('/dashboard')->assertOk()->assertSee('Belum ada device.')->assertDontSee('dasbor-trafik.js');
    }

    public function test_nms(): void
    {
        $alamat = self::ALAMAT.'/nms';
        $this->get($alamat)->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['role_id' => Role::create(['nama' => 'NOC', 'halaman' => ['dashboard']])->id]))->get($alamat)->assertRedirect('/dashboard');
        $this->getJson($alamat.'/24')->assertForbidden();

        foreach ([[10, null, null], [20.456, 800, 1000]] as [$ms, $pakai, $total]) {
            DB::table('d_device_nms_metric')->insert(['device_id' => 24, 'ping_status' => 'Up', 'ping_source' => 'icmp', 'latency_ms' => $ms, 'packet_loss' => 25, 'snmp_ok' => 1, 'cpu_usage' => 7,
                'memory_usage' => 80, 'memory_used' => $pakai, 'memory_total' => $total, 'checked_at' => '2026-12-19 09:00:00']);
        }
        DB::table(Perangkat::TABEL)->where('id', 25)->update(['monitoring_enabled' => 0]);
        $this->admin()->get($alamat.'?tab=live&device=24&interface=101')->assertOk()->assertDontSee('</script><b>TIF', false)->assertSee('NMS Management')->assertViewHas('pilih', 101);
        $this->get(self::ALAMAT)->assertSee('href="'.route('trafik.nms').'"', false);

        $r = $this->getJson($alamat.'/24')->assertOk()->json();
        $this->assertSame([['AAA', 'Monitoring Off', null, null], ['BPKAD', 'Up', 20.46, [800, 1000]]], array_map(fn ($d) => [$d['nama'], $d['status'], $d['latency'], $d['mem_byte']], $r['perangkat']));
        $this->assertSame(['Up', 'Up', 'Down'], array_column($r['baris'], 9));
        $this->getJson($alamat.'/24?versi='.$r['versi'])->assertOk()->assertJsonMissingPath('baris')->assertJsonCount(2, 'perangkat');
        $this->getJson($alamat.'/999')->assertNotFound();
        $this->getJson($alamat.'/999/detik')->assertNotFound();

        DB::table(Perangkat::TABEL)->delete();
        $this->get($alamat)->assertOk()->assertSee('Belum ada device.');
    }

    public function test_screen(): void
    {
        $alamat = self::ALAMAT.'/screen';
        $this->get($alamat)->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['role_id' => Role::create(['nama' => 'NOC', 'halaman' => ['dashboard']])->id]))->getJson($alamat.'/interface?device=24')->assertForbidden();

        // Halaman hanya berisi device yang dipantau dan punya interface, bukan interface-nya.
        $r = $this->admin()->get($alamat)->assertOk()->assertSee('Network Wallboard')->assertDontSee('ether1');
        $this->assertSame([[24, 'BPKAD', '192.0.2.24']], $r->viewData('device'));
        $this->get(self::ALAMAT)->assertSee('href="'.route('trafik.layar').'"', false);

        $baris = [[101, 24, 'ether1', '</script><b>TIF', 1, 'Up'], [102, 24, 'ppp', '', 2, 'Down'], [103, 24, 'ppp', '', 3, 'Disabled']];
        $this->getJson($alamat.'/interface?device=24')->assertExactJson($baris);
        $this->getJson($alamat.'/interface?ids=103,101,999')->assertExactJson([$baris[0], $baris[2]]);
        foreach (['', '?ids=0,x', '?ids='.implode(',', range(1, 17))] as $salah) {
            foreach (['interface', 'data', 'detik'] as $bagian) {
                $this->getJson("{$alamat}/{$bagian}{$salah}")->assertUnprocessable();
            }
        }
        $this->getJson($alamat.'/data?ids=101,102,999&rentang=5m')->assertOk()->assertJsonPath('grafik', [101 => ['status' => 'Up'], 102 => ['status' => 'Down']]);

        DB::table(Perangkat::TABEL)->where('id', 24)->update(['monitoring_enabled' => 0]);
        $this->getJson($alamat.'/detik?ids=101,102&sejak=5&lama=9')->assertOk()->assertJsonPath('traffic', [101 => [], 102 => []])->assertJsonCount(2, 'pesan');
        $this->getJson($alamat.'/interface?device=24')->assertExactJson([]);
        $this->get($alamat)->assertOk()->assertSee('Belum ada interface.');
    }

    /** Di portal, halaman Screen putih kosong karena puluhan ribu interface dimuat sekaligus. */
    public function test_screen_ringan_walau_interface_sangat_banyak(): void
    {
        $this->admin();
        $ukuran = strlen($this->get(self::ALAMAT.'/screen')->getContent());
        foreach (range(1, 40) as $potong) {
            DB::table('d_device_interface')->insert(array_map(fn ($n) => ['device_id' => 25, 'if_index' => $potong * 1000 + $n, 'if_name' => "pppoe-{$potong}-{$n}", 'admin_status' => 1, 'oper_status' => 1], range(1, 500)));
        }
        $sebelum = memory_get_usage();
        memory_reset_peak_usage();
        $this->assertLessThan($ukuran + 500, strlen($this->get(self::ALAMAT.'/screen')->assertOk()->getContent()));
        $this->getJson(self::ALAMAT.'/screen/data?ids=101&rentang=5m')->assertOk();
        $this->assertLessThan(16 * 1024 * 1024, memory_get_peak_usage() - $sebelum);
        $this->getJson(self::ALAMAT.'/screen/interface?device=25')->assertOk()->assertJsonCount(20000);
    }

    public function test_per_detik_tidak_diawali_nol_palsu(): void
    {
        $hitung = new \ReflectionMethod(PerDetik::class, 'hitungTraffic');
        $isi = [];
        // Perangkat baru memperbarui counter di detik ke-3; sesudahnya diam sampai lebih dari 10 detik.
        foreach ([0 => 1000, 1000 => 1000, 2000 => 4000, 3000 => 4000, 13000 => 4000] as $t => $byte) {
            $isi = $hitung->invoke(null, $isi, ['in' => (string) $byte, 'out' => (string) $byte], 64, 1000000 + $t, 1000);
        }
        $this->assertSame([[1002000, 12000, 12000], [1003000, 12000, 12000], [1013000, 0, 0]], $isi['d']);
    }

    public function test_poll(): void
    {
        $this->admin();
        DB::table(Perangkat::TABEL)->where('id', 24)->update(['snmp_enabled' => 0]);
        $this->postJson(self::ALAMAT.'/device/24/poll')->assertJson(['ok' => false]);
    }

    public function test_grafik(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Rekap memakai fungsi waktu MySQL.');
        }
        $isi = fn (int $t, int $rx, int $down = 0) => DB::table('d_device_interface_traffic')->insert(['device_id' => 24, 'interface_id' => 101, 'rx_bps' => $rx, 'tx_bps' => 100, 'down' => $down, 'checked_at' => Waktu::format('Y-m-d H:i:s', $t)]);
        $menit = intdiv(time(), 60) * 60;
        $isi($menit - 600, 1000);
        $isi($menit - 590, 3000, 1);
        $isi($menit - 300, 8000);
        DB::table('d_device_nms_metric')->insert(['device_id' => 24, 'ping_status' => 'Down', 'snmp_ok' => 0, 'checked_at' => Waktu::format('Y-m-d H:i:s', $menit - 120)]);

        $r = $this->admin()->getJson(self::ALAMAT.'/interface/101/grafik?rentang=1h')->assertOk()->json();
        $this->assertCount(61, $r['label']);
        $di = fn (int $t) => array_search(Waktu::format('H:i', $t), $r['label'], true);
        $this->assertSame([2000, 100, 50], [$r['rx'][$di($menit - 600)], $r['tx'][$di($menit - 600)], $r['down'][$di($menit - 600)]]);
        $this->assertSame([null, 100], [$r['rx'][$di($menit - 120)], $r['down'][$di($menit - 120)]]);
        $this->assertNull($r['down'][$di($menit - 240)]);
        $this->assertSame(['sampel' => 3, 'rx_avg' => 4000, 'tx_avg' => 100, 'rx_max' => 8000, 'tx_max' => 100], $r['ringkas']);

        // Riwayat rinci baru ada 10 menit: hari-hari sebelumnya diisi rekap per jam.
        $jam = Waktu::detik(Waktu::format('Y-m-d H:00:00', time() - 3 * 86400));
        DB::table('d_device_interface_rekap')->insert(['interface_id' => 101, 'skala' => 1, 'waktu' => Waktu::format('Y-m-d H:i:s', $jam), 'device_id' => 24, 'sampel' => 57, 'down' => 0, 'rx_avg' => 4000, 'tx_avg' => 100,
            'rx_min' => 1, 'tx_min' => 1, 'total_min' => 2, 'rx_max' => 9000, 'tx_max' => 200, 'total_max' => 9200]);
        $r = $this->getJson(self::ALAMAT.'/interface/101/grafik?rentang=7d')->assertOk()->json();
        $this->assertSame(['sampel' => 60, 'rx_avg' => 4000, 'tx_avg' => 100, 'rx_max' => 9000, 'tx_max' => 200], $r['ringkas']);
        $this->assertContains(4000, $r['rx']);
        // NMS: slot 30 detik.
        $this->assertContains(count($this->getJson(self::ALAMAT.'/interface/101/grafik?rentang=1h&live=1')->assertOk()->json('label')), [120, 121, 122]);

        // Screen: deretnya sama dengan grafik satuan.
        $s = $this->getJson(self::ALAMAT.'/screen/data?ids=101,102&rentang=1h')->assertOk()->json('grafik');
        $this->assertSame(['Up', 'Down'], [$s[101]['status'], $s[102]['status']]);
        $this->assertContains(8000, $s[101]['rx']);

        $this->getJson(self::ALAMAT.'/interface/102/grafik?rentang=1h')->assertOk()->assertJsonPath('ringkas.sampel', 0)->assertJsonPath('ringkas.rx_max', null);
    }
}
