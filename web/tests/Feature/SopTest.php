<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Sop;
use App\Models\SopLangkah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SopTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/standard-operating-procedures';

    private function akun(): User
    {
        $role = Role::firstOrCreate(['nama' => 'NOC'], ['halaman' => ['dokumen-sop']]);

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function buat(array $isi = []): Sop
    {
        return Sop::findOrFail($this->postJson(self::ALAMAT, $isi + [
            'judul' => 'Ganti ONU', 'keterangan' => 'Untuk teknisi', 'selesai' => true,
            'langkah' => [['judul' => 'Cabut ONU lama', 'isi' => "Matikan listrik\nLepas kabel"], ['judul' => 'Pasang ONU baru']],
        ])->assertOk()->json('id'));
    }

    public function test_hak_akses_dan_menu(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        // Centang dari masa "Coming soon" tidak ikut membuka halamannya.
        $lama = Role::create(['nama' => 'Lama', 'halaman' => ['dashboard', 'standard-operating-procedures']]);
        $this->actingAs(User::factory()->create(['role_id' => $lama->id]))->get(self::ALAMAT)->assertRedirect('/dashboard');
        $this->postJson(self::ALAMAT, ['langkah' => []])->assertForbidden();
        $this->actingAs($this->akun())->get(self::ALAMAT)->assertOk()->assertSee('Prosedur Operasional Standar</h1>', false)->assertSee('Belum ada SOP');
    }

    public function test_selesai_tampil_sebagai_kartu_per_langkah(): void
    {
        $this->actingAs($this->akun());
        $s = $this->buat(['judul' => '<b>SOP</b>']);
        $this->get(self::ALAMAT)->assertSee('SOP selesai')->assertSeeInOrder(['Cabut ONU lama', 'Pasang ONU baru'])->assertDontSee('<b>SOP</b>', false);
        $this->get(self::ALAMAT."/{$s->id}")->assertOk()->assertSeeInOrder(['<b>1</b>', 'Cabut ONU lama', "Matikan listrik\nLepas kabel", '<b>2</b>', 'Pasang ONU baru'], false);
        $this->get(self::ALAMAT."/{$s->id}")->assertSeeInOrder(['Tata letak', 'Kartu', 'Daftar', 'Kanban'])->assertDontSee('Kalender')->assertSee('Tujuan SOP');
        $this->get(self::ALAMAT.'/tambah')->assertOk()->assertSeeInOrder(['Judul buku', 'Sub judul', 'Judul SOP', 'Tujuan SOP', 'Rangkaian SOP', 'Judul langkah SOP', 'Uraian langkah SOP']);
    }

    public function test_disusun_seperti_buku(): void
    {
        $this->actingAs($this->akun());
        $a = $this->buat(['judul' => 'Ganti ONU', 'buku' => 'SOP Jaringan', 'bab' => 'Pelanggan']);
        $this->buat(['judul' => 'Backup OLT', 'buku' => 'sop jaringan', 'bab' => 'Perangkat']);
        $this->buat(['judul' => 'Cek redaman', 'buku' => 'SOP Jaringan', 'bab' => 'PELANGGAN']);
        $this->buat(['judul' => 'Draft rahasia', 'buku' => 'SOP Jaringan', 'selesai' => false]);
        $this->buat(['judul' => 'Lepas']);

        $this->get(self::ALAMAT)->assertSee('SOP Jaringan</a>', false)->assertDontSee('sop jaringan</a>', false)->assertSee('SOP lainnya</a>', false)->assertSee('4 SOP');
        $this->get(self::ALAMAT.'/buku?judul=SOP+JARINGAN')->assertOk()->assertSee("id=\"sop-{$a->id}\"", false)->assertDontSee('Lepas</span>', false)
            ->assertSeeInOrder(['Daftar isi', '<b>1.1</b>', 'Ganti ONU', '<b>1.2</b>', 'Cek redaman', '<b>2.1</b>', 'Backup OLT', 'Tujuan SOP', 'Rangkaian SOP', 'Cabut ONU lama'], false);
        $this->get(self::ALAMAT.'/buku')->assertOk()->assertSee('Lepas')->assertDontSee('Backup OLT');
        $this->get(self::ALAMAT.'/buku?judul=tidak-ada')->assertNotFound();
        $this->get(self::ALAMAT.'/tambah?buku=SOP+Jaringan&bab=Pelanggan')->assertSee('value="SOP Jaringan"', false)->assertSee('value="Pelanggan"', false);

        // Akun lain membaca buku yang sama, tanpa draft dan tanpa tombol ubah.
        $this->actingAs($this->akun())->get(self::ALAMAT.'/buku?judul=SOP+Jaringan')->assertSee('Ganti ONU')->assertDontSee('Draft rahasia')->assertDontSee('data-sop-hapus', false);
    }

    public function test_kasus_ganjil_buku_dan_langkah(): void
    {
        $this->actingAs($this->akun());
        $a = $this->buat(['judul' => 'Satu', 'buku' => 'SOP  Jaringan ', 'bab' => '2026', 'langkah' => [['judul' => 'Tunggal']]]);
        $b = $this->buat(['judul' => 'Dua', 'buku' => 'SOP Jaringan', 'bab' => '2025']);
        $this->assertSame('SOP Jaringan', $a->buku); // spasi ganda tidak membuat buku kembar
        $this->get(self::ALAMAT.'/buku?judul[]=x')->assertNotFound();
        $this->get(self::ALAMAT.'/tambah?buku[]=x&bab[]=y')->assertOk();

        // SOP yang sudah selesai tidak bisa dikosongkan dengan menyeret langkah terakhirnya.
        $l = $a->langkah()->value('id');
        $this->postJson(self::ALAMAT."/{$b->id}/urut", ['langkah' => $l, 'urutan' => [$l]])->assertStatus(422);
        $this->assertSame(1, $a->langkah()->count());

        // Setelah menghapus, tetap di bukunya selama masih ada isinya.
        $this->delete(self::ALAMAT."/{$a->id}")->assertRedirect(route('sop.buku', ['judul' => 'SOP Jaringan']));
        $this->delete(self::ALAMAT."/{$b->id}")->assertRedirect(self::ALAMAT);
    }

    public function test_draft_boleh_belum_lengkap_dan_hanya_terlihat_pembuatnya(): void
    {
        $this->actingAs($saya = $this->akun());
        $this->postJson(self::ALAMAT, ['judul' => '', 'selesai' => true, 'langkah' => [['judul' => 'a']]])->assertJsonValidationErrors('judul');
        $this->postJson(self::ALAMAT, ['judul' => 'x', 'selesai' => true, 'langkah' => []])->assertJsonValidationErrors('langkah');
        $s = $this->buat(['judul' => '', 'selesai' => false, 'langkah' => []]);
        $this->assertSame(['Tanpa judul', null, $saya->id], [$s->judul, $s->selesai_pada, $s->user_id]);
        $this->get(self::ALAMAT)->assertSee('Tanpa judul');

        $this->actingAs(User::factory()->administrator()->create());
        $this->get(self::ALAMAT)->assertDontSee('Tanpa judul');
        $this->get(self::ALAMAT."/{$s->id}")->assertNotFound();
        $this->putJson(self::ALAMAT."/{$s->id}", ['judul' => 'x', 'langkah' => []])->assertNotFound();
    }

    public function test_akun_lain_hanya_bisa_melihat_termasuk_administrator(): void
    {
        $this->actingAs($saya = $this->akun());
        $s = $this->buat();
        $l = $s->langkah()->first();
        foreach ([$this->akun(), $admin = User::factory()->administrator()->create()] as $lain) {
            $this->actingAs($lain)->get(self::ALAMAT."/{$s->id}")->assertOk()->assertSee('Cabut ONU lama')->assertDontSee('data-sop-hapus', false);
            $this->get(self::ALAMAT."/{$s->id}/ubah")->assertForbidden();
            $this->putJson(self::ALAMAT."/{$s->id}", ['judul' => 'x', 'langkah' => []])->assertForbidden();
            $this->postJson(self::ALAMAT."/{$s->id}/langkah/{$l->id}/gambar")->assertForbidden();
            $this->delete(self::ALAMAT."/{$s->id}")->assertForbidden();
        }
        // SOP tidak ikut hilang bersama akun pembuatnya; Administrator yang mengurusnya.
        $saya->delete();
        $this->actingAs($admin)->get(self::ALAMAT."/{$s->id}/ubah")->assertOk();
    }

    public function test_ubah_urutan_tambah_dan_buang_langkah(): void
    {
        $this->actingAs($this->akun());
        [$a, $b] = $this->buat()->langkah()->pluck('id')->all();
        $asing = $this->buat(['judul' => 'Lain'])->langkah()->first();
        $s = Sop::firstWhere('judul', 'Ganti ONU');

        $r = $this->putJson(self::ALAMAT."/{$s->id}", ['judul' => 'Ganti ONU', 'selesai' => true, 'langkah' => [
            ['id' => $b, 'judul' => 'Pasang'], ['judul' => 'Tes'], ['id' => $asing->id, 'judul' => 'Titipan'],
        ]])->assertOk();
        $this->assertSame($b, $r->json('langkah.0'));
        $this->assertSame(['Pasang', 'Tes', 'Titipan'], $s->langkah()->pluck('judul')->all());
        $this->assertDatabaseMissing('d_sop_langkah', ['id' => $a]);
        $this->assertSame(['Cabut ONU lama', 1], [$asing->fresh()->judul, Sop::whereKeyNot($s->id)->count()]); // langkah SOP lain tidak tersentuh
    }

    public function test_tata_letak_tambah_dan_geser_langkah(): void
    {
        $this->actingAs($saya = $this->akun());
        $a = $this->buat();
        $b = $this->buat(['judul' => 'Kedua', 'langkah' => [['judul' => 'B1'], ['judul' => 'B2']]]);
        $this->get(self::ALAMAT)->assertOk()->assertSeeInOrder(['Tata letak', 'Buku', 'Kartu', 'Daftar', 'Kanban', 'Kalender']);

        $this->postJson(self::ALAMAT."/{$a->id}/langkah", ['judul' => ' '])->assertJsonValidationErrors('judul');
        $this->postJson(self::ALAMAT."/{$a->id}/langkah", ['judul' => 'Tes'])->assertOk();
        [$a1, $a2, $a3] = $a->langkah()->pluck('id')->all();
        [$b1, $b2] = $b->langkah()->pluck('id')->all();
        $this->postJson(self::ALAMAT."/{$a->id}/urut", ['langkah' => $a3, 'urutan' => [$a3, $a1]])->assertOk(); // $a2 tidak disebut: tetap ada
        $this->assertSame([$a3, $a1, $a2], $a->langkah()->pluck('id')->all());
        $this->postJson(self::ALAMAT."/{$b->id}/urut", ['langkah' => $a1, 'urutan' => [$b1, $a1, $b2]])->assertOk();
        $this->assertSame([[$a3, $a2], [$b1, $a1, $b2]], [$a->langkah()->pluck('id')->all(), $b->langkah()->pluck('id')->all()]);

        // Akun lain tidak bisa menambah, menggeser, atau mengambil langkahnya; draftnya bahkan tidak ditemukan.
        $this->actingAs($this->akun());
        $c = $this->buat(['judul' => 'Milik lain']);
        $this->postJson(self::ALAMAT."/{$a->id}/langkah", ['judul' => 'x'])->assertForbidden();
        $this->postJson(self::ALAMAT."/{$a->id}/urut", ['langkah' => $a2, 'urutan' => [$a2]])->assertForbidden();
        $this->postJson(self::ALAMAT."/{$c->id}/urut", ['langkah' => $a2, 'urutan' => [$a2]])->assertForbidden();
        $this->assertSame($a->id, SopLangkah::find($a2)->sop_id);

        $this->actingAs($saya);
        $penuh = $this->buat(['langkah' => array_fill(0, 100, ['judul' => 'x'])]);
        $this->postJson(self::ALAMAT."/{$penuh->id}/langkah", ['judul' => 'x'])->assertStatus(422);
        $this->postJson(self::ALAMAT."/{$penuh->id}/urut", ['langkah' => $a2, 'urutan' => [$a2]])->assertStatus(422);
    }

    public function test_gambar_langkah(): void
    {
        Storage::fake('local');
        $this->actingAs($this->akun());
        $s = $this->buat();
        [$a, $b] = $s->langkah()->get()->all();
        $alamat = self::ALAMAT."/{$s->id}/langkah/{$a->id}/gambar";
        $png = fn () => UploadedFile::fake()->createWithContent('a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        // Berkas sungguhan, karena jenis berkas tiruan ditebak Laravel dari namanya, bukan dari isinya.
        file_put_contents($palsu = tempnam(sys_get_temp_dir(), 'sop'), '<?php echo 1;');
        $this->postJson($alamat, ['gambar' => UploadedFile::fake()->createWithContent('a.svg', '<svg/>')])->assertJsonValidationErrors('gambar');
        $this->postJson($alamat, ['gambar' => new UploadedFile($palsu, 'a.png', null, null, true)])->assertJsonValidationErrors('gambar');
        unlink($palsu);
        $this->postJson($alamat, ['gambar' => $png()])->assertOk();
        $lama = $a->fresh()->gambar;
        $this->get($alamat)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(self::ALAMAT."/{$s->id}")->assertSee("/langkah/{$a->id}/gambar", false);

        $this->postJson($alamat, ['gambar' => $png()])->assertOk();
        Storage::disk('local')->assertMissing($lama);
        $this->postJson(self::ALAMAT."/{$s->id}/langkah/{$b->id}/gambar", ['gambar' => $png()])->assertOk();
        $this->assertCount(2, Storage::disk('local')->files('sop'));

        $this->putJson(self::ALAMAT."/{$s->id}", ['judul' => 'x', 'selesai' => true, 'langkah' => [['id' => $a->id, 'judul' => 'a', 'hapus_gambar' => true], ['id' => $b->id, 'judul' => 'b']]])->assertOk();
        $this->assertSame([$b->fresh()->gambar], Storage::disk('local')->files('sop'));
        $this->get($alamat)->assertNotFound();

        $this->delete(self::ALAMAT."/{$s->id}")->assertRedirect(self::ALAMAT)->assertSessionHas('sukses');
        $this->assertSame([], Storage::disk('local')->files('sop'));
        $this->assertDatabaseCount('d_sop_langkah', 0);
    }
}
