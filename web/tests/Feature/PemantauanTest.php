<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Pemantauan\Judul;
use App\Services\Pemantauan\LaporanSensor;
use App\Services\Pemantauan\Perangkat;
use App\Services\Pemantauan\Waktu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** SNMP dimatikan di semua device uji, jadi tidak ada perangkat yang dihubungi. */
class PemantauanTest extends TestCase
{
    use RefreshDatabase;

    private const PT = 'juragan-wifi-indonesia';

    private function admin(): static
    {
        return $this->actingAs(User::factory()->administrator()->create());
    }

    private function judul(string $nama, ?int $induk = null, string $pt = self::PT): int
    {
        return DB::table(Judul::TABEL)->insertGetId(['pt' => $pt, 'parent_id' => $induk, 'nama' => $nama]);
    }

    private function isian(array $ganti = []): array
    {
        $judul = DB::table(Judul::TABEL)->where('pt', self::PT)->value('id') ?? $this->judul('Judul Uji');

        return $ganti + [
            'pt' => self::PT, 'judul_id' => $judul, 'hostname' => 'RTR-01', 'ip_address' => '192.0.2.10', 'vendor' => 'Cisco', 'device_group' => 'Router', 'snmp_version' => 'v2c',
            'snmp_port' => 161, 'polling_interval' => 60, 'snmp_community_pilih' => 'manual', 'snmp_community' => 'rahasia-uji',
        ];
    }

    private function device(array $ganti = []): int
    {
        $this->post(route('pemantauan.buat'), $this->isian($ganti))->assertSessionHasNoErrors();

        return (int) DB::table(Perangkat::TABEL)->max('id');
    }

