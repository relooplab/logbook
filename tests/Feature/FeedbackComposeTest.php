<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\PdfComment;
use App\Models\ReviewDraft;
use App\Policies\LogbookEntryPolicy;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/**
 * HOM-174 feedback-1: memilih sumber umpan balik (catatan dosen selesai/belum,
 * tanggapan dosen pada catatan mahasiswa) lalu menambahkannya ke draf tanpa
 * menimpa teks manual, tanpa mengubah status/keputusan, dan tetap menjaga izin.
 */
class FeedbackComposeTest extends AuditSmokeTest
{
    use DatabaseTransactions;

    private function makeEntry(string $status = LogbookEntry::STATUS_SUBMITTED, array $extra = []): LogbookEntry
    {
        return LogbookEntry::create(array_merge([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 30 + LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->count(),
            'topik' => 'Topik umpan balik',
            'progres_kendala' => 'Ringkasan umpan balik.',
            'status' => $status,
            'submitted_at' => $status === LogbookEntry::STATUS_SUBMITTED ? now() : null,
        ], $extra));
    }

    private function outsider(): \App\Models\User
    {
        $user = \App\Models\User::create([
            'name' => 'Dosen Luar Umpan Balik',
            'email' => 'dosen-luar-feedback-'.uniqid().'@test.com',
            'password' => bcrypt('password'),
        ]);
        $user->assignRole('dosen');

        return $user;
    }

    private function comment(LogbookEntry $entry, int $userId, string $text, array $extra = []): PdfComment
    {
        return $entry->comments()->create(array_merge([
            'user_id' => $userId,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 4,
            'comment' => $text,
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ], $extra));
    }

