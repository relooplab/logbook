<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\ReviewDraft;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/**
 * HOM-174 draf-1: 409 karena draft_version tidak cocok harus membawa
 * keadaan draf terbaru (milik user itu pada siklus aktif) + reason,
 * sedangkan 409 lain tidak.
 */
class ReviewDraftConflictTest extends AuditSmokeTest
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ta->update([
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'status_ta' => 'aktif',
        ]);
    }

    private function makeEntry(string $topik = 'Konflik draf QA'): LogbookEntry
    {
        $maxSesi = (int) LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->max('sesi_ke');

        return LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $maxSesi + 1,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Data sintetis tes konflik draf.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'review_cycle' => 1,
            'review_state_version' => 1,
            'content_version' => 1,
            'file_version' => 1,
            'review_token' => 'token-awal',
        ]);
    }

    private function storeDraft(LogbookEntry $entry, array $payload, $user = null)
    {
        return $this->actingAs($user ?? $this->dosen)->postJson(route('review-drafts.store'), array_merge([
            'logbook_entry_id' => $entry->id,
        ], $payload));
    }

    public function test_store_version_conflict_includes_latest_draft_and_reason(): void
    {
        $entry = $this->makeEntry();

        $first = $this->storeDraft($entry, [
            'feedback_dosen' => 'Draf awal dosen satu.',
            'archive_reason' => 'Alasan awal.',
            'draft_version' => 0,
        ])->assertOk();
        $this->assertSame(1, (int) $first->json('draft_version'));

        $second = $this->storeDraft($entry, [
            'feedback_dosen' => 'Draf terbaru dari tab lain.',
            'archive_reason' => 'Alasan tab lain.',
            'draft_version' => 1,
        ])->assertOk();
        $this->assertSame(2, (int) $second->json('draft_version'));

        $conflict = $this->storeDraft($entry, [
            'feedback_dosen' => 'Teks lokal basi yang tidak boleh menimpa.',
            'archive_reason' => 'Alasan lokal basi.',
            'draft_version' => 1,
        ])->assertStatus(409);

        $conflict->assertJson([
            'ok' => false,
            'conflict' => true,
            'reason' => 'draft_version',
            'draft_version' => 2,
            'draft' => [
                'exists' => true,
                'feedback_dosen' => 'Draf terbaru dari tab lain.',
                'archive_reason' => 'Alasan tab lain.',
            ],
        ]);
        $this->assertSame('Draf terbaru dari tab lain.', ReviewDraft::where('logbook_entry_id', $entry->id)
            ->where('user_id', $this->dosen->id)->value('feedback_dosen'));
    }

    public function test_destroy_version_conflict_includes_latest_draft_and_reason(): void
    {
        $entry = $this->makeEntry('Konflik buang draf');
        $this->storeDraft($entry, [
            'feedback_dosen' => 'Draf v1.',
            'archive_reason' => 'Alasan v1.',
            'draft_version' => 0,
        ])->assertOk();
        $this->storeDraft($entry, [
            'feedback_dosen' => 'Draf v2 milik tab lain.',
            'archive_reason' => 'Alasan v2.',
            'draft_version' => 1,
        ])->assertOk();

        $conflict = $this->actingAs($this->dosen)->deleteJson(route('review-drafts.destroy', $entry->id), [
            'draft_version' => 1,
            'review_cycle' => 1,
        ])->assertStatus(409);

        $conflict->assertJson([
            'ok' => false,
            'conflict' => true,
            'reason' => 'draft_version',
            'draft_version' => 2,
            'draft' => [
                'exists' => true,
                'feedback_dosen' => 'Draf v2 milik tab lain.',
                'archive_reason' => 'Alasan v2.',
            ],
        ]);
        $this->assertDatabaseHas('review_drafts', [
            'logbook_entry_id' => $entry->id,
            'user_id' => $this->dosen->id,
            'feedback_dosen' => 'Draf v2 milik tab lain.',
        ]);
    }

    public function test_version_conflict_reports_discarded_draft_and_zero_version(): void
    {
        $entry = $this->makeEntry('Konflik draf dibuang');

        // Tanpa draf/versi: draft_version 0 tetap harus terkirim.
        $zero = $this->storeDraft($entry, [
            'feedback_dosen' => 'Coba versi 1 padahal belum ada.',
            'draft_version' => 1,
        ])->assertStatus(409);
        $zeroData = $zero->json();
        $this->assertArrayHasKey('draft_version', $zeroData);
        $this->assertSame(0, $zeroData['draft_version']);
        $this->assertSame('draft_version', $zeroData['reason'] ?? null);
        $this->assertSame([
            'exists' => false,
            'feedback_dosen' => null,
            'archive_reason' => null,
        ], $zeroData['draft'] ?? null);

        $this->storeDraft($entry, [
            'feedback_dosen' => 'Akan dibuang.',
            'archive_reason' => 'Alasan dibuang.',
            'draft_version' => 0,
        ])->assertOk();

        $staleDelete = $this->actingAs($this->dosen)->deleteJson(route('review-drafts.destroy', $entry->id), [
            'draft_version' => 0,
            'review_cycle' => 1,
        ])->assertStatus(409);
        $staleDelete->assertJson([
            'reason' => 'draft_version',
            'draft_version' => 1,
            'draft' => [
                'exists' => true,
                'feedback_dosen' => 'Akan dibuang.',
                'archive_reason' => 'Alasan dibuang.',
            ],
        ]);

        $this->actingAs($this->dosen)->deleteJson(route('review-drafts.destroy', $entry->id), [
            'draft_version' => 1,
            'review_cycle' => 1,
        ])->assertOk();

        // Draf sudah dibuang tab lain: 409 versi melaporkan exists:false.
        $gone = $this->storeDraft($entry, [
            'feedback_dosen' => 'Teks lokal setelah draf dibuang.',
            'draft_version' => 1,
        ])->assertStatus(409);
        $gone->assertJson([
            'reason' => 'draft_version',
            'draft_version' => 2,
            'draft' => [
                'exists' => false,
            ],
        ]);
        $goneData = $gone->json();
        $this->assertNull($goneData['draft']['feedback_dosen'] ?? null);
        $this->assertNull($goneData['draft']['archive_reason'] ?? null);
    }

    public function test_other_409_responses_do_not_include_draft_or_reason(): void
    {
        $entry = $this->makeEntry('Konflik non-versi');

        // Token basi (store).
        $tokenStore = $this->storeDraft($entry, [
            'feedback_dosen' => 'Token basi.',
            'draft_version' => 1,
            'review_token' => 'token-salah',
        ])->assertStatus(409);
        $tokenStoreData = $tokenStore->json();
        $this->assertArrayNotHasKey('draft', $tokenStoreData);
        $this->assertArrayNotHasKey('reason', $tokenStoreData);

        // Siklus salah (store).
        $cycleStore = $this->storeDraft($entry, [
            'feedback_dosen' => 'Siklus salah.',
            'draft_version' => 1,
            'review_cycle' => 2,
        ])->assertStatus(409);
        $cycleStoreData = $cycleStore->json();
        $this->assertArrayNotHasKey('draft', $cycleStoreData);
        $this->assertArrayNotHasKey('reason', $cycleStoreData);

        // Token basi (destroy).
        $tokenDestroy = $this->actingAs($this->dosen)->deleteJson(route('review-drafts.destroy', $entry->id), [
            'draft_version' => 1,
            'review_cycle' => 1,
            'review_token' => 'token-salah',
        ])->assertStatus(409);
        $tokenDestroyData = $tokenDestroy->json();
        $this->assertArrayNotHasKey('draft', $tokenDestroyData);
        $this->assertArrayNotHasKey('reason', $tokenDestroyData);

        // Entri sudah diputuskan.
        $decided = $this->makeEntry('Sudah diputuskan');
        $decided->update(['status' => LogbookEntry::STATUS_APPROVED]);
        $decidedRes = $this->storeDraft($decided, [
            'feedback_dosen' => 'Terlambat.',
            'draft_version' => 1,
        ])->assertStatus(409);
        $decidedData = $decidedRes->json();
        $this->assertArrayNotHasKey('draft', $decidedData);
        $this->assertArrayNotHasKey('reason', $decidedData);
    }

    public function test_other_lecturer_never_receives_this_lecturers_draft(): void
    {
        $entry = $this->makeEntry('Isolasi draf dosen');
        $secret = 'Rahasia dosen satu tidak boleh bocor.';
        $archiveSecret = 'Arsip rahasia dosen satu.';

        $this->storeDraft($entry, [
            'feedback_dosen' => $secret,
            'archive_reason' => $archiveSecret,
            'draft_version' => 0,
        ])->assertOk();

        // Dosen 2 belum punya draf: 409 versi miliknya sendiri (exists false), tanpa teks dosen 1.
        $otherNoDraft = $this->storeDraft($entry, [
            'feedback_dosen' => 'Teks dosen dua.',
            'draft_version' => 1,
        ], $this->dosen2)->assertStatus(409);
        $otherNoDraft->assertJson([
            'reason' => 'draft_version',
            'draft_version' => 0,
            'draft' => ['exists' => false],
        ]);
        $this->assertStringNotContainsString($secret, $otherNoDraft->getContent());
        $this->assertStringNotContainsString($archiveSecret, $otherNoDraft->getContent());

        // Dosen 2 punya draf sendiri: 409 hanya memuat teks dosen 2.
        $this->storeDraft($entry, [
            'feedback_dosen' => 'Draf milik dosen dua.',
            'archive_reason' => 'Arsip dosen dua.',
            'draft_version' => 0,
        ], $this->dosen2)->assertOk();

        $otherOwn = $this->storeDraft($entry, [
            'feedback_dosen' => 'Basi dosen dua.',
            'draft_version' => 0,
        ], $this->dosen2)->assertStatus(409);
        $otherOwn->assertJson([
            'reason' => 'draft_version',
            'draft_version' => 1,
            'draft' => [
                'exists' => true,
                'feedback_dosen' => 'Draf milik dosen dua.',
                'archive_reason' => 'Arsip dosen dua.',
            ],
        ]);
        $this->assertStringNotContainsString($secret, $otherOwn->getContent());
        $this->assertStringNotContainsString($archiveSecret, $otherOwn->getContent());

        // Dosen 2 destroy basi juga tidak membawa teks dosen 1.
        $otherDestroy = $this->actingAs($this->dosen2)
            ->deleteJson(route('review-drafts.destroy', $entry->id), [
                'draft_version' => 0,
                'review_cycle' => 1,
            ])->assertStatus(409);
        $this->assertStringNotContainsString($secret, $otherDestroy->getContent());
        $otherDestroy->assertJson([
            'reason' => 'draft_version',
            'draft' => [
                'exists' => true,
                'feedback_dosen' => 'Draf milik dosen dua.',
            ],
        ]);

        // Draf dosen 1 tetap utuh.
        $this->assertSame($secret, ReviewDraft::where('logbook_entry_id', $entry->id)
            ->where('user_id', $this->dosen->id)->value('feedback_dosen'));
    }
}
