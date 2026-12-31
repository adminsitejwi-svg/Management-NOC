<?php

namespace Tests\Feature;

use App\Models\DowntimePelanggan;
use App\Models\MonthlyReport;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Laporan\AnalitikGangguan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** Aturan isian dan durasinya diuji di DowntimeTest; di sini yang khusus Monthly Report. */
class MonthlyReportTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/monthly-report';

    private const ISI = [
        'client' => 'PT <Maju>', 'vendor' => 'Telkom & Co', 'jenis_layanan' => 'Dedicated', 'solver' => 'Budi', 'start_time' => '2026-12-05T22:50', 'finish_time' => '2026-12-07T01:05',
        'problem' => 'Kabel putus', 'action' => 'Sambung ulang', 'note' => '', 'backup_start' => '2026-12-05T23:00', 'backup_finish' => '2026-12-06T01:30',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-31 05:00:00');
        $this->actingAs(User::factory()->administrator()->create());
        Vendor::create(['nama_vendor' => 'Telkom & Co', 'cid' => 'A1']);
        Vendor::create(['nama_vendor' => 'Biznet', 'cid' => 'B1']);
    }

    public function test_tambah_ubah_hapus_dan_saringan(): void
    {
        $this->get('/menu/monthly-report')->assertRedirect(self::ALAMAT);
        $this->get(self::ALAMAT)->assertOk()->assertSee('Laporan Bulanan</h1>', false)->assertSee('Belum ada gangguan')->assertDontSee('nav-halaman')->assertDontSee('Biznet');
        $this->get(self::ALAMAT.'/tambah')->assertOk()->assertSee('action="'.route('monthly-report.buat').'"', false);
        $this->post(self::ALAMAT, ['vendor' => 'Lain'] + self::ISI)->assertSessionHasErrors('vendor');
        $this->post(self::ALAMAT, self::ISI)->assertRedirect(self::ALAMAT.'?bulan=2026-12')->assertSessionHas('sukses');
        $this->assertDatabaseHas('d_monthly_report', ['vendor' => 'Telkom & Co', 'start_time' => '2026-12-05 22:50:00', 'durasi_menit' => 26 * 60 + 15, 'backup_durasi_menit' => 150]);

        $this->get(self::ALAMAT)->assertSee('Monthly Report - Desember 2026')->assertDontSee('PT <Maju>', false)
            ->assertViewHas('baris', fn ($b) => array_column($b[0]['isi'], 't') === ['PT <Maju>', 'Telkom & Co', '05/12/2026 22:50', '07/12/2026 01:05', '26', '15', 'Dedicated', 'Kabel putus', 'Sambung ulang', '-', 'Budi',
                '05/12/2026 23:00', '06/12/2026 01:30', '2 jam 30 menit']);
        $this->get(self::ALAMAT.'?vendor=Biznet')->assertViewHas('baris', fn ($b) => count($b) === 1); // tanpa navbar, vendor di alamat diabaikan
        $this->get(self::ALAMAT.'?bulan=2026-11')->assertViewHas('baris', fn ($b) => $b->isEmpty());

        // Vendor yang sudah dihapus dari Data Vendor tetap bisa disimpan.
        Vendor::query()->delete();
        $id = MonthlyReport::value('id');
        $this->get(self::ALAMAT."/{$id}/ubah")->assertOk()->assertSee('<option selected>Telkom &amp; Co</option>', false);
        $this->put(self::ALAMAT."/{$id}", ['solver' => 'Ani'] + self::ISI)->assertSessionHasNoErrors();
        $this->assertSame('Ani', MonthlyReport::value('solver'));
        $this->delete(self::ALAMAT."/{$id}")->assertSessionHas('sukses');
        $this->assertDatabaseCount('d_monthly_report', 0);
    }

    public function test_datanya_terpisah_dari_downtime_corporate(): void
    {
        $corporate = DowntimePelanggan::create(['segmen' => 'corporate', 'client' => 'Bank Jaya'] + self::ISI);
        $this->get(self::ALAMAT)->assertDontSee('Bank Jaya');
        $this->delete(self::ALAMAT."/{$corporate->id}")->assertNotFound();

        $this->post(self::ALAMAT, self::ISI);
        $this->get(self::ALAMAT)->assertSee('Maju'); // pesan suksesnya ikut habis di sini
        $this->assertDatabaseCount('d_downtime_pelanggan', 1);
        $this->get('/downtime-all-customer/corporate')->assertSee('Bank Jaya')->assertDontSee('Maju')->assertViewHas('baris', fn ($b) => count($b) === 1);
        $this->get('/dashboard')->assertSee('Bank Jaya')->assertDontSee('Maju');
    }

    public function test_export_pdf_analitik(): void
    {
        $alamat = self::ALAMAT.'/analitik';
        foreach ([['Biznet', '2026-12-05 10:00:00', '2026-12-05 12:00:00', 'Kabel  putus'], ['Telkom & Co', '2026-12-05 11:00:00', '2026-12-06 11:00:00', 'kabel putus'], ['Biznet', '2026-11-30 01:00:00', '2026-11-30 01:30:00', 'Listrik']] as [$vendor, $mulai, $selesai, $problem]) {
            MonthlyReport::create(['vendor' => $vendor, 'start_time' => $mulai, 'finish_time' => $selesai, 'problem' => $problem, 'backup_start' => null, 'backup_finish' => null] + self::ISI);
        }
        $this->get(self::ALAMAT)->assertSee('id="export-analitik"', false)->assertSee('Cetak Tabel (PDF)');
        $this->get('/downtime-all-customer/corporate')->assertDontSee('export-analitik')->assertDontSee('Cetak Tabel');

        $a = AnalitikGangguan::hitung(MonthlyReport::where('start_time', '>=', '2026-12-01')->get(), 'bulan', '2026-12');
        $this->assertSame([2, 1560, 780, 0, 31], [$a['jumlah'], $a['total'], $a['rata'], $a['backup'], $a['waktu']->count()]);
        $this->assertSame(['jumlah' => 2, 'menit' => 1560], collect($a['waktu'][4])->only('jumlah', 'menit')->all());
        $this->assertSame([1, 2], [$a['problem']['semua'], $a['problem']['baris'][0]['jumlah']]); // huruf dan spasi diabaikan
        $this->assertSame(['11/26', '12/26'], AnalitikGangguan::hitung(MonthlyReport::all(), 'bulan', 'semua')['waktu']->pluck('label')->all());

        $isi = [];
        View::composer('downtime.analitik', function ($v) use (&$isi) {
            $isi = [$v->getData()['a']['jumlah'], $v->getData()['saring']];
        });
        foreach (['' => [2, []], '?bulan=semua' => [3, []], '?cari=biznet' => [1, ['Pencarian' => 'biznet']], '?jenis=Lain' => [0, ['Jenis Layanan' => 'Lain']], '?bulan=semua&cari=LISTRIK+biznet' => [1, ['Pencarian' => 'LISTRIK biznet']], '?bulan=2020-01&vendor[]=x' => [0, []]] as $q => $harap) {
            $r = $this->get($alamat.$q)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $r->getContent());
            $this->assertSame($harap, $isi, $q);
        }
        $this->get($alamat)->assertDownload('laporan-analitik-bulanan-desember-2026.pdf');
    }

    public function test_hak_akses(): void
    {
        $akun = fn (string $h) => User::factory()->create(['role_id' => Role::create(['nama' => $h, 'halaman' => [$h]])->id]);
        $this->actingAs($akun('monthly-report'))->getJson(self::ALAMAT.'/analitik')->assertForbidden();
        $this->getJson(self::ALAMAT)->assertForbidden(); // centang lama "Coming soon"
        $this->actingAs($akun('laporan-bulanan'))->get(self::ALAMAT)->assertOk();
        $this->withCookie('bahasa', 'en')->get(self::ALAMAT)->assertSee('Monthly Report</h1>', false)->assertSee('Monthly customer outage report');
    }
}