    public function test_hanya_role_yang_dicentang_bisa_membuka(): void
    {
        $this->get('/network-monitoring')->assertRedirect('/login');

        // Centang dari masa "Coming soon" (slug lama) tidak ikut membuka halaman ini.
        $user = User::factory()->create();
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['network-monitoring']]);
        $user->forceFill(['role_id' => $role->id])->save();
        $this->actingAs($user)->get('/network-monitoring')->assertRedirect();
        $this->post('/network-monitoring/device', $this->isian());
        $this->assertDatabaseCount(Perangkat::TABEL, 0);

        $role->update(['halaman' => ['pemantauan-jaringan']]);
        $this->actingAs($user->fresh())->get('/network-monitoring')->assertRedirect('/network-monitoring/pt/'.self::PT);
        $this->get('/network-monitoring/pt/'.self::PT)->assertOk();
    }

    public function test_navbar_pt_dan_semua_halaman_terbuka(): void
    {
        $judul = $this->judul('POP');
        $this->admin();
        $id = $this->device(['pt' => self::PT, 'judul_id' => $judul]);

        $this->get('/menu/network-monitoring')->assertRedirect('/network-monitoring');
        $this->get('/network-monitoring')->assertRedirect('/network-monitoring/pt/'.self::PT);
        $halaman = ["/network-monitoring/device/{$id}", "/network-monitoring/device/{$id}/ubah", "/network-monitoring/device/{$id}/sensor/ping"];
        // Alamat => PT yang menyala di navbar; halaman device mengikuti PT device itu.
        $menyala = ['/network-monitoring/device/tambah' => null]
            + array_fill_keys($halaman, route('pemantauan.pt', self::PT));
        foreach (array_keys(Judul::PT) as $pt) {
            $menyala["/network-monitoring/pt/{$pt}"] = route('pemantauan.pt', $pt);
            $menyala["/network-monitoring/device/tambah?pt={$pt}"] = route('pemantauan.pt', $pt);
        }
        foreach ($menyala as $alamat => $tujuan) {
            $isi = $this->get($alamat)->assertOk()->assertSeeInOrder(['Pemantauan Jaringan', 'class="nav-halaman"', ...array_values(Judul::PT)], false)
                ->assertDontSee('NetMon ZTE')->assertDontSee('Semua Device')->assertDontSee('rahasia-uji')->getContent();
            $sisi = strstr(strstr($isi, '<aside'), '</aside>', true);
            $nav = strstr(strstr($isi, 'class="nav-halaman"'), '</nav>', true);
            foreach ([[$sisi, route('pemantauan')], [$nav, $tujuan]] as [$bagian, $nyala]) {
                preg_match_all('~<a href="([^"]+)"[^>]*\saria-current="page"~', $bagian, $m);
                $this->assertSame(array_filter([$nyala]), $m[1], $alamat);
            }
            $this->assertStringNotContainsString(Judul::PT[self::PT], $sisi);
            $this->assertStringNotContainsString('<summary title="Pemantauan Jaringan"', $sisi, $alamat); // langsung, tanpa dropdown
            $this->assertStringNotContainsString('Device Monitoring', $sisi);
        }
        $this->get('/hak-akses')->assertSee('Pemantauan Jaringan')->assertDontSee('Pemantauan Jaringan - ')->assertDontSee('NetMon ZTE');
        $this->get('/network-monitoring/pt/tidak-ada')->assertNotFound();
        $this->get("/network-monitoring/device/{$id}/sensor/999")->assertNotFound();
        $this->get('/network-monitoring/device/999')->assertNotFound();
    }

    public function test_device_disimpan_diubah_dan_dihapus(): void
    {
        $judul = $this->judul('POP');
        $lain = $this->judul('Lain', null, 'genezis-mitra-technology');
        $this->admin();

        $this->post(route('pemantauan.buat'), $this->isian(['pt' => '']))->assertSessionHasErrors('pt');
        $this->post(route('pemantauan.buat'), $this->isian(['pt' => self::PT, 'judul_id' => '']))->assertSessionHasErrors('judul_id');
        $this->post(route('pemantauan.buat'), $this->isian(['pt' => self::PT, 'judul_id' => $lain]))->assertSessionHasErrors('judul_id');
        $this->post(route('pemantauan.buat'), $this->isian(['ip_address' => 'bukan-ip', 'polling_interval' => 5]))->assertSessionHasErrors(['ip_address' => 'IP Address tidak benar.', 'polling_interval']);
        $this->get(route('pemantauan.tambah'))->assertOk()->assertSee('Penempatan')->assertDontSee('contoh:');
        $this->assertDatabaseCount(Perangkat::TABEL, 0);

        $id = $this->device(['vendor' => 'Other', 'vendor_lain' => ' Huawei  Tech ', 'pt' => self::PT, 'judul_id' => $judul]);
        $d = Perangkat::cari($id);
        $this->assertSame(['Huawei Tech', $judul, 'Unknown'], [$d['vendor'], $d['judul_id'], $d['status']]);
        $this->assertStringNotContainsString('rahasia-uji', $d['snmp_community']);
        $this->assertSame('rahasia-uji', Perangkat::dekripsi($d['snmp_community']));

        $this->post(route('pemantauan.buat'), $this->isian())->assertSessionHasErrors(['hostname', 'ip_address']);

        // Community "tetap" tidak menimpa yang tersimpan.
        $this->put(route('pemantauan.simpan', $id), $this->isian(['hostname' => 'RTR-02', 'snmp_community_pilih' => 'tetap', 'snmp_community' => '']))->assertSessionHasNoErrors();
        $d = Perangkat::cari($id);
        $this->assertSame(['RTR-02', self::PT, 'rahasia-uji'], [$d['hostname'], $d['pt'], Perangkat::dekripsi($d['snmp_community'])]);

        DB::table('d_device_monitoring_log')->insert(['device_id' => $id, 'status' => 'Up']);
        $this->delete(route('pemantauan.hapus', $id))->assertRedirect(route('pemantauan.pt', ['pt' => self::PT, 'judul' => $judul]));
        $this->assertDatabaseCount(Perangkat::TABEL, 0)->assertDatabaseCount('d_device_monitoring_log', 0);
    }

    public function test_aturan_judul(): void
    {
        $this->admin();
        $buat = fn (array $isi) => $this->post(route('pemantauan.judul.buat', self::PT), $isi);
        $buat(['nama' => ' POP  Bekasi '])->assertSessionHas('sukses');
        $induk = (int) DB::table(Judul::TABEL)->where('nama', 'POP Bekasi')->value('id');
        $buat(['nama' => 'pop bekasi'])->assertSessionHas('gagal');
        $buat(['nama' => ''])->assertSessionHas('gagal');
        $buat(['nama' => 'Rak', 'parent_id' => $induk])->assertSessionHas('sukses');
        $anak = (int) DB::table(Judul::TABEL)->where('nama', 'Rak')->value('id');
        $this->assertSame('POP Bekasi › Rak', Judul::pohon(self::PT)[$anak]['jalur']);

        $this->put(route('pemantauan.judul.ubah', [self::PT, $induk]), ['nama' => 'POP Bekasi', 'parent_id' => $anak])->assertSessionHas('gagal');
        $this->delete(route('pemantauan.judul.hapus', [self::PT, $induk]))->assertSessionHas('gagal');
        $this->delete(route('pemantauan.judul.hapus', ['genezis-mitra-technology', $induk]))->assertNotFound();

        $id = $this->device();
        $this->post(route('pemantauan.tempatkan', self::PT), ['judul_id' => $anak, 'device' => [$id]])->assertSessionHas('sukses');
        $this->assertSame([self::PT, $anak], [Perangkat::cari($id)['pt'], Perangkat::cari($id)['judul_id']]);
        $this->delete(route('pemantauan.judul.hapus', [self::PT, $anak]))->assertSessionHas('gagal');
        $this->delete(route('pemantauan.hapus', $id));
        $this->delete(route('pemantauan.judul.hapus', [self::PT, $anak]))->assertSessionHas('sukses');
    }

    public function test_status_json_tanpa_community(): void
    {
        $this->admin();
        $id = $this->device(['monitoring_enabled' => 1]);
        $this->getJson('/network-monitoring/status')->assertOk()->assertJsonPath('device.0.status', 'SNMP Off')->assertDontSee('snmp_community');
        $this->postJson(route('pemantauan.poll', $id))->assertOk()->assertJsonPath('ok', false);
        $this->postJson(route('pemantauan.tes'), ['ip_address' => 'x', 'snmp_port' => 1])->assertUnprocessable();
    }

    public function test_setiap_sensor_punya_history_sendiri(): void
    {
        $this->admin();
        $id = $this->device();
        DB::table(Perangkat::TABEL)->where('id', $id)->update(['monitoring_enabled' => 0]);
        $if = DB::table('d_device_interface')->insertGetId(['device_id' => $id, 'if_index' => 1, 'if_name' => 'ether1', 'if_alias' => 'Uplink', 'oper_status' => 1]);
        // kemarin jam 10 WIB: 60 sampel tiap menit; menit 30-32 perangkat mati
        $awal = Waktu::detik(Waktu::format('Y-m-d 10:00:00', time() - 86400));
        $hari = Waktu::format('Y-m-d', $awal);
        for ($i = 0; $i < 60; $i++) {
            $mati = $i >= 30 && $i < 33;
            $w = Waktu::format('Y-m-d H:i:s', $awal + $i * 60);
            DB::table('d_device_nms_metric')->insert([
                'device_id' => $id, 'checked_at' => $w, 'ping_status' => $mati ? 'Down' : 'Up', 'latency_ms' => $mati ? null : 2 + $i % 3, 'packet_loss' => $mati ? 100 : 0,
                'snmp_ok' => ! $mati, 'cpu_usage' => $mati ? null : 10 + $i % 3, 'memory_usage' => $mati ? null : 25, 'memory_used' => $mati ? null : 262144000, 'memory_total' => $mati ? null : 1048576000, 'uptime_ticks' => $mati ? null : 8640000 * 2,
            ]);
            if (! $mati) {
                DB::table('d_device_interface_traffic')->insert(['device_id' => $id, 'interface_id' => $if, 'rx_bps' => (1 + $i % 3) * 1e6, 'tx_bps' => 5e5, 'down' => 0, 'checked_at' => $w]);
            }
        }

        $dasar = "/network-monitoring/device/{$id}/sensor";
        $harap = [
            'ping' => [['Ping Time', 'Minimum', 'Maximum', 'Packet Loss'], [3, 2, 4, 5]],
            'uptime' => [['System Uptime', 'Minimum'], [2, 2]],
            'cpu' => [['CPU Load', 'Minimum', 'Maximum'], [11, 10, 12]],
            'memory' => [['Percent Available', 'Minimum', 'Maximum', 'Available Memory'], [75, 75, 75, 750]],
            $if => [['Traffic Total', 'Traffic In', 'Traffic Out', 'Minimum Total', 'Maximum Total'], [2.5, 2, 0.5, 1.5, 3.5]],
        ];
        foreach ($harap as $sensor => [$kolom, $nilai]) {
            $this->get("{$dasar}/{$sensor}?tab=history&mulai={$hari}&akhir={$hari}")->assertOk()
                ->assertSee('data-tab="history"', false)->assertSee('value="'.$hari.'"', false)->assertSee('Export PDF')->assertDontSee('acuan');
            $l = $this->getJson("{$dasar}/{$sensor}/history?mulai={$hari}&akhir={$hari}")->assertOk()->json('laporan');
            $this->assertSame([$kolom, 24, 1, 3600], [array_column($l['kolom'], 'nama'), count($l['baris']), $l['nilai'], $l['bucket']], $sensor);
            $baris = $l['baris'][10];
            $this->assertSame($awal, $baris[0]);
            foreach ([...$nilai, 5, 100] as $k => $v) {
                $this->assertEqualsWithDelta($v, $baris[$k + 2], 0.06, "{$sensor} kolom {$k}");
            }
            $this->assertSame([57, 3], [$l['good'][1], $l['failed'][1]]);
            $this->assertSame(['Up', 'Down', 'Up', 'Unknown'], array_column($l['status'], 0));

            foreach (array_keys(LaporanSensor::PERIODE) as $p) {
                $this->getJson("{$dasar}/{$sensor}/history?periode={$p}&lama=-5")->assertOk()->assertJsonStructure(['rentang', 'laporan' => ['baris']]);
            }
            $this->get("{$dasar}/{$sensor}/history/cetak?mulai={$hari}&akhir={$hari}&perusahaan=norlec-telekomunikasi-indonesia")->assertOk()->assertSee('PT. Norlec Telekomunikasi Indonesia');
        }

        $this->getJson("{$dasar}/ping/history?mulai=2026-99-99&akhir=2026-99-99")->assertOk();
        $this->assertLessThan(400, count($this->getJson("{$dasar}/ping/history?mulai=0001-01-01&akhir={$hari}")->json('laporan.baris')));
        $this->getJson("{$dasar}/999/history")->assertNotFound();
        $this->getJson('/network-monitoring/device/999/sensor/ping/history')->assertNotFound();
        $this->get("{$dasar}/ping/history/cetak?perusahaan=../../x")->assertOk()->assertSee('PT. Juragan Wifi Indonesia');
    }

    /** Traffic rinci hanya disimpan 7 hari; laporan yang lebih lama memakai rekap per jam lalu per hari. */
    public function test_history_lama_memakai_rekap(): void
    {
        $this->admin();
        $id = $this->device();
        $if = DB::table('d_device_interface')->insertGetId(['device_id' => $id, 'if_index' => 1, 'if_name' => 'ether1']);
        $isi = ['device_id' => $id, 'interface_id' => $if, 'rx_min' => 1e6, 'tx_min' => 1e6, 'total_min' => 2e6, 'rx_max' => 9e6, 'tx_max' => 9e6, 'total_max' => 18e6];
        $h15 = Waktu::format('Y-m-d', time() - 15 * 86400);
        $h90 = Waktu::format('Y-m-d', time() - 90 * 86400);
        DB::table('d_device_interface_rekap')->insert([
            $isi + ['skala' => 1, 'waktu' => "{$h15} 08:00:00", 'sampel' => 60, 'down' => 0, 'rx_avg' => 3e6, 'tx_avg' => 1e6],
            $isi + ['skala' => 1, 'waktu' => "{$h15} 09:00:00", 'sampel' => 40, 'down' => 10, 'rx_avg' => 2e6, 'tx_avg' => 1e6],
            $isi + ['skala' => 2, 'waktu' => "{$h90} 00:00:00", 'sampel' => 1440, 'down' => 0, 'rx_avg' => 5e6, 'tx_avg' => 1e6],
        ]);
        DB::table('d_device_nms_rekap')->insert(['device_id' => $id, 'skala' => 1, 'waktu' => "{$h15} 09:00:00", 'sampel' => 60, 'snmp_down' => 20]);

        $alamat = "/network-monitoring/device/{$id}/sensor/{$if}/history";
        $l = $this->getJson("{$alamat}?mulai={$h15}&akhir={$h15}")->assertOk()->json('laporan');
        $this->assertSame([3600, 24, 2], [$l['langkah'], count($l['baris']), $l['nilai']]);
        $this->assertEquals([4, 3, 1, 2, 18, 0, 100], array_slice($l['baris'][8], 2));
        $this->assertEquals([3, 2, 1, 2, 18, 50, 100], array_slice($l['baris'][9], 2));
        $this->assertSame(['Up', 'Warning', 'Unknown'], array_column($l['status'], 0));
        $this->assertSame([5400, 1800], [$l['up'][1], $l['down'][1]]);

        $l = $this->getJson("{$alamat}?mulai={$h90}&akhir={$h90}")->json('laporan');
        $this->assertSame([86400, 1], [$l['langkah'], count($l['baris'])]);
        $this->assertEquals([6, 5, 1, 2, 18, 0, 100], array_slice($l['baris'][0], 2));
        $this->assertGreaterThan(5, count($this->getJson("{$alamat}?periode=30d")->json('laporan.baris')));
    }
}