    public function test_sources_memuat_catatan_dosen_selesai_dan_belum_serta_tanggapan_dosen_pada_catatan_mahasiswa(): void
    {
        $entry = $this->makeEntry();
        $ownOpen = $this->comment($entry, $this->dosen->id, 'Perjelas metode.', [
            'page_number' => 2, 'resolution_status' => PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);
        $ownDone = $this->comment($entry, $this->dosen->id, 'Perbaiki tabel satuan.', [
            'page_number' => 3, 'resolution_status' => PdfComment::STATUS_RESOLVED, 'is_resolved' => true,
        ]);
        // Catatan mahasiswa + tanggapan dosen pada utas.
        $studentNote = $this->comment($entry, $this->mhs->id, 'Tabel hasil uji ada di halaman 4.', [
            'page_number' => 4, 'resolution_status' => PdfComment::STATUS_RESOLVED, 'is_resolved' => true,
        ]);
        $lecturerReply = $studentNote->replies()->create([
            'user_id' => $this->dosen->id, 'body' => 'Cantumkan sumber datanya.',
        ]);
        // Milik dosen lain dan balasan dosen lain tidak boleh masuk.
        $otherNote = $this->comment($entry, $this->dosen2->id, 'Catatan dosen lain.', ['page_number' => 5]);
        $otherNote->replies()->create(['user_id' => $this->dosen2->id, 'body' => 'Balasan dosen lain.']);
        // Balasan mahasiswa biasa bukan sumber umpan balik dosen.
        $ownOpen->replies()->create(['user_id' => $this->mhs->id, 'body' => 'Sudah saya perjelas.']);

        $res = $this->actingAs($this->dosen)->getJson(route('quick-review.feedback-sources', $entry))->assertOk();

        $ids = collect($res->json('sources'))->pluck('id')->all();
        $this->assertContains('comment:'.$ownOpen->id, $ids);
        $this->assertContains('comment:'.$ownDone->id, $ids);
        $this->assertContains('reply:'.$lecturerReply->id, $ids);
        $this->assertNotContains('comment:'.$otherNote->id, $ids);
        $this->assertNotContains('reply:'.$otherNote->replies()->first()->id, $ids);

        $done = collect($res->json('sources'))->firstWhere('id', 'comment:'.$ownDone->id);
        $this->assertSame('resolved', $done['status']);
        $this->assertSame('Ditinjau', $done['status_label']);
        $reply = collect($res->json('sources'))->firstWhere('id', 'reply:'.$lecturerReply->id);
        $this->assertSame('Cantumkan sumber datanya.', $reply['body']);
        $this->assertStringContainsString('Tabel hasil uji ada di halaman 4.', $reply['context']);
        $notes = collect($res->json('student_notes'));
        $this->assertTrue($notes->contains('id', $studentNote->id));
        $this->assertSame('Ditinjau', $notes->firstWhere('id', $studentNote->id)['status_label']);
        $this->assertTrue($notes->firstWhere('id', $studentNote->id)['can_reply']);
        $this->assertTrue($notes->firstWhere('id', $studentNote->id)['can_reopen']);
    }

    public function test_hanya_catatan_mahasiswa_tanpa_tanggapan_dosen_memberi_arahan_dan_tidak_otomatis_masukan(): void
    {
        $entry = $this->makeEntry();
        $studentNote = $this->comment($entry, $this->mhs->id, 'Saya sudah memperbaiki tabel.', [
            'resolution_status' => PdfComment::STATUS_RESOLVED, 'is_resolved' => true,
        ]);

        $res = $this->actingAs($this->dosen)->getJson(route('quick-review.feedback-sources', $entry))->assertOk();
        $this->assertSame([], $res->json('sources'));
        $this->assertSame(
            'Anda belum menulis catatan atau tanggapan. Tambahkan catatan pada PDF atau tanggapi catatan mahasiswa untuk menyusun umpan balik.',
            $res->json('guidance')
        );
        $notes = collect($res->json('student_notes'));
        $this->assertTrue($notes->contains('id', $studentNote->id));

        // Memilih catatan mahasiswa (ID apa pun) bukan sumber sah dan ditolak.
        $this->actingAs($this->dosen)->postJson(route('quick-review.feedback-draft', $entry), [
            'source_ids' => ['comment:'.$studentNote->id],
        ])->assertStatus(422)->assertJsonValidationErrors('source_ids');
        $this->assertNull(ReviewDraft::where('logbook_entry_id', $entry->id)->first());
    }

    public function test_validasi_server_menolak_id_palsu_asing_lintas_entri_dan_usang(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan sah saya.', ['page_number' => 2]);
        $otherEntry = $this->makeEntry();
        $crossEntry = $this->comment($otherEntry, $this->dosen->id, 'Catatan entri lain.');
        $otherLecturer = $this->comment($entry, $this->dosen2->id, 'Catatan dosen lain.');
        $stale = $this->comment($entry, $this->dosen->id, 'Catatan versi lama.', [
            'file_version' => 1,
        ]);
        $entry->update(['file_version' => 2]);

        foreach ([
            'palsu' => ['comment:999999'],
            'dosen lain' => ['comment:'.$otherLecturer->id],
            'lintas entri' => ['comment:'.$crossEntry->id],
            'usang' => ['comment:'.$stale->id],
        ] as $label => $ids) {
            $this->actingAs($this->dosen)->postJson(route('quick-review.feedback-draft', $entry), [
                'source_ids' => $ids,
            ])->assertStatus(422)->assertJsonValidationErrors('source_ids');
        }

        // Sumber sah tetap bisa, duplikat ID didedup menjadi satu baris.
        $this->actingAs($this->dosen)->postJson(route('quick-review.feedback-draft', $entry), [
            'source_ids' => ['comment:'.$own->id, 'comment:'.$own->id],
        ])->assertOk()->assertJsonPath('appended', '1. Catatan sah saya. | Hal. 2');

        // Mahasiswa dan dosen non-reviewer ditolak; tidak ada draf dibuat.
        $freshEntry = $this->makeEntry();
        $freshComment = $this->comment($freshEntry, $this->dosen->id, 'Catatan reviewer sah.');
        $this->actingAs($this->mhs)->getJson(route('quick-review.feedback-sources', $freshEntry))->assertForbidden();
        $this->actingAs($this->mhs)->postJson(route('quick-review.feedback-draft', $freshEntry), [
            'source_ids' => ['comment:'.$freshComment->id],
        ])->assertForbidden();
        $outsider = $this->outsider();
        $this->actingAs($outsider)->postJson(route('quick-review.feedback-draft', $freshEntry), [
            'source_ids' => ['comment:'.$freshComment->id],
        ])->assertForbidden();
        $this->actingAs($outsider)->getJson(route('quick-review.feedback-sources', $freshEntry))->assertForbidden();
        $this->assertNull(ReviewDraft::where('logbook_entry_id', $freshEntry->id)->first());
    }

    public function test_tambah_ke_draf_mempertahankan_teks_manual_dan_tanpa_keputusan_otomatis(): void
    {
        $entry = $this->makeEntry();
        $done = $this->comment($entry, $this->dosen->id, 'Perbaiki simpulan.', [
            'page_number' => 7, 'resolution_status' => PdfComment::STATUS_RESOLVED, 'is_resolved' => true,
        ]);
        $studentNote = $this->comment($entry, $this->mhs->id, 'Simpulan sudah diubah.', ['page_number' => 7]);
        $reply = $studentNote->replies()->create(['user_id' => $this->dosen->id, 'body' => 'Tunjukkan buktinya.']);

        ReviewDraft::create([
            'logbook_entry_id' => $entry->id,
            'user_id' => $this->dosen->id,
            'cycle' => 1,
            'version' => 3,
            'feedback_dosen' => "Tulisan manual saya.\n",
            'review_decision' => null,
            'archive_reason' => null,
        ]);

        $res = $this->actingAs($this->dosen)->postJson(route('quick-review.feedback-draft', $entry), [
            'source_ids' => ['reply:'.$reply->id, 'comment:'.$done->id],
        ])->assertOk();
        $this->assertSame(
            "Tulisan manual saya.\n\n1. Perbaiki simpulan. | Hal. 7\n2. Tanggapan Anda: Tunjukkan buktinya. | Hal. 7\n   → catatan mahasiswa: Simpulan sudah diubah.",
            $res->json('feedback_dosen')
        );
        $this->assertGreaterThan(3, $res->json('draft_version'));

        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->first();
        $this->assertStringStartsWith('Tulisan manual saya.', $draft->feedback_dosen);
        $this->assertNull($draft->review_decision);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $entry->fresh()->status);
        $this->assertNull($entry->fresh()->reviewed_at);
    }

