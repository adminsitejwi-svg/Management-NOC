<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Pemantauan\Alert;
use App\Services\Pemantauan\Perangkat;
use App\Services\Pemantauan\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AlertTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/traffic-analytics/alert';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table(Perangkat::TABEL)->insert(['id' => 24, 'hostname' => '<b>BPKAD', 'ip_address' => '192.0.2.24', 'vendor' => 'Mikrotik', 'device_group' => 'Router', 'polling_interval' => 60, 'monitoring_enabled' => 1, 'snmp_enabled' => 1]);
        foreach ([[1, 'ether1', 1, 1], [2, 'ether2', 1, 2], [3, 'ether3', 2, 2], [4, '<pppoe-a>', 1, 2]] as [$n, $nama, $admin, $oper]) {
            DB::table('d_device_interface')->insert(['id' => 100 + $n, 'device_id' => 24, 'if_index' => $n, 'if_name' => $nama, 'admin_status' => $admin, 'oper_status' => $oper, 'last_seen' => Waktu::format('Y-m-d H:i:s')]);
        }
    }

    private function periksa(array $metrik = [], int $lalu = 0): void
    {
        DB::table('d_device_nms_metric')->insert($metrik + ['device_id' => 24, 'ping_status' => 'Up', 'latency_ms' => 5, 'packet_loss' => 0, 'snmp_ok' => 1, 'cpu_usage' => 10, 'memory_usage' => 20, 'checked_at' => Waktu::format('Y-m-d H:i:s', time() - $lalu)]);
        Alert::periksa(Perangkat::cari(24));
    }

    /** @return array<string, string> */
    private function keadaan(): array
    {
        return DB::table(Alert::TABEL)->orderBy('id')->pluck('status', 'alert_key')->all();
    }

    public function test_deteksi_dan_pulih(): void
    {
        // Hanya interface fisik yang link-nya putus; dimatikan admin dan PPPoE bukan gangguan.
        $this->periksa(['latency_ms' => 200, 'packet_loss' => 25, 'cpu_usage' => 89.99, 'memory_usage' => 95]);
        $awal = ['device:24:high_latency' => 'open', 'device:24:packet_loss' => 'open', 'device:24:high_memory' => 'open', 'interface:102:down' => 'open'];
        $this->assertSame($awal, $this->keadaan());

        // Masih sama: tidak dicatat ganda.
        $this->periksa(['latency_ms' => 250, 'packet_loss' => 25, 'memory_usage' => 95]);
        $this->assertSame($awal, $this->keadaan());
        $this->assertSame(4, DB::table(Alert::TABEL_NOTIF)->count());

        // Offline menggantikan latency & packet loss; RAM yang tidak terbaca belum tentu pulih.
        $this->periksa(['ping_status' => 'Down', 'latency_ms' => null, 'packet_loss' => 100, 'snmp_ok' => 0, 'cpu_usage' => null, 'memory_usage' => null]);
        $this->assertSame(['device:24:high_latency' => 'resolved', 'device:24:packet_loss' => 'resolved', 'device:24:high_memory' => 'open', 'interface:102:down' => 'open', 'device:24:offline' => 'open'], $this->keadaan());

        DB::table('d_device_interface')->where('id', 102)->update(['oper_status' => 1]);
        $this->periksa();
        $this->assertSame(['resolved'], array_values(array_unique($this->keadaan())));
        $this->assertSame(['alert' => 5, 'recovery' => 5], DB::table(Alert::TABEL_NOTIF)->groupBy('event_type')->selectRaw('event_type, COUNT(*) AS n')->pluck('n', 'event_type')->map(fn ($n) => (int) $n)->all());

        // Data lama atau monitoring mati tidak dipakai.
        DB::table('d_device_nms_metric')->delete();
        $this->periksa(['ping_status' => 'Down'], 3600);
        DB::table(Perangkat::TABEL)->update(['monitoring_enabled' => 0]);
        $this->periksa(['ping_status' => 'Down']);
        $this->assertNotContains('open', DB::table(Alert::TABEL)->pluck('status'));
    }

    public function test_halaman_saringan_dan_aksi(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        $this->periksa(['ping_status' => 'Down']);
        $tanpa = User::factory()->create(['role_id' => Role::create(['nama' => 'Tamu', 'halaman' => ['dashboard']])->id]);
        $this->actingAs($tanpa)->getJson(self::ALAMAT.'/lonceng')->assertForbidden();
        $this->post(self::ALAMAT.'/1/resolve')->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertDontSee('js/lonceng.js');

        $user = User::factory()->create(['name' => 'Budi', 'role_id' => Role::create(['nama' => 'NOC', 'halaman' => ['dashboard', 'analisis-trafik']])->id]);
        $this->actingAs($user)->get('/dashboard')->assertSee('js/lonceng.js');
        $r = $this->get(self::ALAMAT)->assertOk()->assertSee('Alert Center')->assertDontSee('<b>BPKAD', false)->assertDontSee('<pppoe-a>', false);
        $this->assertSame(['open' => 2, 'acknowledged' => 0, 'critical' => 1, 'warning' => 1, 'resolved' => 0], $r->viewData('ringkas'));
        $this->assertSame(['device_offline', 'interface_down'], array_column($r->viewData('alert')->items(), 'alert_type'));
        foreach (['?severity=critical' => 1, '?status=resolved' => 0, '?q=192.0.2' => 2, '?q=xyz' => 0, '?dari=2099-01-01' => 0, '?dari=2099-01-01&sampai=2020-01-01' => 0, '?status[]=x&per=7&hal=99&hal_if=99&dari=2026-99-99' => 2] as $alamat => $n) {
            $this->assertCount($n, $this->get(self::ALAMAT.$alamat)->assertOk()->viewData('alert')->items(), $alamat);
        }

        [$offline, $down] = DB::table(Alert::TABEL)->orderBy('id')->pluck('id');
        $this->from(self::ALAMAT.'?status=all')->post(self::ALAMAT."/{$offline}/acknowledge")->assertRedirect(self::ALAMAT.'?status=all')->assertSessionHas('sukses');
        $this->post(self::ALAMAT."/{$offline}/acknowledge")->assertSessionHas('gagal');
        $this->assertSame('Budi', DB::table(Alert::TABEL)->find($offline)->acknowledged_by);
        $this->post(self::ALAMAT."/{$offline}/resolve")->assertSessionHas('sukses');
        $this->post(self::ALAMAT."/{$offline}/resolve")->assertSessionHas('gagal');

        // Exclude menyelesaikan alert-nya dan tidak muncul lagi sampai di-Enable.
        $this->post(self::ALAMAT.'/interface/102', ['aktif' => 0])->assertSessionHas('sukses');
        $this->periksa();
        $this->assertSame('resolved', DB::table(Alert::TABEL)->find($down)->status);
        $this->post(self::ALAMAT.'/interface/102', ['aktif' => 1]);
        $this->periksa();
        $this->assertSame(1, DB::table(Alert::TABEL)->where('status', 'open')->count());
        $this->post(self::ALAMAT.'/interface/999', ['aktif' => 0])->assertSessionHas('gagal');

        // Awalan rumus Excel dimatikan.
        DB::table(Perangkat::TABEL)->update(['hostname' => '=1+1']);
        $csv = $this->get(self::ALAMAT.'/export?status=all')->assertOk()->streamedContent();
        $this->assertCount(5, explode("\n", $csv));
        $this->assertStringContainsString("'=1+1", $csv);

        Perangkat::hapus(24);
        $this->assertSame([0, 0], [DB::table(Alert::TABEL)->count(), DB::table(Alert::TABEL_NOTIF)->count()]);
        $this->get(self::ALAMAT)->assertOk()->assertSee('Tidak ada alert untuk filter ini.');
    }

    public function test_lonceng_dibaca_per_akun(): void
    {
        $this->periksa(['ping_status' => 'Down']);
        [$a, $b] = User::factory()->count(2)->administrator()->create()->all();
        $r = $this->actingAs($a)->getJson(self::ALAMAT.'/lonceng')->assertOk()->assertJsonPath('belum', 2)->assertJsonPath('daftar.1.jenis', 'critical')->json('daftar');
        $this->postJson(self::ALAMAT.'/dibaca', ['sampai' => $r[1]['id']])->assertNoContent();
        $this->getJson(self::ALAMAT.'/lonceng')->assertJsonPath('belum', 1)->assertJsonPath('daftar.0.baru', true)->assertJsonPath('daftar.1.baru', false);
        $this->postJson(self::ALAMAT.'/dibaca', ['sampai' => 999999])->assertNoContent();
        $this->postJson(self::ALAMAT.'/dibaca', ['sampai' => 1])->assertNoContent(); // tidak mundur
        $this->getJson(self::ALAMAT.'/lonceng')->assertJsonPath('belum', 0);

        // 999999 tidak ikut menandai notifikasi yang masuk belakangan.
        $this->periksa();
        $this->getJson(self::ALAMAT.'/lonceng')->assertJsonPath('belum', 1)->assertJsonPath('daftar.0.jenis', 'pulih');
        $this->actingAs($b)->getJson(self::ALAMAT.'/lonceng')->assertJsonPath('belum', 3);
    }
}
