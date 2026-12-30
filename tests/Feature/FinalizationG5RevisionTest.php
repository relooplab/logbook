<?php

namespace Tests\Feature;

use App\Models\FinalizationApproval;
use App\Models\FinalizationDecision;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Revisi G5 (PR 57):
 * F1 — program Selesai menolak SEMUA penulisan finalisasi (draft & kirim);
 * F2 — tahap penyelesaian pasca-unlock dibatasi penanda revisi_dibuka_at;
 * F5 — identitas pelaku riwayat keputusan disimpan sebagai pelaku_nama.
 */
class FinalizationG5RevisionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        foreach (['mahasiswa', 'dosen', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        Notification::fake();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string $name = 'User'): User
    {
        $id = uniqid();
        $user = User::create([
            'name' => $name.' '.$id,
            'email' => $id.'@t.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'NIM'.$id : null,
            'nidn' => $role === 'dosen' ? 'NIDN'.$id : null,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function program(array $roles, string $fase = 'sidang', string $jenis = 'ta', string $status = MahasiswaTa::STATUS_AKTIF, ?User $student = null): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => ($student ?? $this->user('mahasiswa', 'Mhs'))->id,
            'jenis' => $jenis,
            'fase' => $fase,
            'status_ta' => $status,
            'target_sesi' => 7,
        ], $roles));
    }

    private function pdf(string $name = 'dokumen.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 100, 'application/pdf');
    }

    private function unlockViaHttp(User $dosen, ThesisFinalization $f, string $item, string $alasan)
    {
        return $this->actingAs($dosen)->post(route('finalization.unlock', [$f, $item]), ['alasan' => $alasan]);
    }

    private function selesaikanManual(MahasiswaTa $ta, User $dosen): void
    {
        $ta->update([
            'selesai_at' => now(),
            'selesai_oleh_id' => $dosen->id,
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN,
            'selesai_catatan' => 'Berkas fisik diterima.',
        ]);
    }

    // ---------------------------------------------------------------- F1

    public function test_f1_program_selesai_menolak_penulisan_draft_dan_kirim_tanpa_mengubah_kolom_atau_berkas(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $mhs = $this->user('mahasiswa', 'Mhs Final');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'penguji_1_id' => $p2->id,
        ], 'achievement', 'ta', MahasiswaTa::STATUS_AKTIF, $mhs);
        $this->selesaikanManual($ta, $p1);

        $oldPath = 'finalization/'.$ta->id.'/cover-lama.pdf';
        Storage::disk('local')->put($oldPath, 'pdf lama');
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak lama',
            'abstrak_status' => 'rejected',
            'keyword' => 'kunci lama',
            'keyword_status' => 'draft',
            'cover_path' => $oldPath,
            'cover_original_name' => 'cover-lama.pdf',
            'cover_status' => 'rejected',
        ]);

        // aksi=draft dengan teks + berkas baru ditolak sebelum write.
        $draft = $this->actingAs($mhs)->post(route('finalization.store', $ta), [
            'aksi' => 'draft',
            'abstrak' => 'Abstrak baru',
            'keyword' => 'kunci baru',
            'cover' => $this->pdf('cover-baru.pdf'),
        ]);
        $draft->assertSessionHasErrors('aksi');
        $this->assertStringContainsString('Selesai', (string) $draft->getSession()->get('errors')->first('aksi'));

        $fresh = $f->fresh();
        $this->assertSame('Abstrak lama', $fresh->abstrak);
        $this->assertSame('rejected', $fresh->abstrak_status);
        $this->assertSame('kunci lama', $fresh->keyword);
        $this->assertSame('draft', $fresh->keyword_status);
        $this->assertSame($oldPath, $fresh->cover_path);
        $this->assertSame('cover-lama.pdf', $fresh->cover_original_name);
        $this->assertSame('rejected', $fresh->cover_status);
        Storage::disk('local')->assertExists($oldPath);
        $this->assertSame([$oldPath], Storage::disk('local')->allFiles());

        // aksi=kirim juga ditolak dengan efek yang sama.
        $kirim = $this->actingAs($mhs)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN),
            'abstrak' => 'Abstrak kirim baru',
            'keyword' => 'kunci kirim baru',
            'cover' => $this->pdf('cover-kirim-baru.pdf'),
        ]);
        $kirim->assertSessionHasErrors('aksi');

        $fresh = $f->fresh();
        $this->assertSame('Abstrak lama', $fresh->abstrak);
        $this->assertSame('rejected', $fresh->abstrak_status);
        $this->assertSame('kunci lama', $fresh->keyword);
        $this->assertSame('draft', $fresh->keyword_status);
        $this->assertSame($oldPath, $fresh->cover_path);
        $this->assertSame('rejected', $fresh->cover_status);
        Storage::disk('local')->assertExists($oldPath);
        $this->assertSame([$oldPath], Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('finalization_approvals', 0);
        Notification::assertNothingSent();
    }

    public function test_f1_setelah_program_dibuka_kembali_lewat_permintaan_revisi_penulisan_berjalan_normal(): void
    {
        Carbon::setTestNow('2026-03-01 08:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $mhs = $this->user('mahasiswa', 'Mhs Revisi');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'penguji_1_id' => $p2->id,
        ], 'achievement', 'ta', MahasiswaTa::STATUS_AKTIF, $mhs);
        $this->selesaikanManual($ta, $p1);

        $oldPath = 'finalization/'.$ta->id.'/cover-lama.pdf';
        Storage::disk('local')->put($oldPath, 'pdf lama');
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak versi satu',
            'abstrak_status' => 'approved',
            'abstrak_first_approved_at' => now(),
            'abstrak_approved_by_id' => $p1->id,
            'keyword' => 'kunci lama',
            'keyword_status' => 'rejected',
            'cover_path' => $oldPath,
            'cover_original_name' => 'cover-lama.pdf',
            'cover_status' => 'rejected',
        ]);

        // Dosen lain meminta revisi -> program dibuka kembali ke fase sidang.
        $this->unlockViaHttp($p2, $f, 'abstrak', 'Perbaiki abstrak setelah selesai.')
            ->assertRedirect()
            ->assertSessionHas('success');

        $taFresh = $ta->fresh();
        $this->assertSame('sidang', $taFresh->fase);
        $this->assertNotNull($taFresh->revisi_dibuka_at);
        $this->assertTrue($taFresh->inCompletionStage());
        $this->assertSame('rejected', $f->fresh()->abstrak_status);

        // Draf teks + berkas baru kini tersimpan normal dan berkas lama diganti.
        $this->actingAs($mhs)->post(route('finalization.store', $ta), [
            'aksi' => 'draft',
            'abstrak' => 'Abstrak revisi draf',
            'cover' => $this->pdf('cover-baru.pdf'),
        ])->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $fresh = $f->fresh();
        $this->assertSame('Abstrak revisi draf', $fresh->abstrak);
        $this->assertSame('draft', $fresh->abstrak_status);
        $this->assertSame('draft', $fresh->cover_status);
        $this->assertNotSame($oldPath, $fresh->cover_path);
        Storage::disk('local')->assertExists($fresh->cover_path);
        Storage::disk('local')->assertMissing($oldPath);
        $this->assertCount(1, Storage::disk('local')->allFiles());

        // Kirim ulang juga berjalan normal.
        $this->actingAs($mhs)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN),
            'abstrak' => 'Abstrak revisi final',
            'keyword' => 'kunci baru',
        ])->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $fresh = $f->fresh();
        $this->assertSame('submitted', $fresh->abstrak_status);
        $this->assertSame('submitted', $fresh->keyword_status);
        $this->assertSame('Abstrak revisi final', $fresh->abstrak);
    }

    // ---------------------------------------------------------------- F2

    public function test_f2_unlock_di_fase_sidang_yang_belum_pernah_selesai_tidak_memicu_tahap_penyelesaian(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $mhs = $this->user('mahasiswa', 'Mhs Sidang');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'penguji_1_id' => $p2->id,
        ], 'sidang', 'ta', MahasiswaTa::STATUS_AKTIF, $mhs);
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak',
            'abstrak_status' => 'approved',
            'abstrak_first_approved_at' => now(),
            'abstrak_approved_by_id' => $p1->id,
            'keyword' => 'kunci',
            'keyword_status' => 'draft',
        ]);

        $this->assertFalse($ta->fresh()->inCompletionStage());

        $this->unlockViaHttp($p2, $f, 'abstrak', 'Perbaiki abstrak di fase sidang.')
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $ta->fresh();
        $this->assertSame('sidang', $fresh->fase);
        $this->assertNull($fresh->revisi_dibuka_at, 'unlock saat belum Selesai tidak menandai buka-kembali');
        $this->assertFalse($fresh->inCompletionStage(), 'dashboard pra-sidang biasa tidak berubah');
        $this->assertSame('rejected', $f->fresh()->abstrak_status);

        $dashboard = $this->actingAs($mhs)->get(route('dashboard'))->assertOk();
        $html = $dashboard->getContent();
        $this->assertStringNotContainsString('data-next-step="completion"', $html);
        $sidebar = Str::between($html, '<aside id="sidebar"', '</aside>');
        $this->assertStringNotContainsString(route('finalization.index', $ta), $sidebar);
        $this->assertStringNotContainsString('Finalisasi Tugas Akhir', $sidebar);
    }

    public function test_f2_program_selesai_manual_tanpa_bahan_unlock_menandai_revisi_dan_dapat_kirim_ulang(): void
    {
        Carbon::setTestNow('2026-03-01 08:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $mhs = $this->user('mahasiswa', 'Mhs Manual');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'penguji_1_id' => $p2->id,
        ], 'achievement', 'ta', MahasiswaTa::STATUS_AKTIF, $mhs);
        $this->selesaikanManual($ta, $p1);
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak',
            'abstrak_status' => 'approved',
            'abstrak_first_approved_at' => now(),
            'abstrak_approved_by_id' => $p1->id,
            'keyword' => 'kunci',
            'keyword_status' => 'draft',
        ]);

        $this->unlockViaHttp($p2, $f, 'abstrak', 'Perbaiki abstrak pasca selesai.')
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $ta->fresh();
        $this->assertSame('sidang', $fresh->fase);
        $this->assertNull($fresh->selesai_at);
        $this->assertNotNull($fresh->revisi_dibuka_at);
        $this->assertTrue($fresh->inCompletionStage());
        $this->assertSame('rejected', $f->fresh()->abstrak_status);

        $html = $this->actingAs($mhs)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('data-next-step="completion"', $html);
        $this->assertStringContainsString(route('finalization.index', $ta), $html);

        // Kirim ulang perbaikan tetap berjalan dan tahap penyelesaian bertahan.
        $this->actingAs($mhs)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN),
            'abstrak' => 'Abstrak revisi final',
        ])->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('submitted', $f->fresh()->abstrak_status);
        $this->assertTrue($ta->fresh()->inCompletionStage());
        $this->assertStringContainsString(
            'data-next-step="completion"',
            $this->actingAs($mhs)->get(route('dashboard'))->assertOk()->getContent()
        );
    }

    public function test_f2_selesai_lagi_membersihkan_penanda_revisi_dibuka(): void
    {
        Carbon::setTestNow('2026-03-01 08:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $mhs = $this->user('mahasiswa', 'Mhs Siklus');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'penguji_1_id' => $p2->id,
        ], 'achievement', 'ta', MahasiswaTa::STATUS_AKTIF, $mhs);
        $this->selesaikanManual($ta, $p1);
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak',
            'abstrak_status' => 'approved',
            'abstrak_first_approved_at' => now(),
            'abstrak_approved_by_id' => $p1->id,
            'keyword' => 'k', 'keyword_status' => 'approved',
            'cover_path' => 'f/c.pdf', 'cover_status' => 'approved',
            'pengesahan_path' => 'f/p.pdf', 'pengesahan_status' => 'approved',
            'full_file_path' => 'f/f.pdf', 'full_file_status' => 'approved',
        ]);

        $this->unlockViaHttp($p2, $f, 'abstrak', 'Revisi siklus kedua.')
            ->assertRedirect()
            ->assertSessionHas('success');
        $reopened = $ta->fresh();
        $this->assertSame('sidang', $reopened->fase);
        $this->assertNotNull($reopened->revisi_dibuka_at);
        $this->assertTrue($reopened->inCompletionStage());

        $this->actingAs($mhs)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN),
            'abstrak' => 'Abstrak revisi siklus kedua',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('submitted', $f->fresh()->abstrak_status);

        // Persetujuan terakhir menandai Selesai lagi dan membersihkan penanda.
        $this->actingAs($p1)->post(route('finalization.approve', [$f, 'abstrak']))
            ->assertRedirect()
            ->assertSessionHas('success');

        $selesai = $ta->fresh();
        $this->assertSame('achievement', $selesai->fase);
        $this->assertNull($selesai->revisi_dibuka_at, 'penanda dibersihkan saat markSelesai berhasil');
        $this->assertTrue($selesai->inCompletionStage());
    }

    // ---------------------------------------------------------------- F5

    public function test_f5_keputusan_menyimpan_pelaku_nama_dan_bertahan_setelah_user_dihapus(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $mhs = $this->user('mahasiswa', 'Mhs Riwayat');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'penguji_1_id' => $p2->id,
        ], 'sidang', 'ta', MahasiswaTa::STATUS_AKTIF, $mhs);
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak',
            'abstrak_status' => 'submitted',
            'keyword' => 'K',
            'keyword_status' => 'approved',
            'keyword_first_approved_at' => now(),
            'keyword_approved_by_id' => $p1->id,
            'pengesahan_path' => 'f/p.pdf',
            'pengesahan_status' => 'submitted',
        ]);
        foreach ([$p1->id, $p2->id] as $rid) {
            foreach (['abstrak', 'pengesahan'] as $item) {
                FinalizationApproval::create([
                    'finalization_id' => $f->id,
                    'item' => $item,
                    'pembimbing_id' => $rid,
                    'status' => 'pending',
                ]);
            }
        }

        // approve
        $this->actingAs($p1)->post(route('finalization.approve', [$f, 'abstrak']))
            ->assertRedirect()->assertSessionHas('success');
        $approved = FinalizationDecision::where('finalization_id', $f->id)
            ->where('action', FinalizationDecision::ACTION_APPROVED)->firstOrFail();
        $this->assertSame($p1->name, $approved->pelaku_nama);
        $this->assertSame($p1->name, $approved->actorName());

        // reject
        $this->actingAs($p2)->post(route('finalization.reject', [$f, 'pengesahan']), ['alasan' => 'Pengesahan kurang lengkap.'])
            ->assertRedirect()->assertSessionHas('success');
        $rejected = FinalizationDecision::where('finalization_id', $f->id)
            ->where('action', FinalizationDecision::ACTION_REJECTED)->firstOrFail();
        $this->assertSame($p2->name, $rejected->pelaku_nama);
        $this->assertSame($p2->name, $rejected->actorName());

        // unlock (minta revisi)
        $this->unlockViaHttp($p2, $f, 'keyword', 'Kata kunci perlu diperbaiki.')
            ->assertRedirect()->assertSessionHas('success');
        $revision = FinalizationDecision::where('finalization_id', $f->id)
            ->where('action', FinalizationDecision::ACTION_REVISION_REQUESTED)->firstOrFail();
        $this->assertSame($p2->name, $revision->pelaku_nama);
        $this->assertSame($p2->name, $revision->actorName());

        // approve-all
        $ta2 = $this->program(['pembimbing_1_id' => $p1->id], 'sidang', 'ta', MahasiswaTa::STATUS_AKTIF);
        $g = $ta2->finalization()->create([
            'abstrak' => 'Abstrak 2',
            'abstrak_status' => 'approved',
            'keyword' => 'K2', 'keyword_status' => 'approved',
            'cover_path' => 'f/c.pdf', 'cover_status' => 'approved',
            'pengesahan_path' => 'f/p.pdf', 'pengesahan_status' => 'approved',
            'full_file_path' => 'f/f.pdf', 'full_file_status' => 'submitted',
        ]);
        FinalizationApproval::create([
            'finalization_id' => $g->id,
            'item' => 'full_file',
            'pembimbing_id' => $p1->id,
            'status' => 'pending',
        ]);
        $this->actingAs($p1)->post(route('finalization.approve-all', $g))
            ->assertRedirect()->assertSessionHas('success');
        $bulk = FinalizationDecision::where('finalization_id', $g->id)->firstOrFail();
        $this->assertSame($p1->name, $bulk->pelaku_nama);
        $this->assertSame($p1->name, $bulk->actorName());

        // Data legacy tanpa pelaku_nama tetap memakai relasi user.
        $legacy = FinalizationDecision::create([
            'finalization_id' => $f->id,
            'item' => 'keyword',
            'user_id' => $p1->id,
            'action' => FinalizationDecision::ACTION_APPROVED,
            'alasan' => null,
        ]);
        $this->assertSame($p1->name, $legacy->fresh()->actorName());

        // Hapus akun pelaku: user_id null, pelaku_nama tetap, fallback legacy -> 'Dosen'.
        $p1Name = $p1->name;
        $p2Name = $p2->name;
        $p1->delete();
        $p2->delete();

        $approvedFresh = $approved->fresh();
        $this->assertNull($approvedFresh->user_id);
        $this->assertSame($p1Name, $approvedFresh->pelaku_nama);
        $this->assertSame($p1Name, $approvedFresh->actorName());

        $rejectedFresh = $rejected->fresh();
        $this->assertNull($rejectedFresh->user_id);
        $this->assertSame($p2Name, $rejectedFresh->actorName());

        $revisionFresh = $revision->fresh();
        $this->assertNull($revisionFresh->user_id);
        $this->assertSame($p2Name, $revisionFresh->actorName());

        $bulkFresh = $bulk->fresh();
        $this->assertNull($bulkFresh->user_id);
        $this->assertSame($p1Name, $bulkFresh->actorName());

        $legacyFresh = $legacy->fresh();
        $this->assertNull($legacyFresh->user_id);
        $this->assertSame('Dosen', $legacyFresh->actorName());
    }
}