    public function test_kontrak_lama_build_feedback_tetap_jalan_dan_menyertakan_catatan_selesai(): void
    {
        $entry = $this->makeEntry();
        $open = $this->comment($entry, $this->dosen->id, 'Catatan terbuka.', ['page_number' => 2]);
        $done = $this->comment($entry, $this->dosen->id, 'Catatan selesai.', [
            'page_number' => 3, 'resolution_status' => PdfComment::STATUS_RESOLVED, 'is_resolved' => true,
        ]);
        $this->comment($entry, $this->mhs->id, 'Catatan mahasiswa saja.', ['page_number' => 4]);

        $this->actingAs($this->dosen)->postJson(route('quick-review.build-feedback', $entry))
            ->assertOk()
            ->assertJsonPath('feedback', "1. Catatan terbuka. | Hal. 2\n2. Catatan selesai. | Hal. 3");

        $this->actingAs($this->mhs)->postJson(route('quick-review.build-feedback', $entry))->assertForbidden();
        $this->actingAs($this->outsider())->postJson(route('quick-review.build-feedback', $entry))->assertForbidden();
    }

    public function test_tautan_pemilih_dari_presenter_dan_viewer(): void
    {
        $entry = $this->makeEntry();
        $this->actingAs($this->dosen)->get(route('logbook.show', $entry))->assertOk()
            ->assertSee('feedbackSources', false)
            ->assertSee('feedbackDraft', false)
            ->assertSee('feedback-sources', false)
            ->assertSee('feedback-draft', false)
            ->assertSee('Ruang Kerja Peninjauan', false)
            ->assertDontSee('Keputusan Review', false);

        $this->actingAs($this->dosen)->get(route('logbook.pdf-viewer', ['logbook' => $entry]))->assertOk()
            ->assertSee('feedbackSourcesUrl', false)
            ->assertSee('feedbackDraftUrl', false)
            ->assertDontSee('Jadikan Umpan Balik', false);
    }

