<?php

namespace Tests\Feature;

use App\Models\Papan;
use App\Models\PapanDaftar;
use App\Models\PapanTugas;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PapanTugasTest extends TestCase
{
    use RefreshDatabase;

    private function akun(): User
    {
        $role = Role::firstOrCreate(['nama' => 'NOC'], ['halaman' => ['main-board']]);

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function aksi(string $aksi, array $isi = []): TestResponse
    {
        return $this->postJson('/to-do-list/aksi', ['aksi' => $aksi] + $isi);
    }

    /** @return array{User, Papan, PapanDaftar} */
    private function mulai(): array
    {
        $u = $this->akun();
        $this->actingAs($u)->get('/to-do-list')->assertOk();
        $p = Papan::where('user_id', $u->id)->sole();

        return [$u, $p, $p->daftar()->sole()];
    }

    private function tugas(PapanDaftar $d, string $judul, array $isi = []): PapanTugas
    {
        return PapanTugas::findOrFail($this->aksi('tugas.tambah', ['daftar_id' => $d->id, 'judul' => $judul] + $isi)->assertOk()->json('baru'));
    }

    public function test_hak_akses_dan_papan_bawaan(): void
    {
        $this->get('/to-do-list')->assertRedirect('/login');
        $lain = Role::create(['nama' => 'Lain', 'halaman' => ['dashboard']]);
        $this->actingAs(User::factory()->create(['role_id' => $lain->id]))->get('/to-do-list')->assertRedirect('/dashboard');
        $this->aksi('papan.tambah', ['nama' => 'x'])->assertForbidden();

        [, $p, $d] = $this->mulai();
        $this->get('/to-do-list')->assertSee('Daftar Tugas</h1>', false)->assertDontSee('Main Board');
        $this->assertSame(['To-Do List', 1], [$p->nama, Papan::count()]);
        $this->aksi('papan.hapus', ['papan_id' => $p->id])->assertStatus(422);
        $this->aksi('daftar.hapus', ['daftar_id' => $d->id])->assertStatus(422);
        $this->aksi('tidak.ada')->assertNotFound();
        $this->aksi('tugas.tambah', ['daftar_id' => $d->id, 'judul' => '</script><b>'])->assertOk();
        $this->get('/to-do-list')->assertDontSee('</script><b>', false);
    }

    public function test_tugas_ubah_selesai_hapus_pulih(): void
    {
        [, , $d] = $this->mulai();
        $a = $this->tugas($d, 'A');
        $b = $this->tugas($d, 'B');
        $sub = $this->tugas($d, 'sub', ['induk_id' => $a->id]);
        $this->assertLessThan($a->urutan, $b->urutan);
        $this->aksi('tugas.tambah', ['daftar_id' => $d->id, 'judul' => ' '])->assertStatus(422);
        $this->aksi('tugas.tambah', ['daftar_id' => $d->id, 'judul' => 'cucu', 'induk_id' => $sub->id])->assertStatus(422);

        $this->aksi('tugas.ubah', ['id' => $a->id, 'tanggal' => '2026-12-31', 'jam' => '08:30', 'prioritas' => 3, 'label' => ['NOC', 'BTS']])->assertOk();
        $this->assertSame(['08:30', 3, ['NOC', 'BTS']], [$a->fresh()->jam, $a->fresh()->prioritas, $a->fresh()->label]);
        $this->aksi('tugas.ubah', ['id' => $a->id, 'tanggal' => null])->assertOk();
        $this->assertNull($a->fresh()->jam);
        $this->aksi('tugas.ubah', ['id' => $a->id, 'prioritas' => 9])->assertStatus(422);

        $this->aksi('tugas.selesai', ['ids' => [$a->id], 'selesai' => true])->assertOk();
        $this->assertNotNull($sub->fresh()->selesai_pada);
        $this->aksi('daftar.bersihkan', ['daftar_id' => $d->id])->assertOk();
        $this->assertSame([$b->id], PapanTugas::pluck('id')->all());
        $this->aksi('daftar.terhapus', ['daftar_id' => $d->id])->assertJsonCount(2, 'tugas');
        $this->aksi('tugas.pulih', ['ids' => [$a->id]])->assertOk();
        $this->assertSame(3, PapanTugas::count());
        $this->aksi('tugas.riwayat', ['id' => $a->id])->assertJsonPath('riwayat.0.kegiatan', 'memulihkan tugas');
    }

    public function test_waktu_dibuat_dan_selesai_dicatat_otomatis(): void
    {
        $this->travelTo('2026-12-29 03:20:15');
        [, , $d] = $this->mulai();
        $t = $this->tugas($d, 'A', ['created_at' => '2020-01-01 00:00:00']);
        $this->travelTo('2026-12-29 03:30:30');
        $r = $this->aksi('tugas.selesai', ['ids' => [$t->id], 'selesai' => true])->assertOk();
        $r->assertJsonPath('isi.tugas.0.dibuat', '2026-12-29T03:20:15+00:00')->assertJsonPath('isi.tugas.0.selesai', '2026-12-29T03:30:30+00:00');
        $this->aksi('tugas.selesai', ['ids' => [$t->id], 'selesai' => false])->assertJsonPath('isi.tugas.0.selesai', null);
    }

    public function test_tugas_berulang(): void
    {
        $this->travelTo('2026-12-29 03:00:00');
        [, , $d] = $this->mulai();
        $t = $this->tugas($d, 'Cek', ['tanggal' => '2026-10-31', 'ulangi' => 'bulanan']);
        $this->tugas($d, 'langkah', ['induk_id' => $t->id]);
        $this->aksi('tugas.selesai', ['ids' => [$t->id], 'selesai' => true])->assertOk();
        $baru = PapanTugas::whereNull('induk_id')->whereNull('selesai_pada')->sole();
        $this->assertSame(['2026-12-31', 'bulanan', 1], [$baru->tanggal->toDateString(), $baru->ulangi, $baru->anak()->whereNull('selesai_pada')->count()]);
        $this->assertNull($t->fresh()->ulangi);
    }

    public function test_pindah_urut_dan_salin(): void
    {
        [, $p, $d] = $this->mulai();
        $this->aksi('daftar.tambah', ['papan_id' => $p->id, 'nama' => 'Dua'])->assertOk();
        $dua = $p->daftar()->where('nama', 'Dua')->sole();
        [$a, $b, $c] = [$this->tugas($d, 'A'), $this->tugas($d, 'B'), $this->tugas($dua, 'C')];
        $sub = $this->tugas($d, 'sub', ['induk_id' => $a->id]);

        $r = $this->aksi('tugas.pindah', ['ids' => [$a->id], 'daftar_id' => $dua->id, 'urutan' => [$c->id, $a->id]])->assertOk();
        $this->assertSame($dua->id, $sub->fresh()->daftar_id);
        $this->assertSame([$c->id, $a->id], collect($r->json('isi.tugas'))->where('daftar', $dua->id)->whereNull('induk')->pluck('id')->values()->all());
        $this->aksi('tugas.pindah', ['ids' => [$a->id], 'daftar_id' => $dua->id, 'induk_id' => $c->id])->assertStatus(422);
        $this->aksi('tugas.pindah', ['ids' => [$b->id], 'daftar_id' => $dua->id, 'induk_id' => $c->id])->assertOk();
        $this->assertSame($c->id, $b->fresh()->induk_id);

        $this->aksi('daftar.salin', ['daftar_id' => $dua->id])->assertOk();
        $this->assertSame(4, PapanDaftar::where('nama', 'like', 'Dua (%')->sole()->tugas()->count());
        $r = $this->aksi('daftar.urut', ['papan_id' => $p->id, 'ids' => [$dua->id, $d->id]])->assertOk();
        $this->assertSame($dua->id, $r->json('isi.daftar.0.id'));
    }

    /** @return array<string, array{bool}> */
    public static function penonton(): array
    {
        return ['role lain' => [false], 'administrator' => [true]];
    }

    #[DataProvider('penonton')]
    public function test_akun_lain_hanya_melihat(bool $admin): void
    {
        Storage::fake('local');
        [$ani, $p, $d] = $this->mulai();
        $t = $this->tugas($d, 'tugas ani');
        $this->postJson("/to-do-list/lampiran/{$t->id}", ['berkas' => UploadedFile::fake()->createWithContent('a.txt', 'isi')])->assertOk();
        $l = $t->lampiran()->sole();
        $dihapus = $this->tugas($d, 'dihapus ani');
        $this->aksi('tugas.hapus', ['ids' => [$dihapus->id]])->assertOk();
        $this->aksi('papan.tambah', ['nama' => 'Proyek Ani'])->assertOk();

        $budi = $admin ? User::factory()->administrator()->create() : $this->akun();
        $this->actingAs($budi)->get('/to-do-list')->assertOk()->assertSee('tugas ani');
        $pBudi = Papan::where('user_id', $budi->id)->sole();
        $dBudi = $pBudi->daftar()->sole();
        $tBudi = $this->tugas($dBudi, 'tugas budi');
        $isi = $this->getJson('/to-do-list/data')->assertOk()->json('isi');
        $this->assertSame([$dBudi->id, $d->id], array_column($isi['daftar'], 'id')); // milik sendiri lebih dulu
        $punyaAni = $isi['daftar'][1];
        $this->assertSame([$pBudi->id, "Tugas {$ani->name}", $ani->id, $ani->name], [$punyaAni['papan'], $punyaAni['nama'], $punyaAni['pemilik'], $isi['nama'][$ani->id]]);
        $this->assertSame(['Daftar Tugas', 'Proyek Ani'], array_column($isi['papan'], 'nama'));

        $sebelum = $this->keadaan($ani, $p);
        foreach ([
            ['papan.ubah', ['papan_id' => $p->id, 'nama' => 'x']], ['papan.hapus', ['papan_id' => $p->id]], ['papan.impor', ['papan_id' => $p->id, 'baris' => [['judul' => 'x']]]],
            ['daftar.tambah', ['papan_id' => $p->id, 'nama' => 'x']], ['daftar.ubah', ['daftar_id' => $d->id, 'nama' => 'x']], ['daftar.salin', ['daftar_id' => $d->id]], ['daftar.hapus', ['daftar_id' => $d->id]],
            ['daftar.urut', ['papan_id' => $p->id, 'ids' => [$d->id]]], ['daftar.bersihkan', ['daftar_id' => $d->id]], ['daftar.terhapus', ['daftar_id' => $d->id]],
            ['tugas.tambah', ['daftar_id' => $d->id, 'judul' => 'x']], ['tugas.tambah', ['daftar_id' => $dBudi->id, 'judul' => 'x', 'induk_id' => $t->id]],
            ['tugas.ubah', ['id' => $t->id, 'judul' => 'x']], ['tugas.selesai', ['ids' => [$t->id], 'selesai' => true]], ['tugas.salin', ['id' => $t->id]],
            ['tugas.pindah', ['ids' => [$t->id], 'daftar_id' => $dBudi->id]], ['tugas.pindah', ['ids' => [$tBudi->id], 'daftar_id' => $d->id]],
            ['tugas.hapus', ['ids' => [$tBudi->id, $t->id]]], ['tugas.pulih', ['ids' => [$dihapus->id]]], ['lampiran.hapus', ['id' => $l->id]],
        ] as [$aksi, $kirim]) {
            $r = $this->aksi($aksi, $kirim);
            $this->assertSame([422, 'Tugas akun lain hanya bisa dilihat. Yang bisa mengubahnya hanya pembuatnya.'], [$r->status(), $r->json('message')], $aksi);
        }
        $this->postJson("/to-do-list/lampiran/{$t->id}", ['berkas' => UploadedFile::fake()->createWithContent('b.txt', 'isi')])->assertStatus(422);
        $this->assertSame($sebelum, $this->keadaan($ani, $p));
        $this->assertNotSoftDeleted($tBudi, deletedAtColumn: 'dihapus_pada');

        $this->aksi('tugas.riwayat', ['id' => $t->id])->assertOk()->assertJsonCount(2, 'riwayat');
        $this->aksi('papan.riwayat', ['papan_id' => $p->id])->assertOk();
        $this->get("/to-do-list/lampiran/{$l->id}")->assertOk()->assertDownload('a.txt');

        // Ditugaskan ke Budi pun tetap hanya melihat.
        $this->actingAs($ani)->aksi('tugas.ubah', ['id' => $t->id, 'petugas_id' => $budi->id])->assertOk();
        $this->actingAs($budi)->aksi('tugas.selesai', ['ids' => [$t->id], 'selesai' => true])->assertStatus(422);
    }

    private function keadaan(User $u, Papan $p): string
    {
        return json_encode([Papan::where('user_id', $u->id)->get(), $p->daftar()->get(), PapanTugas::withTrashed()->with('lampiran')->whereIn('daftar_id', $p->daftar()->select('id'))->get()]);
    }

    public function test_lampiran(): void
    {
        Storage::fake('local');
        [, $p] = $this->mulai();
        $id = $this->aksi('papan.tambah', ['nama' => 'Proyek'])->json('baru');
        $this->aksi('daftar.tambah', ['papan_id' => $id, 'nama' => 'D']);
        $t = $this->tugas(PapanDaftar::where('papan_id', $id)->sole(), 'T');
        $this->postJson("/to-do-list/lampiran/{$t->id}", ['berkas' => UploadedFile::fake()->createWithContent('x.php', '<?php echo 1;')])->assertStatus(422);
        $this->postJson("/to-do-list/lampiran/{$t->id}", ['berkas' => UploadedFile::fake()->createWithContent('catatan.txt', 'isi catatan')])->assertOk();
        $l = $t->lampiran()->sole();
        $this->get("/to-do-list/lampiran/{$l->id}")->assertOk()->assertDownload('catatan.txt');

        $pemilik = auth()->user();
        $this->actingAs($this->akun())->get("/to-do-list/lampiran/{$l->id}")->assertOk();
        $this->actingAs($pemilik)->aksi('papan.hapus', ['papan_id' => $id])->assertOk();
        Storage::disk('local')->assertMissing($l->berkas);
        $this->assertSame([$p->id], Papan::where('user_id', $pemilik->id)->pluck('id')->all());
    }

    public function test_impor(): void
    {
        [, $p, $d] = $this->mulai();
        $this->aksi('papan.impor', ['papan_id' => $p->id, 'baris' => [
            ['judul' => 'satu', 'detail' => null, 'tanggal' => '2027-01-02', 'daftar' => null], ['judul' => 'dua', 'daftar' => 'Gudang'], ['judul' => 'tiga', 'daftar' => 'gudang'],
        ]])->assertOk()->assertJson(['jumlah' => 3]);
        $this->assertSame(['satu'], $d->tugas()->pluck('judul')->all());
        $this->assertSame(['dua', 'tiga'], PapanDaftar::where('nama', 'Gudang')->sole()->tugas()->orderBy('urutan')->pluck('judul')->all());
        $this->aksi('papan.impor', ['papan_id' => $p->id, 'baris' => [['judul' => 'x', 'tanggal' => '31/12/2026']]])->assertStatus(422);
    }
}
