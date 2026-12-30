<?php

namespace Tests\Feature;

use App\Models\Modul;
use App\Models\ModulBab;
use App\Models\Role;
use App\Models\Sop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Aturan bersamanya diuji di SopTest; di sini yang khusus modul, dan bahwa datanya terpisah dari SOP. */
class ModulTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/learning-modules';

    private function akun(array $halaman = ['modul-pembelajaran']): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['nama' => implode($halaman)], ['halaman' => $halaman])->id]);
    }

    private function buat(array $isi = []): Modul
    {
        return Modul::findOrFail($this->postJson(self::ALAMAT, $isi + [
            'judul' => 'Dasar Jaringan', 'buku' => 'Modul NOC', 'keterangan' => 'Untuk staf baru', 'selesai' => true,
            'langkah' => [['judul' => 'Pengenalan', 'isi' => "Baris satu\nBaris dua"], ['judul' => 'Alamat IP']],
        ])->assertOk()->json('id'));
    }

    public function test_dibaca_seperti_buku(): void
    {
        $this->actingAs($this->akun());
        $this->get(self::ALAMAT)->assertOk()->assertSee('Belum ada modul')->assertDontSee('SOP');
        $a = $this->buat(['judul' => '<b>Dasar</b>']);
        $this->buat(['judul' => 'Lanjutan', 'buku' => 'modul noc']);
        $this->get(self::ALAMAT)->assertSeeInOrder(['Tata letak', 'Modul', 'Kartu', 'Daftar', 'Kanban', 'Kalender'])->assertSee('2 judul, 4 bab')->assertDontSee('<b>Dasar</b>', false)->assertDontSee('Buat SOP');
        $this->get(self::ALAMAT.'/buku?judul=MODUL+NOC')->assertOk()->assertSee('Layar penuh')->assertDontSee('<b>Dasar</b>', false)
            ->assertSeeInOrder(['Daftar isi', "#judul-{$a->id}", 'Bab 1', 'Pengenalan', 'Bab 2', 'Alamat IP', 'Lanjutan', "id=\"judul-{$a->id}\"", 'Untuk staf baru', 'id="bab-'.$a->langkah()->value('id').'"', "Baris satu\nBaris dua"], false);
        $this->get(self::ALAMAT."/{$a->id}")->assertRedirect($a->alamat());
        $this->get(self::ALAMAT.'/buku?judul=tidak-ada')->assertNotFound();
        $this->get(self::ALAMAT.'/tambah?buku=Modul+NOC')->assertOk()->assertSee('value="Modul NOC"', false)->assertSee('buku?judul=Modul%20NOC"', false)->assertSeeInOrder(['Nama modul', 'Judul', 'Ringkasan', 'Tambah bab', 'Judul bab', 'Isi bab', 'Bab :n']);
        $this->get(self::ALAMAT."/{$a->id}/ubah")->assertOk()->assertSee('Pengenalan');
    }

    public function test_terpisah_dari_sop_dan_mengikuti_hak_akses(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        $this->actingAs($saya = $this->akun(['modul-pembelajaran', 'dokumen-sop']));
        $m = $this->buat();
        $this->postJson('/standard-operating-procedures', ['judul' => 'SOP', 'selesai' => true, 'langkah' => [['judul' => 'a']]])->assertOk();
        $this->assertSame([1, 1], [Modul::count(), Sop::count()]);
        $this->get('/standard-operating-procedures')->assertDontSee('Dasar Jaringan');
        $this->get('/standard-operating-procedures/buku?judul=Modul+NOC')->assertNotFound();
        $this->actingAs($this->akun(['dokumen-sop']))->getJson(self::ALAMAT."/{$m->id}/ubah")->assertForbidden();
        $this->postJson(self::ALAMAT, ['langkah' => []])->assertForbidden();
    }

    public function test_draft_wajib_isi_dan_akun_lain(): void
    {
        $this->actingAs($this->akun());
        $this->postJson(self::ALAMAT, ['judul' => '', 'selesai' => true, 'langkah' => []])->assertJsonFragment(['judul' => ['Judul wajib diisi.'], 'langkah' => ['Isi minimal satu bab.']]);
        $draft = $this->buat(['judul' => 'Draft rahasia', 'selesai' => false]);
        $m = $this->buat();
        $this->actingAs($this->akun())->get(self::ALAMAT.'/buku?judul=Modul+NOC')->assertSee('Dasar Jaringan')->assertDontSee('Draft rahasia')->assertDontSee('data-sop-hapus', false);
        $this->get(self::ALAMAT."/{$draft->id}/ubah")->assertNotFound();
        $this->putJson(self::ALAMAT."/{$m->id}", ['judul' => 'x', 'langkah' => []])->assertForbidden();
        $this->delete(self::ALAMAT."/{$m->id}")->assertForbidden();
    }

    public function test_tambah_geser_dan_buang_bab(): void
    {
        $this->actingAs($this->akun());
        $a = $this->buat();
        $b = $this->buat(['judul' => 'Kedua', 'langkah' => [['judul' => 'B1']]]);
        $this->postJson(self::ALAMAT."/{$a->id}/langkah", ['judul' => 'Tiga'])->assertOk();
        [$a1, $a2, $a3] = $a->langkah()->pluck('id')->all();
        $b1 = $b->langkah()->value('id');
        $this->postJson(self::ALAMAT."/{$b->id}/urut", ['langkah' => $a3, 'urutan' => [$a3, $b1]])->assertOk();
        $this->assertSame([[$a1, $a2], [$a3, $b1]], [$a->langkah()->pluck('id')->all(), $b->langkah()->pluck('id')->all()]);
        $this->putJson(self::ALAMAT."/{$a->id}", ['judul' => 'Dasar', 'selesai' => true, 'langkah' => [['id' => $a2, 'judul' => 'Dua'], ['id' => $b1, 'judul' => 'Titipan']]])->assertOk();
        $this->assertSame(['Dua', 'Titipan'], $a->langkah()->pluck('judul')->all());
        $this->assertSame('B1', ModulBab::find($b1)->judul); // bab judul lain tidak tersentuh
        $this->assertNull(ModulBab::find($a1));
        $c = $this->buat(['langkah' => [['judul' => 'Tunggal']]]);
        $this->postJson(self::ALAMAT."/{$a->id}/urut", ['langkah' => $c->langkah()->value('id'), 'urutan' => [1]])->assertStatus(422)->assertJson(['message' => 'Judul yang sudah selesai harus punya minimal satu bab.']);
    }

    public function test_gambar_bab_dan_hapus(): void
    {
        Storage::fake('local');
        $this->actingAs($this->akun());
        $m = $this->buat();
        $bab = $m->langkah()->first();
        $alamat = self::ALAMAT."/{$m->id}/langkah/{$bab->id}/gambar";
        $this->postJson($alamat, ['gambar' => UploadedFile::fake()->createWithContent('a.svg', '<svg/>')])->assertJsonValidationErrors('gambar');
        $this->postJson($alamat, ['gambar' => UploadedFile::fake()->createWithContent('a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='))])->assertOk();
        $this->assertCount(1, Storage::disk('local')->files('modul'));
        $this->get($alamat)->assertOk();
        $this->get(self::ALAMAT.'/buku?judul=Modul+NOC')->assertSee("/learning-modules/{$m->id}/langkah/{$bab->id}/gambar", false);
        $this->delete(self::ALAMAT."/{$m->id}")->assertRedirect(self::ALAMAT);
        $this->assertSame([], Storage::disk('local')->files('modul'));
        $this->assertDatabaseCount('d_modul_bab', 0);
    }
}