    public function test_can_reply_dan_can_reopen_memeriksa_hak_reviewer_per_entri_rantai_multilevel(): void
    {
        $reviewer = \App\Models\User::create([
            'name' => 'Dosen Cucu Rantai',
            'email' => 'dosen-cucu-rantai-'.uniqid().'@test.com',
            'password' => bcrypt('password'),
        ]);
        $reviewer->assignRole('dosen');

        // Rantai: akar (dosen1) -> anak (dosen1) -> cucu (reviewer).
        // Reviewer hanya reviewer cucu & anak (via dosen_id cucu), bukan akar.
        $root = $this->makeEntry(LogbookEntry::STATUS_SUBMITTED, [
            'topik' => 'Akar rantai umpan balik', 'dosen_id' => $this->dosen->id,
        ]);
        $child = $this->makeEntry(LogbookEntry::STATUS_SUBMITTED, [
            'topik' => 'Anak rantai umpan balik',
            'parent_entry_id' => $root->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'dosen_id' => $this->dosen->id,
        ]);
        $grandchild = $this->makeEntry(LogbookEntry::STATUS_SUBMITTED, [
            'topik' => 'Cucu rantai umpan balik',
            'parent_entry_id' => $child->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'dosen_id' => $reviewer->id,
        ]);

        $rootNote = $this->comment($root, $this->mhs->id, 'Catatan mahasiswa di akar rantai.', [
            'page_number' => 2, 'resolution_status' => PdfComment::STATUS_RESOLVED, 'is_resolved' => true,
        ]);
        $childNote = $this->comment($child, $this->mhs->id, 'Catatan mahasiswa di anak rantai.', [
            'page_number' => 3, 'resolution_status' => PdfComment::STATUS_RESOLVED, 'is_resolved' => true,
        ]);

        $policy = app(LogbookEntryPolicy::class);
        $this->assertTrue($policy->isReviewer($reviewer, $grandchild));
        $this->assertTrue($policy->isReviewer($reviewer, $child));
        $this->assertFalse($policy->isReviewer($reviewer, $root));

        $res = $this->actingAs($reviewer)->getJson(route('quick-review.feedback-sources', $grandchild))->assertOk();
        $notes = collect($res->json('student_notes'));
        $rootRow = $notes->firstWhere('id', $rootNote->id);
        $childRow = $notes->firstWhere('id', $childNote->id);
        $this->assertNotNull($rootRow);
        $this->assertNotNull($childRow);
        $this->assertFalse($rootRow['can_reply']);
        $this->assertFalse($rootRow['can_reopen']);
        $this->assertTrue($childRow['can_reply']);
        $this->assertTrue($childRow['can_reopen']);

        // Endpoint memang menolak aksi pada catatan leluhur dan menerima pada anak.
        $this->actingAs($reviewer)->postJson(route('pdf-comments.reply', $rootNote), [
            'reply' => 'Balasan tidak sah di akar.',
        ])->assertForbidden();
        $this->actingAs($reviewer)->postJson(route('pdf-comments.reply', $childNote), [
            'reply' => 'Balasan sah di anak rantai.',
        ])->assertOk();
    }
}
