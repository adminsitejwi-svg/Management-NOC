<?php

namespace Tests\Feature;

use App\Services\Dude\Kabar;
use App\Services\Dude\Simpanan;
use App\Services\Pemantauan\Waktu;
use App\Services\Telegram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DudeTelegramTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    /** @var list<string> */
    private array $pesan = [];

    private bool $gagal = false;

    /** @var array<string, int> chat => kode HTTP */
    private array $tolak = [];

    /** @var list<string> */
    private array $ke = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/dude-telegram-'.getmypid().'-'.uniqid();
        File::ensureDirectoryExists($this->folder);
        config(['dude.folder' => $this->folder, 'telegram' => ['token' => '1:rahasia', 'chat' => '-100', 'tunda' => 120]]);
        Http::preventStrayRequests();
        Http::fake(function ($r) {
            if ($this->gagal) {
                return Http::response(['ok' => false, 'description' => 'Too Many Requests'], 429);
            }
            if (str_ends_with($r->url(), '/getMe')) {
                return Http::response(['ok' => true, 'result' => ['username' => 'bot_uji']]);
            }
            if (str_ends_with($r->url(), '/getChat')) {
                return Http::response(['ok' => true, 'result' => ['type' => str_starts_with($r['chat_id'], '-') ? 'group' : 'private', 'title' => 'GRUP UJI']]);
            }
            if ($kode = $this->tolak[$r['chat_id']] ?? null) {
                return Http::response(['ok' => false, 'description' => 'Gagal'], $kode);
            }
            $this->pesan[] = $r['text'];
            $this->ke[] = $r['chat_id'];

            return Http::response(['ok' => true, 'result' => []]);
        });
        $this->travelTo(now()->startOfMinute());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    public function test_pertama_kali_hanya_ringkasan(): void
    {
        $this->isi([1 => 2, 2 => 1]);
        $this->periksa();
        $this->periksa();
        $this->assertCount(1, $this->pesan);
        $this->assertStringContainsString('Sedang down : 1 device', $this->pesan[0]);
    }

    public function test_down_setelah_tunda_lalu_pulih(): void
    {
        $this->mulai();
        $this->isi([1 => 2], now()->getTimestamp() - 60);
        $this->periksa();
        $this->assertSame([], $this->pesan, 'Belum 2 menit.');

        $this->isi([1 => 2], $down = now()->getTimestamp() - 725);
        $this->periksa();
        $this->periksa();
        $this->assertCount(1, $this->pesan);
        foreach (['DOWN', 'TOKO &lt;A&gt;', '10.0.0.1', 'PETA UTAMA', 'WIB', 'Durasi down : 12 menit 5 detik'] as $x) {
            $this->assertStringContainsString($x, $this->pesan[0]);
        }

        $this->isi([1 => 1], now()->getTimestamp());
        $this->periksa();
        $this->periksa();
        $this->assertCount(2, $this->pesan);
        foreach (['Down : '.Waktu::format('d/m/Y H:i:s', $down), 'Up : '.Waktu::format('d/m/Y H:i:s', now()->getTimestamp()), 'Lama down : 12 menit 5 detik'] as $x) {
            $this->assertStringContainsString($x, $this->pesan[1]);
        }
    }

    public function test_format_pesan(): void
    {
        $this->mulai();
        $this->isi([2 => 2], $down = now()->getTimestamp() - 3720);
        $this->periksa();
        $jam = Waktu::format('d/m/Y H:i:s', $down).' WIB';
        $this->assertSame("🔴 <b>DOWN</b>\nDevice : <b>TOKO 2</b>\nIP : 10.0.0.2\nMap : PETA UTAMA\nDown : {$jam}\nDurasi down : 1 jam 2 menit 0 detik", $this->pesan[0]);
        $this->travelTo(now()->setTimestamp($down + 9300));
        $this->isi([2 => 1], $down + 9300);
        $this->periksa();
        $up = Waktu::format('d/m/Y H:i:s', $down + 9300).' WIB';
        $this->assertSame("🟢 <b>UP KEMBALI</b>\nDevice : <b>TOKO 2</b>\nIP : 10.0.0.2\nMap : PETA UTAMA\nDown : {$jam}\nUp : {$up}\nLama down : 2 jam 35 menit 0 detik", $this->pesan[1]);
    }

    public function test_tanpa_tunda_langsung_dikabarkan(): void
    {
        config(['telegram.tunda' => 0]);
        $this->mulai();
        $this->isi([1 => 2], now()->getTimestamp() - 8);
        $this->periksa();
        $this->assertStringContainsString('Durasi down : 8 detik', $this->pesan[0]);
        $this->isi([1 => 1], now()->getTimestamp());
        $this->periksa();
        $this->assertStringContainsString('Lama down : 8 detik', $this->pesan[1]);
    }

    public function test_waktu_up_dihitung_dari_pertama_kali_pulih(): void
    {
        $this->mulai();
        $t = now()->getTimestamp();
        $this->isi([1 => 2], $t - 10000);
        $this->periksa();
        $this->isi([1 => 4], $t - 4000); // pulih tetapi masih unstable
        $this->periksa();
        $this->assertCount(1, $this->pesan);
        $this->isi([1 => 1], $t - 20);
        $this->periksa();
        $this->assertStringContainsString('Lama down : 1 jam 40 menit 0 detik', $this->pesan[1]);
        $this->assertSame([], Simpanan::data('telegram.json')['pulih']);
    }

    public function test_putus_sebentar_tidak_dikabarkan(): void
    {
        $this->mulai();
        $this->isi([1 => 2], now()->getTimestamp() - 60);
        $this->periksa();
        $this->isi([1 => 1], now()->getTimestamp());
        $this->periksa();
        $this->assertSame([], $this->pesan);
    }

    public function test_down_bersamaan_digabung_per_map(): void
    {
        $this->mulai(60);
        $this->isi(array_fill(1, 60, 2), now()->getTimestamp() - 300);
        $this->periksa();
        $this->assertCount(3, $this->pesan);
        $this->assertStringContainsString('25 DEVICE DOWN', $this->pesan[0]);
        $this->assertStringContainsString('10 DEVICE DOWN', $this->pesan[2]);
        $this->assertLessThan(4096, mb_strlen($this->pesan[0]));
    }

    public function test_gagal_kirim_dicoba_lagi_dan_token_tidak_bocor(): void
    {
        $this->mulai();
        $this->isi([1 => 2], now()->getTimestamp() - 300);
        $kabar = new Kabar;
        $this->gagal = true;
        $kabar->periksa(true);
        $this->gagal = false;
        $kabar->periksa(false);
        $this->assertSame([], $this->pesan, 'Jangan langsung diulang.');
        $this->travel(61)->seconds();
        $kabar->periksa(false);
        $this->assertCount(1, $this->pesan);

        $this->gagal = true;
        try {
            Telegram::kirim('x');
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('rahasia', $e->getMessage());
        }
    }

    public function test_device_dihapus_atau_sebagian_down_tidak_dikabarkan_pulih(): void
    {
        $this->mulai();
        $this->isi([1 => 2, 2 => 2], now()->getTimestamp() - 300);
        $this->periksa();
        $this->pesan = [];
        $this->isi([1 => 3]); // acknowledged; device 2 dihapus
        $this->periksa();
        $this->assertSame([], $this->pesan);
        $this->assertSame([1], array_keys(Simpanan::data('telegram.json')['down']));
        Simpanan::tulis('struktur.json', '[]');
        $this->periksa();
        $this->assertSame([1], array_keys(Simpanan::data('telegram.json')['down']));
    }

    public function test_server_the_dude_putus_dikabarkan_sekali(): void
    {
        $this->mulai();
        $kabar = new Kabar;
        $kabar->putus();
        $this->assertSame([], $this->pesan);
        $this->travel(301)->seconds();
        $kabar->putus();
        $kabar->putus();
        $this->assertCount(1, $this->pesan);
        $this->assertStringContainsString('TIDAK BISA DIHUBUNGI', $this->pesan[0]);
        $kabar->periksa(true);
        $kabar->periksa(true);
        $this->assertCount(2, $this->pesan);
        $this->assertStringContainsString('TERHUBUNG LAGI', $this->pesan[1]);
    }

    public function test_beberapa_tujuan_dan_yang_gagal_saja_diulang(): void
    {
        config(['telegram.chat' => '800, -55', 'telegram.tunda' => 0]);
        $this->mulai();
        $this->ke = [];
        $this->tolak = ['-55' => 429];
        $this->isi([1 => 2], now()->getTimestamp() - 5);
        $kabar = new Kabar;
        $kabar->periksa(true);
        $kabar->periksa(false);
        $this->assertSame(['800'], $this->ke);
        $this->tolak = [];
        $this->travel(11)->seconds();
        $kabar->periksa(false);
        $kabar->periksa(false);
        $this->assertSame(['800', '-55'], $this->ke);
        $this->assertSame($this->pesan[0], $this->pesan[1]);
    }

    public function test_grup_yang_menolak_tidak_mengganggu_tujuan_lain(): void
    {
        config(['telegram.chat' => '800,-55']);
        $this->mulai();
        $this->ke = [];
        $this->tolak = ['-55' => 403]; // bot dikeluarkan dari grup
        $this->isi([1 => 2], now()->getTimestamp() - 300);
        $this->periksa();
        $this->travel(60)->seconds();
        $this->periksa();
        $this->assertSame(['800'], $this->ke);
        $this->assertSame([], Simpanan::data('telegram-antrean.json'));
    }

    public function test_sakelar_mati_tidak_mengirim(): void
    {
        config(['telegram.kirim' => false]);
        $this->isi([1 => 2]);
        $this->periksa();
        $this->assertSame([], $this->pesan);
        Simpanan::catat(['dibaca' => now()->getTimestamp() - 30, 'galat' => null]);
        $this->artisan('telegram:uji')->expectsOutputToContain('TIDAK, komputer ini tidak mengirim')->assertSuccessful();
        $this->assertCount(1, $this->pesan);
    }

    public function test_uji_telegram_melaporkan_tiap_tujuan(): void
    {
        config(['telegram.chat' => '800,-55', 'telegram.tunda' => 3600, 'telegram.ingat' => 3600]);
        $this->tolak = ['-55' => 403];
        Simpanan::catat(['dibaca' => now()->getTimestamp() - 30, 'galat' => null]);
        $this->artisan('telegram:uji')
            ->expectsOutputToContain('OK     800')
            ->expectsOutputToContain('GAGAL  -55: Telegram menolak: Gagal')
            ->expectsOutputToContain('setelah down 60 menit')
            ->expectsOutputToContain('tiap 60 menit')
            ->assertFailed();
        $this->assertSame(['800'], $this->ke);
    }

    public function test_uji_telegram_memberi_tahu_kalau_the_dude_tidak_terbaca(): void
    {
        Simpanan::catat(['dibaca' => now()->getTimestamp() - 3600, 'galat' => 'SSH timeout']);
        $this->artisan('telegram:uji')
            ->expectsOutputToContain('dude:pantau tidak berjalan atau server The Dude tidak terjangkau')
            ->expectsOutputToContain('Galat terakhir saat membaca The Dude: SSH timeout')
            ->assertFailed();
    }

    public function test_tanpa_id_grup_tidak_mengirim(): void
    {
        config(['telegram' => null]); // pengaturan lama yang belum mengenal Telegram
        $this->assertFalse(Telegram::aktif());
        config(['telegram' => ['token' => '1:x', 'chat' => '', 'tunda' => 120]]);
        $this->isi([1 => 2]);
        $this->periksa();
        (new Kabar)->putus();
        $this->assertSame([], $this->pesan);
    }

    public function test_masih_down_diingatkan_tiap_jam_sampai_up(): void
    {
        config(['telegram.tunda' => 0, 'telegram.ingat' => 3600]);
        $this->mulai();
        $this->isi([2 => 2], $down = now()->getTimestamp() - 120);
        $this->periksa();
        $this->assertCount(1, $this->pesan);

        $this->pada($down + 3599);
        $this->assertCount(1, $this->pesan, 'Belum 1 jam.');

        $this->pada($down + 3600);
        $this->periksa();
        $jam = Waktu::format('d/m/Y H:i:s', $down).' WIB';
        $this->assertSame("🔴 <b>MASIH DOWN 1 JAM 0 MENIT 0 DETIK</b>\nDevice : <b>TOKO 2</b>\nIP : 10.0.0.2\nMap : PETA UTAMA\nDown : {$jam}\nDurasi down : 1 jam 0 menit 0 detik", $this->pesan[1]);
        $this->assertCount(2, $this->pesan, 'Tidak dobel di jam yang sama.');

        $this->pada($down + 2 * 3600 + 5);
        $this->assertSame("🔴🔴 <b>MASIH DOWN 2 JAM 0 MENIT 5 DETIK</b>\nDevice : <b>TOKO 2</b>\nIP : 10.0.0.2\nMap : PETA UTAMA\nDown : {$jam}\nDurasi down : 2 jam 0 menit 5 detik", $this->pesan[2]);

        $this->pada($down + 3 * 3600 + 20);
        $this->assertStringContainsString('MASIH DOWN 3 JAM', $this->pesan[3]);
        $this->assertStringContainsString('Durasi down : 3 jam 0 menit 20 detik', $this->pesan[3]);

        $this->isi([2 => 1], now()->getTimestamp());
        $this->periksa();
        $this->assertCount(5, $this->pesan);
        $this->assertStringContainsString('UP KEMBALI', $this->pesan[4]);
        $this->assertSame([], Simpanan::data('telegram.json')['ingat']);

        // Down lagi: mulai lagi dari DOWN lalu 1 jam.
        $this->isi([2 => 2], $lagi = now()->getTimestamp());
        $this->periksa();
        $this->pada($lagi + 3600);
        $this->assertCount(7, $this->pesan);
        $this->assertStringContainsString('MASIH DOWN 1 JAM', $this->pesan[6]);
    }

    public function test_jam_yang_terlewat_tidak_dikirim_semua(): void
    {
        config(['telegram.tunda' => 0, 'telegram.ingat' => 3600]);
        $this->mulai();
        $this->isi([1 => 2], $down = now()->getTimestamp());
        $this->periksa();
        // Server The Dude sempat tidak terbaca 3 jam lebih.
        $this->pada($down + 3 * 3600 + 600);
        $this->assertCount(2, $this->pesan);
        $this->assertStringContainsString('MASIH DOWN 3 JAM', $this->pesan[1]);
        $this->pada($down + 4 * 3600);
        $this->assertStringContainsString('MASIH DOWN 4 JAM', $this->pesan[2]);
    }

    public function test_masih_down_digabung_per_map(): void
    {
        config(['telegram.tunda' => 0, 'telegram.ingat' => 3600]);
        $this->mulai(3);
        $this->isi([1 => 2, 2 => 2, 3 => 1], $down = now()->getTimestamp());
        $this->periksa();
        $this->pada($down + 3700);
        $this->assertCount(2, $this->pesan);
        $this->assertStringContainsString('🔴 <b>2 DEVICE MASIH DOWN 1 JAM</b>', $this->pesan[1]);
        $this->assertStringContainsString('(1 jam 1 menit 40 detik)', $this->pesan[1]);
    }

    public function test_saat_pertama_aktif_yang_down_sebelum_hari_ini_tidak_diingatkan(): void
    {
        config(['telegram.tunda' => 0, 'telegram.ingat' => 3600]);
        $this->travelTo(now()->setTimestamp($t = (int) Waktu::detik('2026-12-22 12:00:00')));
        // Catatan dari versi sebelum fitur ini ada: device 1 down sejak 3 hari, device 2 sejak 90 menit lalu.
        $this->isiMasing([1 => $t - 3 * 86400, 2 => $t - 5400]);
        Simpanan::tulis('telegram.json', Simpanan::json(['down' => [1 => $t - 3 * 86400, 2 => $t - 5400]]));
        $this->periksa();
        $this->assertSame([], $this->pesan, 'Tidak ada kiriman sekaligus saat fitur baru aktif.');

        $this->pada($t + 1800); // device 2 genap 2 jam
        $this->assertCount(1, $this->pesan);
        $this->assertStringContainsString('<b>TOKO 2</b>', $this->pesan[0]);
        $this->assertStringContainsString('MASIH DOWN 2 JAM', $this->pesan[0]);

        $this->pada($t + 20 * 3600);
        $this->assertStringNotContainsString('TOKO &lt;A&gt;', implode("\n", $this->pesan), 'Device yang down sebelum hari ini tidak diingatkan.');
    }

    public function test_down_yang_terlambat_terkirim_diingatkan_di_jam_berikutnya(): void
    {
        config(['telegram.tunda' => 0, 'telegram.ingat' => 3600]);
        $this->mulai();
        $this->isi([1 => 2], $down = now()->getTimestamp() - 7200);
        $this->periksa();
        $this->periksa();
        $this->assertCount(1, $this->pesan);
        $this->assertStringContainsString('Durasi down : 2 jam', $this->pesan[0]);
        $this->pada($down + 3 * 3600);
        $this->assertStringContainsString('MASIH DOWN 3 JAM', $this->pesan[1]);
    }

    public function test_masih_down_bisa_dimatikan(): void
    {
        config(['telegram.tunda' => 0, 'telegram.ingat' => 0]);
        $this->mulai();
        $this->isi([1 => 2], $down = now()->getTimestamp());
        $this->periksa();
        $this->pada($down + 7200);
        $this->assertCount(1, $this->pesan);
    }

    public function test_per_jam_yang_down_kurang_dari_satu_jam_tidak_dikirim(): void
    {
        config(['telegram.tunda' => 3600, 'telegram.ingat' => 3600]);
        $this->mulai();
        // Putus 59 menit lalu pulih: tidak ada kabar sama sekali.
        $this->isi([1 => 2], $t = now()->getTimestamp());
        $this->pada($t + 3540);
        $this->isi([1 => 1], $t + 3540);
        $this->pada($t + 3600);
        $this->assertSame([], $this->pesan);

        $this->isi([2 => 2], $down = now()->getTimestamp());
        $this->pada($down + 3599);
        $this->assertSame([], $this->pesan);
        $this->pada($down + 3600);
        $this->assertCount(1, $this->pesan);
        $this->assertStringContainsString('🔴 <b>DOWN</b>', $this->pesan[0]);
        $this->assertStringContainsString('Durasi down : 1 jam 0 menit 0 detik', $this->pesan[0]);
        $this->assertStringContainsString('Down : ', $this->pesan[0]);

        $this->pada($down + 2 * 3600 + 1500);
        $this->assertCount(2, $this->pesan);
        $this->assertStringContainsString('🔴🔴 <b>MASIH DOWN 2 JAM 25 MENIT 0 DETIK</b>', $this->pesan[1]);
        $this->assertStringContainsString('Durasi down : 2 jam 25 menit 0 detik', $this->pesan[1]);

        $this->isi([2 => 1], $up = now()->getTimestamp());
        $this->periksa();
        $this->assertCount(3, $this->pesan);
        $this->assertStringContainsString('Lama down : 2 jam 25 menit 0 detik', $this->pesan[2]);
        $this->assertStringNotContainsString('kurang dari', implode("\n", $this->pesan));
    }

    public function test_toko_yang_tercatat_beberapa_kali_ditulis_sekali(): void
    {
        config(['telegram.tunda' => 3600, 'telegram.ingat' => 3600]);
        $this->mulai(4);
        $t = now()->getTimestamp();
        $this->isiMasing([2 => $t + 2, 3 => $t, 4 => $t + 1]);
        $struktur = Simpanan::data('struktur.json');
        foreach ([2, 3, 4] as $id) {
            $struktur['device'][$id] = ['n' => 'ALFAMART T188', 'ip' => ['100.65.162.2']];
        }
        Simpanan::tulis('struktur.json', Simpanan::json($struktur));

        $this->pada($t + 3602);
        $this->assertCount(1, $this->pesan);
        $this->assertSame(1, substr_count($this->pesan[0], 'ALFAMART T188'));
        $this->assertStringContainsString('🔴 <b>DOWN</b>', $this->pesan[0]); // satu toko, bukan "3 DEVICE DOWN"
        $this->assertStringContainsString('Down : '.Waktu::format('d/m/Y H:i:s', $t).' WIB', $this->pesan[0]);

        $this->pada($t + 7202);
        $this->assertCount(2, $this->pesan);
        $this->assertSame(1, substr_count($this->pesan[1], 'ALFAMART T188'));
        $this->assertStringContainsString('🔴🔴 <b>MASIH DOWN 2 JAM 0 MENIT 2 DETIK</b>', $this->pesan[1]);
    }

    public function test_ikon_merah_sesuai_jam_down_paling_banyak_tiga(): void
    {
        config(['telegram.tunda' => 3600, 'telegram.ingat' => 3600]);
        $this->mulai(3);
        $t = now()->getTimestamp();
        $this->isi([2 => 2], $t);
        $judul = function () {
            return strstr(end($this->pesan), ' <b>', true);
        };
        $this->pada($t + 3600);
        $this->assertSame('🔴', $judul());
        $this->pada($t + 2 * 3600);
        $this->assertSame('🔴🔴', $judul());
        $this->pada($t + 3 * 3600);
        $this->assertSame('🔴🔴🔴', $judul());
        $this->pada($t + 5 * 3600 + 30);
        $this->assertSame('🔴🔴🔴', $judul(), 'Lebih dari 3 jam tetap 3.');
        $this->assertStringContainsString('MASIH DOWN 5 JAM', end($this->pesan));
        $this->assertStringNotContainsString('🟠', implode("\n", $this->pesan));

        // Beberapa device dalam satu pesan: mengikuti jam di judulnya.
        $this->isiMasing([1 => $t + 5 * 3600 + 30, 2 => $t, 3 => $t + 5 * 3600 + 30]);
        $this->pesan = [];
        $this->pada($t + 7 * 3600 + 30);
        $this->assertStringContainsString("\n".'🔴🔴 <b>2 DEVICE DOWN</b>', "\n".implode("\n", $this->pesan));
        $this->pesan = [];
        $this->pada($t + 8 * 3600 + 30);
        $this->assertStringContainsString("\n".'🔴🔴🔴 <b>2 DEVICE MASIH DOWN 3 JAM</b>', "\n".implode("\n", $this->pesan));
    }

    public function test_map_yang_dikecualikan_tidak_dikabarkan(): void
    {
        config(['telegram.tunda' => 3600, 'telegram.ingat' => 3600]);
        $this->mulai(3);
        $t = now()->getTimestamp();
        $this->isi([1 => 2, 2 => 2, 3 => 2], $t);
        $struktur = Simpanan::data('struktur.json');
        // Device 2 hanya di ALFAMART-THC; device 3 di PETA UTAMA dan ALFAMART-THC.
        $struktur['peta'][7] = ['n' => 'ALFAMART-THC'];
        $struktur['item'][7] = [['i' => 2, 't' => 0, 'o' => 2], ['i' => 3, 't' => 0, 'o' => 3]];
        $struktur['item'][9] = array_values(array_filter($struktur['item'][9], fn ($i) => $i['o'] !== 2));
        Simpanan::tulis('struktur.json', Simpanan::json($struktur));

        // Sebelum dikecualikan, device 2 sudah terkabar DOWN.
        $this->pada($t + 3602);
        $this->assertStringContainsString('TOKO 2', implode("\n", $this->pesan));
        $this->pesan = [];

        config(['telegram.kecuali_map' => ' alfamart-thc ']);
        $this->pada($t + 7202);
        $semua = implode("\n", $this->pesan);
        $this->assertStringNotContainsString('TOKO 2', $semua);
        $this->assertStringNotContainsString('ALFAMART-THC', $semua);
        $this->assertStringContainsString('TOKO 3', $semua);

        // Device 2 pulih: tidak ada kabar UP, karena map-nya dikecualikan.
        $this->isi([1 => 2, 2 => 1, 3 => 2], $t);
        $struktur['device'] = Simpanan::data('struktur.json')['device'];
        Simpanan::tulis('struktur.json', Simpanan::json($struktur));
        $this->pesan = [];
        $this->pada($t + 7300);
        $this->assertSame([], $this->pesan);
    }

    /** Pindah ke waktu itu lalu periksa sekali. */
    private function pada(int $detik): void
    {
        $this->travelTo(now()->setTimestamp($detik));
        $this->periksa();
    }

    /** @param array<int, int> $sejak device => down sejak */
    private function isiMasing(array $sejak): void
    {
        $this->isi(array_fill_keys(array_keys($sejak), 2));
        $status = Simpanan::data('status.json');
        foreach ($sejak as $id => $t) {
            $status[$id + 1000] = [2, $t];
        }
        Simpanan::tulis('status.json', Simpanan::json($status));
    }

    private function mulai(int $banyak = 2): void
    {
        $this->isi(array_fill(1, $banyak, 1), now()->getTimestamp() - 9000);
        $this->periksa();
        $this->pesan = [];
    }

    private function periksa(): void
    {
        (new Kabar)->periksa(true);
    }

    /** @param array<int, int> $keadaan device => status layanannya */
    private function isi(array $keadaan, ?int $sejak = null): void
    {
        $device = $layanan = $status = $item = [];
        foreach ($keadaan as $id => $s) {
            $device[$id] = ['n' => $id === 1 ? 'TOKO <A>' : 'TOKO '.$id, 'ip' => ["10.0.0.{$id}"]];
            $layanan[$id + 1000] = [$id, 5, 1];
            $status[$id + 1000] = [$s, $sejak ?? now()->getTimestamp() - 300];
            $item[] = ['i' => $id, 't' => 0, 'o' => $id];
        }
        Simpanan::tulis('struktur.json', Simpanan::json(['peta' => [9 => ['n' => 'PETA UTAMA']], 'item' => [9 => $item], 'device' => $device, 'layanan' => $layanan]));
        Simpanan::tulis('status.json', Simpanan::json($status));
    }
}
