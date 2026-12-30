<?php

namespace Tests\Feature;

use App\Models\FinalizationApproval;
use App\Models\FinalizationDecision;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Notifications\FinalizationReviewRequested;
use App\Services\TaCompletionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Keputusan HQ 16 Des 2026 (PR 57):
 * - semua dosen terkait (P1/P2/penguji 1/2, unik) menerima permintaan saat kirim;
 * - cukup SATU keputusan per item submitted;
 * - unlock Opsi A hanya untuk dosen lain dalam 1 bulan kalender sejak persetujuan pertama;
 * - riwayat keputusan permanen; pengingat & submitted_at per item.
 */
class FinalizationDecisionTest extends TestCase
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

    private function submit(MahasiswaTa $ta, array $payload): void
    {
        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.store', $ta), array_merge(['aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN)], $payload))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    private function approveViaHttp(User $dosen, ThesisFinalization $f, string $item): void
    {
        $this->actingAs($dosen)
            ->post(route('finalization.approve', [$f, $item]))
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    private function unlockViaHttp(User $dosen, ThesisFinalization $f, string $item, string $alasan)
    {
        return $this->actingAs($dosen)->post(route('finalization.unlock', [$f, $item]), ['alasan' => $alasan]);
    }

    private function fourReviewers(MahasiswaTa $ta): array
    {
        return [$ta->pembimbing1, $ta->pembimbing2, $ta->penguji1, $ta->penguji2];
    }

    // ---------------------------------------------------------------- reviewers & kirim

    public function test_kirim_mengirim_permintaan_ke_semua_reviewer_unik_dan_bukan_draf(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $u1 = $this->user('dosen', 'U1');
        $u2 = $this->user('dosen', 'U2');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
            'penguji_1_id' => $p1->id, // duplikat peran: tetap satu user
            'penguji_2_id' => $u1->id,
        ]);
        $f = $ta->finalization()->create([]);

        // Draf tidak mengirim permintaan.
        $this->actingAs($ta->mahasiswa)->post(route('finalization.store', $ta), [
            'aksi' => 'draft',
            'abstrak' => 'Draf abstrak.',
        ])->assertRedirect();
        Notification::assertNothingSent();
        $this->assertSame(
            [$p1->id, $p2->id, $u1->id],
            $f->fresh()->reviewers()->pluck('id')->all()
        );

        $this->submit($ta, [
            'abstrak' => 'Abstrak lengkap.',
            'keyword' => 'emisi, TPA',
        ]);

        $f->refresh();
        $url = route('finalization.review').'#finalisasi-'.$f->id;
        $message = $ta->mahasiswa->name.' mengirim 2 berkas finalisasi untuk disetujui: Abstrak, Kata kunci.';
        foreach ([$p1, $p2, $u1] as $reviewer) {
            Notification::assertSentToTimes($reviewer, FinalizationReviewRequested::class, 1);
            Notification::assertSentTo($reviewer, FinalizationReviewRequested::class, function (FinalizationReviewRequested $n) use ($f, $url, $message) {
                return $n->message === $message
                    && $n->url === $url
                    && $n->subject === 'Finalisasi menunggu persetujuan'
                    && $n->channels === ['database', 'mail']
                    && $n->finalization->id === $f->id
                    && $n->items === ['abstrak', 'keyword']
                    && $n->reminder === false;
            });
        }
        Notification::assertNotSentTo($u2, FinalizationReviewRequested::class);
        Notification::assertNotSentTo($ta->mahasiswa, FinalizationReviewRequested::class);

        // Setiap reviewer punya baris pending untuk tiap item yang dikirim.
        foreach (['abstrak', 'keyword'] as $item) {
            foreach ([$p1->id, $p2->id, $u1->id] as $rid) {
                $this->assertDatabaseHas('finalization_approvals', [
                    'finalization_id' => $f->id,
                    'item' => $item,
                    'pembimbing_id' => $rid,
                    'status' => 'pending',
                ]);
            }
        }
        $this->assertDatabaseCount('finalization_approvals', 6);

        // Semua reviewer (termasuk penguji dan peran ganda) melihat antrean yang sama.
        foreach ([$p1, $p2, $u1] as $reviewer) {
            $this->assertSame(['abstrak', 'keyword'], $f->itemsAwaiting($reviewer));
            $this->assertCount(1, ThesisFinalization::awaitingFor($reviewer));
            $this->assertSame([$p1->id, $p2->id, $u1->id], $f->pendingDosenFor('abstrak')->pluck('id')->all());
        }
    }

    // ---------------------------------------------------------------- satu keputusan cukup

    public function test_satu_keputusan_penguji_menyetujui_item_dan_antrean_hilang_untuk_semua(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $u1 = $this->user('dosen', 'U1');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
            'penguji_1_id' => $u1->id,
        ]);
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak siap.',
            'abstrak_status' => 'submitted',
        ]);
        foreach ([$p1->id, $p2->id, $u1->id] as $rid) {
            FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $rid, 'status' => 'pending']);
        }

        $this->approveViaHttp($u1, $f, 'abstrak');

        $fresh = $f->fresh();
        $this->assertSame('approved', $fresh->abstrak_status);
        $this->assertSame($u1->id, (int) $fresh->abstrak_approved_by_id);
        $this->assertNotNull($fresh->abstrak_first_approved_at);
        $this->assertCount(1, $fresh->approvals()->where('item', 'abstrak')->get());
        $this->assertSame('approved', $fresh->approvals()->where('item', 'abstrak')->first()->status);

        foreach ([$p1, $p2, $u1] as $reviewer) {
            $this->assertSame([], $fresh->itemsAwaiting($reviewer));
            $this->assertCount(0, ThesisFinalization::awaitingFor($reviewer));
            $this->assertSame(0, \App\Support\DosenInbox::for($reviewer)->counts()['finalisasi']);
        }
        $this->assertTrue($fresh->pendingDosenFor('abstrak')->isEmpty());

        $this->assertDatabaseHas('finalization_decisions', [
            'finalization_id' => $f->id,
            'item' => 'abstrak',
            'user_id' => $u1->id,
            'action' => FinalizationDecision::ACTION_APPROVED,
        ]);

        Notification::assertSentTo($ta->mahasiswa, ActivityNotification::class, function ($n) use ($u1) {
            return $n->message === 'Abstrak disetujui '.$u1->name.'.'
                && $n->channels === ['database'];
        });
    }

    public function test_approve_all_penguji_menyetujui_semua_dan_item_terakhir_selesai(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $u1 = $this->user('dosen', 'U1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $u1->id]);
        $f = $ta->finalization()->create([
            'abstrak' => 'A', 'abstrak_status' => 'submitted',
            'keyword' => 'K', 'keyword_status' => 'submitted',
            'cover_path' => 'f/c.pdf', 'cover_status' => 'approved',
            'pengesahan_path' => 'f/p.pdf', 'pengesahan_status' => 'approved',
            'full_file_path' => 'f/f.pdf', 'full_file_status' => 'approved',
        ]);

        $this->actingAs($u1)
            ->post(route('finalization.approve-all', $f))
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $f->fresh();
        $this->assertTrue($fresh->allItemsApproved());
        $this->assertSame('approved', $fresh->abstrak_status);
        $this->assertSame('approved', $fresh->keyword_status);
        $this->assertSame($u1->id, (int) $fresh->abstrak_approved_by_id);
        $this->assertSame($u1->id, (int) $fresh->keyword_approved_by_id);
        $this->assertNotNull($fresh->abstrak_first_approved_at);
        $this->assertNotNull($fresh->keyword_first_approved_at);

        $taFresh = $ta->fresh();
        $this->assertSame('achievement', $taFresh->fase);
        $this->assertSame(MahasiswaTa::SELESAI_FINALISASI, $taFresh->selesai_cara);
        $this->assertSame($u1->id, (int) $taFresh->selesai_oleh_id);
        $this->assertNotNull($taFresh->selesai_at);

        $this->assertSame(2, FinalizationDecision::where('finalization_id', $f->id)->where('action', 'approved')->where('user_id', $u1->id)->count());
        Notification::assertSentTo($ta->mahasiswa, ActivityNotification::class, fn ($n) => str_contains($n->message, 'Semua berkas finalisasi disetujui'));
    }

    public function test_reject_oleh_penguji_alasan_valid_dan_riwayat_tersimpan(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $u1 = $this->user('dosen', 'U1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $u1->id]);
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak', 'abstrak_status' => 'submitted',
            'keyword' => 'K', 'keyword_status' => 'approved',
            'keyword_first_approved_at' => now()->subDay(),
            'keyword_approved_by_id' => $p1->id,
        ]);

        // Alasan kosong / spasi saja / terlalu pendek / terlalu panjang ditolak.
        foreach (['', '     ', '  ab  ', str_repeat('x', 1001)] as $bad) {
            $this->actingAs($u1)->post(route('finalization.reject', [$f, 'abstrak']), ['alasan' => $bad])
                ->assertSessionHasErrors('alasan');
        }
        $this->assertSame('submitted', $f->fresh()->abstrak_status);

        $this->actingAs($u1)
            ->post(route('finalization.reject', [$f, 'abstrak']), ['alasan' => '  Abstrak kurang lengkap.  '])
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $f->fresh();
        $this->assertSame('rejected', $fresh->abstrak_status);
        $this->assertSame('approved', $fresh->keyword_status, 'item lain utuh');
        $this->assertNotNull($fresh->keyword_first_approved_at);

        $this->assertDatabaseHas('finalization_approvals', [
            'finalization_id' => $f->id,
            'item' => 'abstrak',
            'pembimbing_id' => $u1->id,
            'status' => 'rejected',
            'alasan' => 'Abstrak kurang lengkap.',
        ]);
        $this->assertDatabaseCount('finalization_approvals', 1);

        $decision = FinalizationDecision::where('finalization_id', $f->id)->where('action', FinalizationDecision::ACTION_REJECTED)->firstOrFail();
        $this->assertSame($u1->id, (int) $decision->user_id);
        $this->assertSame('abstrak', $decision->item);
        $this->assertSame('Abstrak kurang lengkap.', $decision->alasan);
        $this->assertNotNull($decision->created_at);

        Notification::assertSentTo($ta->mahasiswa, ActivityNotification::class, function ($n) use ($u1, $ta) {
            return $n->message === $u1->name.' meminta perbaikan Abstrak: Abstrak kurang lengkap.'
                && $n->url === route('finalization.index', $ta);
        });
    }

    public function test_approve_stale_tidak_mengubah_approval_dan_riwayat(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $u1 = $this->user('dosen', 'U1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $u1->id]);
        $f = $ta->finalization()->create(['abstrak' => 'Abstrak', 'abstrak_status' => 'submitted']);

        $this->approveViaHttp($p1, $f, 'abstrak');
        $firstApprovedAt = $f->fresh()->abstrak_first_approved_at;

        // Usang: item sudah approved, dosen lain tidak boleh menimpa keputusan.
        $this->actingAs($u1)->post(route('finalization.approve', [$f, 'abstrak']))
            ->assertSessionHasErrors('item');
        $this->actingAs($u1)->post(route('finalization.reject', [$f, 'abstrak']), ['alasan' => 'Alasan yang cukup panjang.'])
            ->assertSessionHasErrors('item');

        $fresh = $f->fresh();
        $this->assertSame('approved', $fresh->abstrak_status);
        $this->assertSame($p1->id, (int) $fresh->abstrak_approved_by_id);
        $this->assertEquals($firstApprovedAt, $fresh->abstrak_first_approved_at);
        $this->assertSame(1, FinalizationDecision::where('finalization_id', $f->id)->count());
    }

    // ---------------------------------------------------------------- kewenangan

    public function test_ketidakberwenangan_dan_nilai_tetap_pembimbing_saja(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $u1 = $this->user('dosen', 'U1');
        $lain = $this->user('dosen', 'Lain');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $u1->id]);
        $f = $ta->finalization()->create(['abstrak' => 'Abstrak', 'abstrak_status' => 'submitted']);

        // Dosen tidak terkait, mahasiswa, dan program nonaktif tidak boleh memutuskan.
        $this->actingAs($lain)->post(route('finalization.approve', [$f, 'abstrak']))->assertForbidden();
        $this->actingAs($lain)->post(route('finalization.reject', [$f, 'abstrak']), ['alasan' => 'Alasan cukup panjang.'])->assertForbidden();
        $this->actingAs($lain)->post(route('finalization.approve-all', $f))->assertForbidden();
        $this->actingAs($ta->mahasiswa)->post(route('finalization.approve', [$f, 'abstrak']))->assertForbidden();

        $nonaktif = $this->program(['pembimbing_1_id' => $p1->id], 'sidang', 'ta', MahasiswaTa::STATUS_NONAKTIF);
        $g = $nonaktif->finalization()->create(['abstrak' => 'Abstrak', 'abstrak_status' => 'submitted']);
        $this->actingAs($p1)->post(route('finalization.approve', [$g, 'abstrak']))->assertForbidden();

        // Peran terbaru dibaca: penguji lama yang diganti tidak lagi berwenang.
        $ta->update(['penguji_1_id' => $lain->id]);
        $this->actingAs($u1)->post(route('finalization.approve', [$f, 'abstrak']))->assertForbidden();

        // Nilai tetap hanya pembimbing.
        $this->actingAs($lain)->post(route('finalization.nilai', $f), ['nilai' => 90])->assertForbidden();
        $this->actingAs($u1)->post(route('finalization.nilai', $f), ['nilai' => 85])->assertForbidden();
        $this->assertNull($f->fresh()->nilai);

        $this->actingAs($p1)->post(route('finalization.nilai', $f), ['nilai' => 88.5])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('88.5', (string) $f->fresh()->nilai);
    }

    // ---------------------------------------------------------------- Opsi A unlock

    public function test_unlock_opsi_a_hanya_dosen_lain_dalam_jendela_dan_alasan_valid(): void
    {
        Carbon::setTestNow('2026-01-31 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $u1 = $this->user('dosen', 'U1');
        $lain = $this->user('dosen', 'Lain');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'pembimbing_2_id' => $p2->id, 'penguji_1_id' => $u1->id]);
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak', 'abstrak_status' => 'submitted',
            'keyword' => 'K', 'keyword_status' => 'approved', 'keyword_first_approved_at' => now()->subDays(2), 'keyword_approved_by_id' => $p1->id,
        ]);

        $this->approveViaHttp($p1, $f, 'abstrak');
        Carbon::setTestNow('2026-02-10 10:00:00');

        // Pemberi persetujuan versi ini tidak boleh meminta revisi lewat unlock.
        $this->unlockViaHttp($p1, $f, 'abstrak', 'Perlu diperbaiki lagi.')->assertSessionHasErrors('item');
        // Dosen di luar program ditolak 403.
        $this->actingAs($lain)->post(route('finalization.unlock', [$f, 'abstrak']), ['alasan' => 'Perlu diperbaiki lagi.'])->assertForbidden();

        // Validasi alasan 5–1000 tanpa spasi kosong.
        foreach (['', '     ', '  abc  ', str_repeat('y', 1001)] as $bad) {
            $this->unlockViaHttp($u1, $f, 'abstrak', $bad)->assertSessionHasErrors('alasan');
        }
        $this->assertSame('approved', $f->fresh()->abstrak_status);

        $this->unlockViaHttp($u1, $f, 'abstrak', '  Abstrak perlu perbaikan.  ')
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $f->fresh();
        $this->assertSame('rejected', $fresh->abstrak_status);
        $this->assertNull($fresh->abstrak_approved_by_id);
        $this->assertSame('approved', $fresh->keyword_status, 'item lain utuh');
        $this->assertNotNull($fresh->abstrak_first_approved_at, 'jejak persetujuan pertama dipertahankan');

        $this->assertDatabaseHas('finalization_approvals', [
            'finalization_id' => $f->id,
            'item' => 'abstrak',
            'pembimbing_id' => $u1->id,
            'status' => 'rejected',
            'alasan' => 'Abstrak perlu perbaikan.',
        ]);
        $actions = FinalizationDecision::where('finalization_id', $f->id)->orderBy('id')->get();
        $this->assertSame([FinalizationDecision::ACTION_APPROVED, FinalizationDecision::ACTION_REVISION_REQUESTED], $actions->pluck('action')->all());
        $this->assertSame($p1->id, (int) $actions[0]->user_id);
        $this->assertSame($u1->id, (int) $actions[1]->user_id);
        $this->assertSame('Abstrak perlu perbaikan.', $actions[1]->alasan);

        // Notifikasi mahasiswa database+mail SEKALI untuk permintaan revisi ini.
        // (Notifikasi persetujuan sebelumnya sudah tercatat terpisah.)
        $unlockNotifications = Notification::sent($ta->mahasiswa, ActivityNotification::class)
            ->filter(fn ($n) => str_contains($n->message, 'meminta revisi'));
        $this->assertCount(1, $unlockNotifications);
        $notification = $unlockNotifications->first();
        $this->assertSame(['database', 'mail'], $notification->channels);
        $this->assertStringContainsString($u1->name, $notification->message);
        $this->assertStringContainsString('Abstrak', $notification->message);
        $this->assertStringContainsString('Abstrak perlu perbaikan.', $notification->message);
        $this->assertSame(route('finalization.index', $ta), $notification->url);
        // P1 (pemberi persetujuan) tidak ikut menerima notifikasi permintaan revisi ini.
        Notification::assertNotSentTo($p1, ActivityNotification::class);

        // Permintaan unlock usang setelah item rejected ditolak tanpa mengubah riwayat.
        $this->unlockViaHttp($p2, $f, 'abstrak', 'Permintaan usang lagi.')
            ->assertSessionHasErrors('item');
        $this->assertSame(2, FinalizationDecision::where('finalization_id', $f->id)->count());
    }

    public function test_unlock_deadline_bulan_pendek_tepat_batas_dan_sesudah(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $u1 = $this->user('dosen', 'U1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $u1->id]);
        $f = $ta->finalization()->create([
            'abstrak' => 'A', 'abstrak_status' => 'submitted',
            'keyword' => 'K', 'keyword_status' => 'submitted',
        ]);

        Carbon::setTestNow('2026-01-31 10:00:00');
        $this->approveViaHttp($p1, $f, 'abstrak');
        $this->approveViaHttp($p1, $f, 'keyword');
        $fresh = $f->fresh();
        $this->assertSame('2026-02-28 10:00:00', $fresh->reopenUntil('abstrak')->format('Y-m-d H:i:s'));

        // Tepat batas (inklusif, presisi detik): masih boleh.
        Carbon::setTestNow('2026-02-28 10:00:00');
        $this->assertTrue($fresh->canReopen($u1, 'abstrak'));
        $this->unlockViaHttp($u1, $f, 'abstrak', 'Masih dalam jendela revisi.')
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('rejected', $f->fresh()->abstrak_status);

        // Satu detik sesudah batas: ditolak, item tetap approved.
        Carbon::setTestNow('2026-02-28 10:00:01');
        $this->assertFalse($f->fresh()->canReopen($u1, 'keyword'));
        $this->unlockViaHttp($u1, $f, 'keyword', 'Sudah lewat jendela revisi.')
            ->assertSessionHasErrors('item');
        $this->assertSame('approved', $f->fresh()->keyword_status);
    }

    public function test_first_approved_at_tidak_reset_dan_riwayat_permanen_setelah_resubmit(): void
    {
        Carbon::setTestNow('2026-01-10 09:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $u1 = $this->user('dosen', 'U1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'pembimbing_2_id' => $p2->id, 'penguji_1_id' => $u1->id]);
        $f = $ta->finalization()->create(['abstrak' => 'Versi satu', 'abstrak_status' => 'submitted']);
        foreach ([$p1->id, $p2->id, $u1->id] as $rid) {
            FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $rid, 'status' => 'pending']);
        }

        $this->approveViaHttp($p1, $f, 'abstrak');
        $first = $f->fresh()->abstrak_first_approved_at;
        $this->assertNotNull($first);

        // Dosen lain meminta revisi.
        Carbon::setTestNow('2026-01-12 09:00:00');
        $this->unlockViaHttp($u1, $f, 'abstrak', 'Perbaiki metode.')->assertSessionHas('success');

        // Mahasiswa kirim ulang versi perbaikan (boleh setelah jendela ditutup).
        Carbon::setTestNow('2026-02-20 09:00:00');
        $this->submit($ta, ['abstrak' => 'Versi dua yang diperbaiki']);
        $fresh = $f->fresh();
        $this->assertSame('submitted', $fresh->abstrak_status);
        $this->assertEquals($first, $fresh->abstrak_first_approved_at, 'first_approved_at tidak reset');
        $this->assertEquals(Carbon::parse('2026-02-20 09:00:00'), $fresh->submittedAt('abstrak'));

        // Disetujui ulang oleh dosen lain sesudah jendela tutup — tetap boleh;
        // jendela tetap dari persetujuan pertama.
        Carbon::setTestNow('2026-02-21 09:00:00');
        $this->approveViaHttp($p2, $f, 'abstrak');
        $fresh = $f->fresh();
        $this->assertSame($p2->id, (int) $fresh->abstrak_approved_by_id);
        $this->assertEquals($first, $fresh->abstrak_first_approved_at);
        $this->assertSame('2026-02-10 09:00:00', $fresh->reopenUntil('abstrak')->format('Y-m-d H:i:s'));

        // Riwayat permanen: approve P1 -> minta revisi U1 -> approve ulang P2.
        $actions = FinalizationDecision::where('finalization_id', $f->id)->orderBy('id')->get();
        $this->assertSame([
            FinalizationDecision::ACTION_APPROVED,
            FinalizationDecision::ACTION_REVISION_REQUESTED,
            FinalizationDecision::ACTION_APPROVED,
        ], $actions->pluck('action')->all());
        $this->assertSame([$p1->id, $u1->id, $p2->id], $actions->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame('Perbaiki metode.', $actions[1]->alasan);

        // Approve ulang tidak membuka jendela baru: sesudah batas tetap ditolak.
        Carbon::setTestNow('2026-02-21 09:00:01');
        $this->assertFalse($fresh->canReopen($u1, 'abstrak'));
        $this->unlockViaHttp($u1, $f, 'abstrak', 'Minta revisi lagi.')->assertSessionHasErrors('item');
        $this->assertSame('approved', $f->fresh()->abstrak_status);
    }

    public function test_data_legacy_tanpa_tanggal_persetujuan_tepercaya_tidak_membuka_jendela(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $u1 = $this->user('dosen', 'U1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $u1->id]);
        $f = $ta->finalization()->create(['abstrak' => 'Lama', 'abstrak_status' => 'approved']);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $p1->id, 'status' => 'approved']);

        $this->assertNull($f->reopenUntil('abstrak'));
        $this->assertFalse($f->canReopen($u1, 'abstrak'));

        $this->unlockViaHttp($u1, $f, 'abstrak', 'Coba minta revisi.')->assertSessionHasErrors('item');
        $this->assertSame('approved', $f->fresh()->abstrak_status);
        $this->assertSame(0, FinalizationDecision::where('finalization_id', $f->id)->count());
    }

    // ---------------------------------------------------------------- buka fase & akses

    public function test_unlock_reopens_fase_auto_ke_sidang_dan_kp_ke_seminar_kp(): void
    {
        Carbon::setTestNow('2026-03-01 08:00:00');

        // (a) TA selesai otomatis (finalisasi) — dibuka kembali ke sidang.
        $p1 = $this->user('dosen', 'P1');
        $u1 = $this->user('dosen', 'U1');
        $mhs = $this->user('mahasiswa', 'Mhs Auto');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $u1->id], 'achievement', 'ta', 'aktif', $mhs);
        $ta->update([
            'selesai_at' => now(),
            'selesai_oleh_id' => $p1->id,
            'selesai_cara' => MahasiswaTa::SELESAI_FINALISASI,
        ]);
        $f = $ta->finalization()->create([
            'abstrak' => 'A', 'abstrak_status' => 'approved', 'abstrak_first_approved_at' => now(),
            'abstrak_approved_by_id' => $p1->id,
            'keyword' => 'K', 'keyword_status' => 'approved',
        ]);
        $this->unlockViaHttp($u1, $f, 'abstrak', 'Revisi abstrak pasca sidang.')
            ->assertRedirect()->assertSessionHas('success');
        // Hanya satu notifikasi permintaan revisi (tidak ada notifikasi revert ganda).
        $sent = Notification::sent($mhs, ActivityNotification::class)->filter(fn ($n) => str_contains($n->message, 'meminta revisi'));
        $this->assertCount(1, $sent);
        $this->assertSame(['database', 'mail'], $sent->first()->channels);
        $this->assertStringContainsString('Status Selesai ikut dibatalkan', $sent->first()->message);
        $taFresh = $ta->fresh();
        $this->assertSame('sidang', $taFresh->fase);
        $this->assertNull($taFresh->selesai_at);
        $this->assertNull($taFresh->selesai_oleh_id);
        $this->assertNull($taFresh->selesai_cara);
        $this->assertNull($taFresh->selesai_catatan);
        $this->assertSame('rejected', $f->fresh()->abstrak_status);
        $this->assertSame('approved', $f->fresh()->keyword_status);

        // (b) KP selesai → kembali ke seminar_kp.
        $p2 = $this->user('dosen', 'P2');
        $kp = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $p2->id], 'selesai', 'kp');
        $kp->update([
            'selesai_at' => now(),
            'selesai_oleh_id' => $p1->id,
            'selesai_cara' => MahasiswaTa::SELESAI_FINALISASI,
        ]);
        $h = $kp->finalization()->create([
            'full_file_path' => 'f/full.pdf', 'full_file_status' => 'approved',
            'full_file_first_approved_at' => now(), 'full_file_approved_by_id' => $p1->id,
        ]);
        $this->unlockViaHttp($p2, $h, 'full_file', 'Laporan KP perlu diperbaiki.')
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('seminar_kp', $kp->fresh()->fase);
        $this->assertNull($kp->fresh()->selesai_at);
        $this->assertSame('rejected', $h->fresh()->full_file_status);
    }

    public function test_akses_perbaikan_setelah_selesai_manual_tanpa_bahan_dan_kp(): void
    {
        Carbon::setTestNow('2026-03-01 08:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $mhs = $this->user('mahasiswa', 'Mhs Manual');
        $manual = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $p2->id], 'achievement', 'ta', 'aktif', $mhs);
        $manual->update([
            'selesai_at' => now(),
            'selesai_oleh_id' => $p1->id,
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN,
            'selesai_catatan' => 'Berkas fisik diterima.',
        ]);
        $g = $manual->finalization()->create([
            'abstrak' => 'A', 'abstrak_status' => 'approved', 'abstrak_first_approved_at' => now(),
            'abstrak_approved_by_id' => $p1->id,
        ]);

        $this->unlockViaHttp($p2, $g, 'abstrak', 'Perbaiki abstrak.')
            ->assertRedirect()->assertSessionHas('success');
        $sent = Notification::sent($mhs, ActivityNotification::class)->filter(fn ($n) => str_contains($n->message, 'meminta revisi'));
        $this->assertCount(1, $sent);
        $fresh = $manual->fresh();
        $this->assertSame('sidang', $fresh->fase);
        $this->assertNull($fresh->selesai_at);
        $this->assertNull($fresh->selesai_cara);
        $this->assertNull($fresh->selesai_catatan);
        $this->assertTrue($fresh->inCompletionStage(), 'perbaikan tetap dapat diakses tanpa record bahan');
        $this->assertSame('rejected', $g->fresh()->abstrak_status);

        $dashboard = $this->actingAs($mhs)->get(route('dashboard'))->assertOk();
        $dashboard->assertSee(route('finalization.index', $manual), false);
        $this->actingAs($mhs)->get(route('finalization.index', $manual))->assertOk();

        // Mahasiswa biasa pra-sidang (tanpa perbaikan) tidak berubah aturannya.
        $biasa = $this->program([], 'sidang');
        $this->assertFalse($biasa->inCompletionStage());
    }

    // ---------------------------------------------------------------- reminder API

    public function test_submitted_at_dan_jejak_pengingat_per_item(): void
    {
        Carbon::setTestNow('2026-04-01 08:00:00');
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $ta->finalization()->create([]);

        $this->submit($ta, ['abstrak' => 'Abstrak awal.']);
        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-01 08:00:00'), $fresh->submittedAt('abstrak'));
        $this->assertNull($fresh->submittedAt('keyword'));
        $this->assertNull($fresh->last_reminded_at);
        $this->assertNull($fresh->abstrak_auto_reminded_at);
        $this->assertNull($fresh->abstrak_first_approved_at);

        // Nilai & pengingat tidak menyentuh submitted_at.
        Carbon::setTestNow('2026-04-02 08:00:00');
        $this->actingAs($p1)->post(route('finalization.nilai', $fresh), ['nilai' => 80])->assertSessionHas('success');
        $fresh = $f->fresh();
        $fresh->update(['last_reminded_at' => now(), 'abstrak_auto_reminded_at' => now()]);
        $this->assertTrue($fresh->last_reminded_at instanceof \Carbon\CarbonInterface);
        $this->assertTrue($fresh->fresh()->abstrak_auto_reminded_at instanceof \Carbon\CarbonInterface);
        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-01 08:00:00'), $fresh->submittedAt('abstrak'));
        $this->assertSame('80', (string) $fresh->nilai);

        // Kirim item lain tidak menyentuh submitted_at / jejak pengingat item lama.
        Carbon::setTestNow('2026-04-03 08:00:00');
        $this->submit($ta, ['keyword' => 'emisi']);
        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-01 08:00:00'), $fresh->submittedAt('abstrak'));
        $this->assertEquals(Carbon::parse('2026-04-02 08:00:00'), $fresh->abstrak_auto_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-03 08:00:00'), $fresh->submittedAt('keyword'));
        $this->assertNull($fresh->keyword_auto_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-02 08:00:00'), $fresh->last_reminded_at);

        // Kirim ulang item rejected = versi baru: submitted_at & auto reminder di-reset, first_approved_at tetap.
        $fresh->update(['abstrak_first_approved_at' => Carbon::parse('2026-03-15 08:00:00')]);
        Carbon::setTestNow('2026-04-04 08:00:00');
        $this->actingAs($p1)->post(route('finalization.reject', [$fresh, 'abstrak']), ['alasan' => 'Perbaiki abstrak.'])->assertSessionHas('success');
        Carbon::setTestNow('2026-04-05 08:00:00');
        $this->submit($ta, ['abstrak' => 'Abstrak revisi.']);
        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-05 08:00:00'), $fresh->submittedAt('abstrak'));
        $this->assertNull($fresh->abstrak_auto_reminded_at);
        $this->assertEquals(Carbon::parse('2026-03-15 08:00:00'), $fresh->abstrak_first_approved_at);

        // Data legacy tanpa submitted_at: helper null (konservatif).
        $taLegacy = $this->program(['pembimbing_1_id' => $p1->id]);
        $legacy = $taLegacy->finalization()->create(['abstrak_status' => 'submitted']);
        $this->assertNull($legacy->submittedAt('abstrak'));
        $this->assertNull($legacy->last_reminded_at);
    }

    public function test_antrean_tidak_menagih_program_nonaktif_atau_selesai(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $u1 = $this->user('dosen', 'U1');

        $aktif = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $u1->id], 'sidang');
        $aktif->finalization()->create(['abstrak' => 'A', 'abstrak_status' => 'submitted']);

        $selesai = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $u1->id], 'achievement');
        $selesai->finalization()->create(['abstrak' => 'A', 'abstrak_status' => 'submitted']);

        $nonaktif = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $u1->id], 'sidang', 'ta', MahasiswaTa::STATUS_NONAKTIF);
        $nonaktif->finalization()->create(['abstrak' => 'A', 'abstrak_status' => 'submitted']);

        foreach ([$p1, $u1] as $reviewer) {
            $rows = ThesisFinalization::awaitingFor($reviewer);
            $this->assertCount(1, $rows);
            $this->assertSame($aktif->id, $rows[0]['finalization']->mahasiswa_ta_id);
        }

        $kp = $this->program(['pembimbing_1_id' => $p1->id], 'seminar_kp', 'kp');
        $kp->finalization()->create(['full_file_path' => 'f.pdf', 'full_file_status' => 'submitted']);
        $rows = ThesisFinalization::awaitingFor($p1);
        $this->assertCount(2, $rows);
        $kpRow = $rows->first(fn ($r) => $r['finalization']->mahasiswa_ta_id === $kp->id);
        $this->assertNotNull($kpRow);
        $this->assertSame(['full_file'], $kpRow['items']);
    }

    // ---------------------------------------------------------------- revisi 1

    private function directStore(MahasiswaTa $ta, User $user, array $payload, array $files = [])
    {
        $this->actingAs($user);
        $request = Request::create(
            route('finalization.store', $ta),
            'POST',
            $payload,
            [],
            $files,
            ['HTTP_REFERER' => route('finalization.index', $ta)]
        );
        $request->setUserResolver(fn () => $user);
        $request->setLaravelSession(app('session.store'));

        return app(\App\Http\Controllers\FinalizationController::class)->store($request, $ta);
    }

    public function test_revisi_pasca_selesai_manual_tetap_terlihat_setelah_draft_dan_kirim(): void
    {
        Carbon::setTestNow('2026-03-01 08:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $mhs = $this->user('mahasiswa', 'Mhs Draft');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $p2->id], 'achievement', 'ta', 'aktif', $mhs);
        $ta->update([
            'selesai_at' => now(),
            'selesai_oleh_id' => $p1->id,
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN,
            'selesai_catatan' => 'Berkas fisik diterima.',
        ]);
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak lama',
            'abstrak_status' => 'approved',
            'abstrak_first_approved_at' => now(),
            'abstrak_approved_by_id' => $p1->id,
        ]);

        $this->unlockViaHttp($p2, $f, 'abstrak', 'Perbaiki abstrak pasca selesai.')->assertSessionHas('success');
        $this->assertSame('sidang', $ta->fresh()->fase);
        $this->assertSame('rejected', $f->fresh()->abstrak_status);

        // Simpan revisi sebagai draf: status rejected hilang, tetapi tahap
        // penyelesaian tetap diakses berdasarkan riwayat revision_requested.
        $this->actingAs($mhs)->post(route('finalization.store', $ta), [
            'aksi' => 'draft',
            'abstrak' => 'Abstrak revisi draf',
        ])->assertRedirect()->assertSessionHas('success');
        $fresh = $f->fresh();
        $this->assertSame('draft', $fresh->abstrak_status);
        $this->assertSame('Abstrak revisi draf', $fresh->abstrak);
        $this->assertTrue($ta->fresh()->inCompletionStage());

        $html = $this->actingAs($mhs)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('data-next-step="completion"', $html);
        $this->assertStringContainsString(route('finalization.index', $ta), $html);
        $sidebar = Str::between($html, '<aside id="sidebar"', '</aside>');
        $this->assertStringContainsString('href="'.route('finalization.index', $ta).'"', $sidebar);
        $this->assertStringContainsString('Finalisasi Tugas Akhir', $sidebar);
        $this->actingAs($mhs)->get(route('finalization.index', $ta))->assertOk();

        $this->actingAs($mhs)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN),
            'abstrak' => 'Abstrak revisi final',
        ])->assertRedirect()->assertSessionHas('success');
        $fresh = $f->fresh();
        $this->assertSame('submitted', $fresh->abstrak_status);
        $this->assertTrue($ta->fresh()->inCompletionStage());

        $html = $this->actingAs($mhs)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('data-next-step="completion"', $html);
        $this->assertStringContainsString(route('finalization.index', $ta), $html);
        $sidebar = Str::between($html, '<aside id="sidebar"', '</aside>');
        $this->assertStringContainsString('href="'.route('finalization.index', $ta).'"', $sidebar);
        $this->assertStringContainsString('Finalisasi Tugas Akhir', $sidebar);
    }

    public function test_reject_biasa_pra_sidang_tidak_memicu_tahap_penyelesaian_atau_menu(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $mhs = $this->user('mahasiswa', 'Mhs Pra');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $p2->id], 'penyusunan_laporan', 'ta', 'aktif', $mhs);
        $f = $ta->finalization()->create(['abstrak' => 'Abstrak', 'abstrak_status' => 'submitted']);

        $this->actingAs($p1)
            ->post(route('finalization.reject', [$f, 'abstrak']), ['alasan' => 'Abstrak belum lengkap.'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('rejected', $f->fresh()->abstrak_status);
        $this->assertFalse($ta->fresh()->inCompletionStage());

        $html = $this->actingAs($mhs)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-next-step="completion"', $html);
        $sidebar = Str::between($html, '<aside id="sidebar"', '</aside>');
        $this->assertStringNotContainsString(route('finalization.index', $ta), $sidebar);
        $this->assertStringNotContainsString('Finalisasi Tugas Akhir', $sidebar);

        // Fase sidang tanpa bahan + reject biasa juga bukan tahap penyelesaian.
        $ta2 = $this->program(['pembimbing_1_id' => $p1->id], 'sidang', 'ta', 'aktif', $this->user('mahasiswa', 'Mhs Pra 2'));
        $g = $ta2->finalization()->create(['abstrak' => 'Abstrak', 'abstrak_status' => 'submitted']);
        $this->actingAs($p1)
            ->post(route('finalization.reject', [$g, 'abstrak']), ['alasan' => 'Abstrak belum lengkap.'])
            ->assertSessionHas('success');
        $this->assertFalse($ta2->fresh()->inCompletionStage());
    }

    public function test_fase_selesai_menolak_keputusan_submitted_dan_kirim_baru_tetap_boleh_lihat_dan_nilai(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $mhs = $this->user('mahasiswa', 'Mhs Final');
        $ta = $this->program(['pembimbing_1_id' => $p1->id, 'penguji_1_id' => $p2->id], 'achievement', 'ta', 'aktif', $mhs);
        $ta->update([
            'selesai_at' => now(),
            'selesai_oleh_id' => $p1->id,
            'selesai_cara' => MahasiswaTa::SELESAI_DITETAPKAN,
            'selesai_catatan' => 'Berkas fisik diterima.',
        ]);
        $oldPath = 'finalization/'.$ta->id.'/cover-lama.pdf';
        Storage::disk('local')->put($oldPath, 'pdf lama');
        $f = $ta->finalization()->create([
            'abstrak' => 'Abstrak',
            'abstrak_status' => 'submitted',
            'keyword' => 'lama',
            'keyword_status' => 'draft',
            'cover_path' => $oldPath,
            'cover_original_name' => 'cover-lama.pdf',
            'cover_status' => 'approved',
        ]);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $p1->id, 'status' => 'pending']);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'cover', 'pembimbing_id' => $p1->id, 'status' => 'approved']);

        $this->actingAs($p1)->post(route('finalization.approve', [$f, 'abstrak']))->assertSessionHasErrors('item');
        $this->actingAs($p1)
            ->post(route('finalization.reject', [$f, 'abstrak']), ['alasan' => 'Alasan penolakan cukup panjang.'])
            ->assertSessionHasErrors('item');
        $this->actingAs($p1)->post(route('finalization.approve-all', $f))->assertRedirect()->assertSessionHas('success');

        $fresh = $f->fresh();
        $this->assertSame('submitted', $fresh->abstrak_status);
        $this->assertSame(0, FinalizationDecision::where('finalization_id', $f->id)->count());
        $this->assertSame([], $fresh->itemsAwaiting($p1));

        // KIRIM baru ditolak sebelum write; berkas lama tetap, tidak ada berkas baru.
        $this->actingAs($mhs)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN),
            'keyword' => 'kata kunci baru',
            'cover' => $this->pdf('cover-baru.pdf'),
        ])->assertSessionHasErrors('aksi');
        $fresh = $f->fresh();
        $this->assertSame('lama', $fresh->keyword);
        $this->assertSame('draft', $fresh->keyword_status);
        $this->assertSame($oldPath, $fresh->cover_path);
        $this->assertSame('approved', $fresh->cover_status);
        $this->assertSame([$oldPath], Storage::disk('local')->allFiles());

        // Lihat dan nilai tetap seperti semula.
        $this->actingAs($mhs)->get(route('finalization.index', $ta))->assertOk();
        $this->actingAs($p1)->post(route('finalization.nilai', $f), ['nilai' => 91])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('91', (string) $f->fresh()->nilai);
    }

    public function test_user_bukan_dosen_tidak_dapat_bertindak_sebagai_reviewer_atau_pembimbing(): void
    {
        $palsu = $this->user('mahasiswa', 'Bukan Dosen');
        $mhs = $this->user('mahasiswa', 'Mhs Lain');
        $ta = $this->program(['pembimbing_1_id' => $palsu->id], 'sidang', 'ta', 'aktif', $mhs);
        $f = $ta->finalization()->create(['abstrak' => 'Abstrak', 'abstrak_status' => 'submitted']);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'abstrak', 'pembimbing_id' => $palsu->id, 'status' => 'pending']);

        $this->actingAs($palsu)->post(route('finalization.approve', [$f, 'abstrak']))->assertForbidden();
        $this->actingAs($palsu)
            ->post(route('finalization.reject', [$f, 'abstrak']), ['alasan' => 'Alasan cukup panjang.'])
            ->assertForbidden();
        $this->actingAs($palsu)->post(route('finalization.nilai', $f), ['nilai' => 90])->assertForbidden();

        $this->assertSame('submitted', $f->fresh()->abstrak_status);
        $this->assertNull($f->fresh()->nilai);
    }

    public function test_store_stale_paralel_tidak_mereset_status_dan_tidak_mengirim_notifikasi_ganda(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $mhs = $this->user('mahasiswa', 'Mhs Stale');
        $ta = $this->program(['pembimbing_1_id' => $p1->id], 'sidang', 'ta', 'aktif', $mhs);
        $f = $ta->finalization()->create(['abstrak' => 'Isi awal', 'abstrak_status' => 'draft']);
        $staleTa = MahasiswaTa::with('finalization')->findOrFail($ta->id);
        $this->assertSame('draft', $staleTa->finalization->abstrak_status);

        // Kiriman pertama selesai lebih dulu.
        $this->submit($ta, ['abstrak' => 'Isi final']);
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);

        // POST paralel dengan model TA/F lama (draft) mencoba menyimpan draf.
        $this->directStore($staleTa, $mhs, ['aksi' => 'draft', 'abstrak' => 'Timpa dari stale']);

        $fresh = $f->fresh();
        $this->assertSame('submitted', $fresh->abstrak_status);
        $this->assertSame('Isi final', $fresh->abstrak);
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);

        // Disetujui; POST kirim stale tidak boleh mengubah approval atau notifikasi.
        $this->actingAs($p1)->post(route('finalization.approve', [$f, 'abstrak']))->assertSessionHas('success');
        $this->assertSame('approved', $f->fresh()->abstrak_status);

        $threw = false;
        try {
            $this->directStore($staleTa, $mhs, ['aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN), 'abstrak' => 'Kirim ulang stale']);
        } catch (ValidationException $e) {
            $threw = true;
            $this->assertArrayHasKey('aksi', $e->errors());
        }
        $this->assertTrue($threw, 'kirim stale harus gagal validasi');
        $fresh = $f->fresh();
        $this->assertSame('approved', $fresh->abstrak_status);
        $this->assertSame('Isi final', $fresh->abstrak);
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
    }

    public function test_store_gagal_menyimpan_mempertahankan_berkas_lama_dan_tidak_menyisakan_berkas_baru(): void
    {
        $p1 = $this->user('dosen', 'P1');
        $mhs = $this->user('mahasiswa', 'Mhs Gagal');
        $ta = $this->program(['pembimbing_1_id' => $p1->id], 'sidang', 'ta', 'aktif', $mhs);
        $oldPath = 'finalization/'.$ta->id.'/cover-lama.pdf';
        Storage::disk('local')->put($oldPath, 'pdf lama');
        $f = $ta->finalization()->create([
            'cover_path' => $oldPath,
            'cover_original_name' => 'cover-lama.pdf',
            'cover_status' => 'draft',
        ]);

        $event = 'eloquent.updating: '.ThesisFinalization::class;
        $shouldFail = true;
        Event::listen($event, function ($model) use (&$shouldFail, $f) {
            if ($shouldFail && (int) $model->id === (int) $f->id) {
                $shouldFail = false;
                throw new \RuntimeException('simulasi gagal simpan');
            }
        });

        try {
            $threw = false;
            try {
                $this->directStore($ta, $mhs, ['aksi' => 'draft'], ['cover' => $this->pdf('cover-baru.pdf')]);
            } catch (\RuntimeException $e) {
                $threw = true;
            }
            $this->assertTrue($threw, 'penyimpanan harus gagal');
        } finally {
            Event::forget($event);
        }

        $fresh = $f->fresh();
        $this->assertSame($oldPath, $fresh->cover_path);
        $this->assertSame('cover-lama.pdf', $fresh->cover_original_name);
        Storage::disk('local')->assertExists($oldPath);
        $this->assertSame([$oldPath], Storage::disk('local')->allFiles());
    }
}
