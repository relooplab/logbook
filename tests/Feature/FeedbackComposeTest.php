<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\PdfComment;
use App\Models\ReviewDraft;
use App\Models\ReviewDraftOperation;
use App\Policies\LogbookEntryPolicy;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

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
        // Penerima revisi hanya bisa dipilih dari dosen program (di sini penguji).
        $this->ta->update(['penguji_1_id' => $reviewer->id]);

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

    public function test_operation_id_replay_tidak_menggandakan_dan_versi_tetap(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan idempoten satu.', ['page_number' => 2]);
        $own2 = $this->comment($entry, $this->dosen->id, 'Catatan idempoten dua.', ['page_number' => 3]);
        $url = route('quick-review.feedback-draft', $entry);

        $first = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-replay-1',
            'source_ids' => ['comment:'.$own2->id, 'comment:'.$own->id, 'comment:'.$own2->id],
        ])->assertOk()
            ->assertJsonPath('reused', false)
            ->assertJsonPath('draft_version', 1);
        $appended = $first->json('appended');
        $this->assertSame(
            "1. Catatan idempoten satu. | Hal. 2\n2. Catatan idempoten dua. | Hal. 3",
            $appended
        );
        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();
        $this->assertSame($appended, $draft->feedback_dosen);
        $this->assertSame(1, \App\Models\ReviewDraftOperation::where('user_id', $this->dosen->id)->count());

        // Majukan updated_at agar penulisan ulang saat replay pasti terlihat.
        \Illuminate\Support\Facades\DB::table('review_drafts')->where('id', $draft->id)
            ->update(['updated_at' => '2026-01-01 00:00:00']);
        $beforeUpdated = $draft->fresh()->updated_at->toDateTimeString();
        $this->assertSame('2026-01-01 00:00:00', $beforeUpdated);

        $replay = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-replay-1',
            'source_ids' => ['comment:'.$own->id, 'comment:'.$own2->id],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('reused', true)
            ->assertJsonPath('block_present', true)
            ->assertJsonPath('appended', $appended)
            ->assertJsonPath('feedback_dosen', $appended)
            ->assertJsonPath('draft_version', 1)
            ->assertJsonPath('review_cycle', 1);

        $this->assertSame(1, ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->count());
        $fresh = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();
        $this->assertSame($appended, $fresh->feedback_dosen);
        $this->assertSame(1, $fresh->version);
        $this->assertSame('2026-01-01 00:00:00', $fresh->updated_at->toDateTimeString());
        $this->assertSame(1, \App\Models\ReviewDraftVersion::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->value('version'));
        $this->assertSame(1, \App\Models\ReviewDraftOperation::where('user_id', $this->dosen->id)->count());
        $this->assertSame($appended, \App\Models\ReviewDraftOperation::where('user_id', $this->dosen->id)->first()->appended);
        $this->assertArrayHasKey('saved_at', $replay->json());
    }

    public function test_block_present_per_baris_tidak_tertipu_substring_dan_menoleransi_penomoran_ulang(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan A.', ['page_number' => 2]);
        $url = route('quick-review.feedback-draft', $entry);
        $first = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-line-match',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()->assertJsonPath('reused', false);
        $this->assertSame('1. Catatan A. | Hal. 2', $first->json('appended'));
        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();

        // "11. Catatan A. | Hal. 20" dulu lolos karena substring; per baris harus false.
        $draft->update(['feedback_dosen' => '11. Catatan A. | Hal. 20']);
        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-line-match',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()->assertJsonPath('reused', true)->assertJsonPath('block_present', false);

        // Penomoran ulang, indentasi, spasi beruntun, dan NBSP tetap cocok.
        $draft->update(['feedback_dosen' => "  7.  Catatan\u{00A0}A.   |  Hal. 2  "]);
        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-line-match',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()->assertJsonPath('reused', true)->assertJsonPath('block_present', true);
    }

    public function test_block_present_menolak_baris_blok_yang_disunting(): void
    {
        $entry = $this->makeEntry();
        $a = $this->comment($entry, $this->dosen->id, 'Catatan satu.', ['page_number' => 2]);
        $b = $this->comment($entry, $this->dosen->id, 'Catatan dua.', ['page_number' => 3]);
        $url = route('quick-review.feedback-draft', $entry);
        $first = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-line-edit',
            'source_ids' => ['comment:'.$a->id, 'comment:'.$b->id],
        ])->assertOk()->assertJsonPath('reused', false);
        $this->assertSame("1. Catatan satu. | Hal. 2\n2. Catatan dua. | Hal. 3", $first->json('appended'));
        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();

        $draft->update(['feedback_dosen' => "Catatan pembuka.\n\n1. Catatan satu. | Hal. 2\n2. Catatan dua diubah. | Hal. 3"]);
        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-line-edit',
            'source_ids' => ['comment:'.$a->id, 'comment:'.$b->id],
        ])->assertOk()->assertJsonPath('reused', true)->assertJsonPath('block_present', false);

        $draft->update(['feedback_dosen' => "Catatan pembuka.\n\n1. Catatan satu. | Hal. 2\n2. Catatan dua. | Hal. 3\n\nCatatan penutup."]);
        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-line-edit',
            'source_ids' => ['comment:'.$a->id, 'comment:'.$b->id],
        ])->assertOk()->assertJsonPath('reused', true)->assertJsonPath('block_present', true);
    }

    public function test_operation_id_replay_setelah_draf_disunting_mengembalikan_draf_saat_ini(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan awal.', ['page_number' => 2]);
        $url = route('quick-review.feedback-draft', $entry);
        $first = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-edit-1',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()->assertJsonPath('reused', false);
        $appended = $first->json('appended');

        $edited = "Suntingan manual baru setelah replay.";
        $this->actingAs($this->dosen)->postJson(route('review-drafts.store'), [
            'logbook_entry_id' => $entry->id,
            'feedback_dosen' => $edited,
            'draft_version' => 1,
        ])->assertOk()->assertJsonPath('draft_version', 2);

        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-edit-1',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()
            ->assertJsonPath('reused', true)
            ->assertJsonPath('block_present', false)
            ->assertJsonPath('appended', $appended)
            ->assertJsonPath('feedback_dosen', $edited)
            ->assertJsonPath('draft_version', 2);

        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();
        $this->assertSame($edited, $draft->feedback_dosen);
        $this->assertSame(2, $draft->version);
        $this->assertSame(2, \App\Models\ReviewDraftVersion::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->value('version'));
    }

    public function test_operation_id_block_present_true_dengan_teks_tambahan_di_sekitar_blok(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan di sekitar blok.', ['page_number' => 2]);
        $url = route('quick-review.feedback-draft', $entry);
        $first = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-extra-block',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()->assertJsonPath('reused', false);
        $appended = $first->json('appended');

        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();
        $crlfBlock = str_replace("\n", "\r\n", $appended);
        $currentText = "Catatan pembuka.\r\n\r\n".$crlfBlock."   \r\n\r\nCatatan penutup.  ";
        $draft->update(['feedback_dosen' => $currentText]);
        DB::table('review_drafts')->where('id', $draft->id)->update(['updated_at' => '2026-01-02 00:00:00']);

        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-extra-block',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()
            ->assertJsonPath('reused', true)
            ->assertJsonPath('block_present', true)
            ->assertJsonPath('feedback_dosen', $currentText)
            ->assertJsonPath('draft_version', 1);

        $fresh = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();
        $this->assertSame($currentText, $fresh->feedback_dosen);
        $this->assertSame('2026-01-02 00:00:00', $fresh->updated_at->toDateTimeString());
        $this->assertSame(1, $fresh->version);
    }

    public function test_operation_id_replay_setelah_draf_dibuang_tidak_menghidupkan_lagi(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan sebelum buang.', ['page_number' => 2]);
        $url = route('quick-review.feedback-draft', $entry);
        $first = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-drop-1',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk();
        $appended = $first->json('appended');

        $this->actingAs($this->dosen)->deleteJson(route('review-drafts.destroy', $entry), [
            'draft_version' => 1,
        ])->assertOk()->assertJsonPath('draft_version', 2);
        $this->assertNull(ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->first());

        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-drop-1',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()
            ->assertJsonPath('reused', true)
            ->assertJsonPath('block_present', false)
            ->assertJsonPath('appended', $appended)
            ->assertJsonPath('feedback_dosen', '')
            ->assertJsonPath('draft_version', 2);

        $this->assertNull(ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->first());
        $this->assertSame(2, \App\Models\ReviewDraftVersion::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->value('version'));
        $this->assertSame($appended, \App\Models\ReviewDraftOperation::where('user_id', $this->dosen->id)->where('operation_id', 'op-drop-1')->value('appended'));
    }

    public function test_operation_id_replay_tetap_berhasil_setelah_sumber_dihapus(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan akan dihapus.', ['page_number' => 2]);
        $url = route('quick-review.feedback-draft', $entry);
        $first = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-deleted-source',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk();
        $appended = $first->json('appended');
        $own->delete();

        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-deleted-source',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()
            ->assertJsonPath('reused', true)
            ->assertJsonPath('appended', $appended)
            ->assertJsonPath('feedback_dosen', $appended)
            ->assertJsonPath('draft_version', 1);

        $this->assertSame(1, ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->count());
        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();
        $this->assertSame($appended, $draft->feedback_dosen);
        $this->assertSame(1, $draft->version);
    }

    public function test_operation_id_sama_isi_beda_409_tanpa_perubahan(): void
    {
        $entry = $this->makeEntry();
        $a = $this->comment($entry, $this->dosen->id, 'Catatan A.', ['page_number' => 2]);
        $b = $this->comment($entry, $this->dosen->id, 'Catatan B.', ['page_number' => 3]);
        $url = route('quick-review.feedback-draft', $entry);
        $first = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-conflict-1',
            'source_ids' => ['comment:'.$a->id],
        ])->assertOk();
        $appended = $first->json('appended');
        $operation = \App\Models\ReviewDraftOperation::where('user_id', $this->dosen->id)->where('operation_id', 'op-conflict-1')->firstOrFail();

        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-conflict-1',
            'source_ids' => ['comment:'.$b->id],
        ])->assertStatus(409)->assertJsonPath('ok', false)->assertJsonPath('conflict', true);

        $this->assertSame(1, ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->count());
        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();
        $this->assertSame($appended, $draft->feedback_dosen);
        $this->assertSame(1, $draft->version);
        $operation->refresh();
        $this->assertSame($appended, $operation->appended);
        $this->assertSame(1, \App\Models\ReviewDraftOperation::where('user_id', $this->dosen->id)->count());
    }

    public function test_operation_id_milik_dosen_lain_tidak_bocor_dan_tidak_bentrok(): void
    {
        $entry = $this->makeEntry();
        $mine = $this->comment($entry, $this->dosen->id, 'Catatan milik dosen satu.', ['page_number' => 2]);
        $theirs = $this->comment($entry, $this->dosen2->id, 'Catatan milik dosen dua.', ['page_number' => 3]);
        $url = route('quick-review.feedback-draft', $entry);

        $first = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-shared-id',
            'source_ids' => ['comment:'.$mine->id],
        ])->assertOk()->assertJsonPath('reused', false);
        $myAppended = $first->json('appended');

        $theirsFirst = $this->actingAs($this->dosen2)->postJson($url, [
            'operation_id' => 'op-shared-id',
            'source_ids' => ['comment:'.$theirs->id],
        ])->assertOk()->assertJsonPath('reused', false);
        $theirAppended = $theirsFirst->json('appended');
        $this->assertNotSame($myAppended, $theirAppended);
        $this->assertStringContainsString('Catatan milik dosen dua.', $theirAppended);
        $this->assertStringNotContainsString('Catatan milik dosen satu.', $theirAppended);

        $this->actingAs($this->dosen2)->postJson($url, [
            'operation_id' => 'op-shared-id',
            'source_ids' => ['comment:'.$theirs->id],
        ])->assertOk()
            ->assertJsonPath('reused', true)
            ->assertJsonPath('appended', $theirAppended)
            ->assertJsonPath('feedback_dosen', $theirAppended);

        $myDraft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();
        $theirDraft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen2->id)->firstOrFail();
        $this->assertSame($myAppended, $myDraft->feedback_dosen);
        $this->assertSame($theirAppended, $theirDraft->feedback_dosen);
        $this->assertSame(1, $myDraft->version);
        $this->assertSame(1, $theirDraft->version);
        $this->assertSame(2, \App\Models\ReviewDraftOperation::where('operation_id', 'op-shared-id')->count());
    }

    public function test_operation_id_baru_dengan_sumber_sama_menambah_blok_kedua(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan sengaja dua kali.', ['page_number' => 2]);
        $url = route('quick-review.feedback-draft', $entry);

        $first = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-new-1',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()->assertJsonPath('reused', false);
        $block = $first->json('appended');
        $second = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-new-2',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()->assertJsonPath('reused', false)->assertJsonPath('draft_version', 2);

        $this->assertSame($block."\n\n".$block, $second->json('feedback_dosen'));
        $this->assertSame(2, \App\Models\ReviewDraftOperation::where('user_id', $this->dosen->id)->count());
    }

    public function test_tanpa_operation_id_perilaku_lama_persis_sama(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan tanpa operation id.', ['page_number' => 2]);
        $url = route('quick-review.feedback-draft', $entry);

        $first = $this->actingAs($this->dosen)->postJson($url, [
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertArrayNotHasKey('reused', $first->json());
        $block = $first->json('appended');
        $this->assertSame(0, \App\Models\ReviewDraftOperation::where('user_id', $this->dosen->id)->count());

        $second = $this->actingAs($this->dosen)->postJson($url, [
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()->assertJsonPath('draft_version', 2);
        $this->assertSame($block."\n\n".$block, $second->json('feedback_dosen'));
        $this->assertSame(0, \App\Models\ReviewDraftOperation::where('user_id', $this->dosen->id)->count());
    }

    public function test_operation_id_422_tidak_menyisakan_operasi_dan_id_sama_bisa_dipakai_lagi(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan valid setelah 422.', ['page_number' => 2]);
        $url = route('quick-review.feedback-draft', $entry);

        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-after-422',
            'source_ids' => ['comment:999999'],
        ])->assertStatus(422)->assertJsonValidationErrors('source_ids');

        $this->assertNull(ReviewDraft::where('logbook_entry_id', $entry->id)->first());
        $this->assertSame(0, \App\Models\ReviewDraftOperation::where('user_id', $this->dosen->id)->count());

        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-after-422',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()->assertJsonPath('reused', false)->assertJsonPath('appended', '1. Catatan valid setelah 422. | Hal. 2');
        $this->assertSame(1, \App\Models\ReviewDraftOperation::where('user_id', $this->dosen->id)->where('operation_id', 'op-after-422')->count());
    }

    public function test_operation_id_403_dan_409_tidak_menyisakan_operasi(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan untuk uji gagal.', ['page_number' => 2]);
        $url = route('quick-review.feedback-draft', $entry);

        $this->actingAs($this->mhs)->postJson($url, [
            'operation_id' => 'op-forbidden-1',
            'source_ids' => ['comment:'.$own->id],
        ])->assertForbidden();
        $this->assertSame(0, \App\Models\ReviewDraftOperation::where('operation_id', 'op-forbidden-1')->count());

        $outsider = $this->outsider();
        $this->actingAs($outsider)->postJson($url, [
            'operation_id' => 'op-forbidden-2',
            'source_ids' => ['comment:'.$own->id],
        ])->assertForbidden();
        $this->assertSame(0, \App\Models\ReviewDraftOperation::where('operation_id', 'op-forbidden-2')->count());

        // Entri sudah terkirim tetapi belum berstatus menunggu review:
        // status selain draft juga harus tetap 409 tanpa menyisakan operasi.
        $draftEntry = $this->makeEntry(LogbookEntry::STATUS_APPROVED, ['submitted_at' => now()]);
        $this->actingAs($this->dosen)->postJson(route('quick-review.feedback-draft', $draftEntry), [
            'operation_id' => 'op-conflict-status',
            'source_ids' => ['comment:'.$own->id],
        ])->assertStatus(409);
        $this->assertSame(0, \App\Models\ReviewDraftOperation::where('operation_id', 'op-conflict-status')->count());
        $this->assertNull(ReviewDraft::where('logbook_entry_id', $draftEntry->id)->first());
    }

    public function test_operation_id_sama_milik_user_sama_di_entri_lain_409_tanpa_perubahan_entri_kedua(): void
    {
        $entryA = $this->makeEntry();
        $entryB = $this->makeEntry();
        $a = $this->comment($entryA, $this->dosen->id, 'Catatan entri pertama.', ['page_number' => 2]);
        $b = $this->comment($entryB, $this->dosen->id, 'Catatan entri kedua.', ['page_number' => 2]);
        $first = $this->actingAs($this->dosen)->postJson(route('quick-review.feedback-draft', $entryA), [
            'operation_id' => 'op-lintas-entri',
            'source_ids' => ['comment:'.$a->id],
        ])->assertOk()->assertJsonPath('reused', false);
        $appended = $first->json('appended');

        $this->actingAs($this->dosen)->postJson(route('quick-review.feedback-draft', $entryB), [
            'operation_id' => 'op-lintas-entri',
            'source_ids' => ['comment:'.$b->id],
        ])->assertStatus(409)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('conflict', true)
            ->assertJsonPath('entry_id', $entryB->id);

        $this->assertNull(ReviewDraft::where('logbook_entry_id', $entryB->id)->first());
        $this->assertSame(0, \App\Models\ReviewDraftVersion::where('logbook_entry_id', $entryB->id)->count());
        $this->assertSame(1, ReviewDraftOperation::where('user_id', $this->dosen->id)->count());
        $this->assertSame($entryA->id, (int) ReviewDraftOperation::where('user_id', $this->dosen->id)->value('logbook_entry_id'));
        $this->assertSame($appended, ReviewDraft::where('logbook_entry_id', $entryA->id)->where('user_id', $this->dosen->id)->value('feedback_dosen'));
    }

    public function test_unique_constraint_violation_saat_insert_409_dan_draf_versi_tidak_berubah(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan untuk bentrok unik.', ['page_number' => 2]);
        ReviewDraft::create([
            'logbook_entry_id' => $entry->id,
            'user_id' => $this->dosen->id,
            'cycle' => 1,
            'version' => 1,
            'feedback_dosen' => 'Teks manual tetap.',
            'review_decision' => null,
            'archive_reason' => null,
        ]);
        \App\Models\ReviewDraftVersion::create([
            'logbook_entry_id' => $entry->id,
            'user_id' => $this->dosen->id,
            'cycle' => 1,
            'version' => 1,
        ]);
        $url = route('quick-review.feedback-draft', $entry);

        $inserted = false;
        $attempts = 0;
        ReviewDraftOperation::creating(function (ReviewDraftOperation $operation) use (&$inserted, &$attempts) {
            if ($operation->operation_id !== 'op-unique-race') {
                return;
            }
            $inserted = true;
            $attempts++;
            DB::table('review_draft_operations')->insert([
                'logbook_entry_id' => $operation->logbook_entry_id,
                'user_id' => $operation->user_id,
                'cycle' => $operation->cycle,
                'operation_id' => $operation->operation_id,
                'fingerprint' => $operation->fingerprint,
                'appended' => $operation->appended,
                'created_at' => now()->toDateTimeString(),
                'updated_at' => now()->toDateTimeString(),
            ]);
        });
        try {
            $response = $this->actingAs($this->dosen)->postJson($url, [
                'operation_id' => 'op-unique-race',
                'source_ids' => ['comment:'.$own->id],
            ]);
        } finally {
            ReviewDraftOperation::flushEventListeners();
        }

        $this->assertTrue($inserted, 'Model event creating harus menyisipkan baris bentrok.');
        $this->assertSame(2, $attempts, 'Transaksi harus diulang tepat satu kali saat unique violation.');
        $response->assertStatus(409)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('conflict', true)
            ->assertJsonPath('retryable', true)
            ->assertJsonStructure(['ok', 'conflict', 'message', 'entry_id', 'draft_version', 'review_cycle', 'retryable']);

        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();
        $this->assertSame('Teks manual tetap.', $draft->feedback_dosen);
        $this->assertSame(1, $draft->version);
        $this->assertSame(1, \App\Models\ReviewDraftVersion::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->value('version'));
        $this->assertSame(0, ReviewDraftOperation::where('user_id', $this->dosen->id)->count());
    }

    public function test_unique_constraint_violation_pertama_lalu_pemenang_tersedia_menjadi_replay_200(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan untuk pemenang unik.', ['page_number' => 2]);
        $url = route('quick-review.feedback-draft', $entry);

        $winner = null;
        $winnerArmed = false;
        ReviewDraftOperation::creating(function (ReviewDraftOperation $operation) use (&$winner, &$winnerArmed) {
            if ($operation->operation_id !== 'op-unique-winner') {
                return;
            }
            $winnerArmed = true;
            $winner = [
                'logbook_entry_id' => $operation->logbook_entry_id,
                'user_id' => $operation->user_id,
                'cycle' => $operation->cycle,
                'operation_id' => $operation->operation_id,
                'fingerprint' => $operation->fingerprint,
                'appended' => $operation->appended,
            ];
            DB::table('review_draft_operations')->insert($winner + [
                'created_at' => now()->toDateTimeString(),
                'updated_at' => now()->toDateTimeString(),
            ]);
        });
        Event::listen(TransactionRolledBack::class, function () use (&$winnerArmed, &$winner) {
            if (! $winnerArmed || ! $winner) {
                return;
            }
            $winnerArmed = false;
            $now = now()->toDateTimeString();
            DB::table('review_draft_operations')->insert($winner + ['created_at' => $now, 'updated_at' => $now]);
            DB::table('review_drafts')->insert([
                'logbook_entry_id' => $winner['logbook_entry_id'],
                'user_id' => $winner['user_id'],
                'cycle' => $winner['cycle'],
                'version' => 1,
                'feedback_dosen' => $winner['appended'],
                'review_decision' => null,
                'archive_reason' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('review_draft_versions')->insert([
                'logbook_entry_id' => $winner['logbook_entry_id'],
                'user_id' => $winner['user_id'],
                'cycle' => $winner['cycle'],
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
        try {
            $response = $this->actingAs($this->dosen)->postJson($url, [
                'operation_id' => 'op-unique-winner',
                'source_ids' => ['comment:'.$own->id],
            ]);
        } finally {
            ReviewDraftOperation::flushEventListeners();
            Event::forget(TransactionRolledBack::class);
        }

        $appended = '1. Catatan untuk pemenang unik. | Hal. 2';
        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('reused', true)
            ->assertJsonPath('block_present', true)
            ->assertJsonPath('appended', $appended)
            ->assertJsonPath('feedback_dosen', $appended)
            ->assertJsonPath('draft_version', 1);
        $this->assertSame(1, ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->count());
        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();
        $this->assertSame($appended, $draft->feedback_dosen);
        $this->assertSame(1, $draft->version);
        $this->assertSame(1, \App\Models\ReviewDraftVersion::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->value('version'));
        $this->assertSame(1, ReviewDraftOperation::where('user_id', $this->dosen->id)->where('operation_id', 'op-unique-winner')->count());
        $this->assertSame(1, substr_count($draft->feedback_dosen, 'Catatan untuk pemenang unik.'));
    }

    public function test_operation_id_dari_siklus_sebelumnya_409_dengan_pesan_khusus(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan siklus sebelumnya.', ['page_number' => 2]);
        $url = route('quick-review.feedback-draft', $entry);
        $first = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-siklus-lama',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()->assertJsonPath('reused', false);
        $appended = $first->json('appended');

        $entry->update(['review_cycle' => 2]);

        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-siklus-lama',
            'source_ids' => ['comment:'.$own->id],
        ])->assertStatus(409)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('conflict', true)
            ->assertJsonPath('message', 'Penambahan ini milik siklus review sebelumnya. Pilih ulang catatan bila masih diperlukan.');

        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();
        $this->assertSame($appended, $draft->feedback_dosen);
        $this->assertSame(1, $draft->version);
        $this->assertSame(0, ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->where('cycle', 2)->count());
        $this->assertSame(1, ReviewDraftOperation::where('user_id', $this->dosen->id)->count());
    }

    public function test_feedback_draft_respons_memuat_archive_reason_baru_replay_dan_null_saat_tanpa_draf(): void
    {
        $entry = $this->makeEntry();
        $own = $this->comment($entry, $this->dosen->id, 'Catatan alasan arsip satu.', ['page_number' => 2]);
        $url = route('quick-review.feedback-draft', $entry);

        // Respons baru saat draf belum ada: field ada, nilainya null.
        $first = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-archive-reason-1',
            'source_ids' => ['comment:'.$own->id],
        ])->assertOk()->assertJsonPath('reused', false);
        $this->assertArrayHasKey('archive_reason', $first->json());
        $this->assertNull($first->json('archive_reason'));

        $draft = ReviewDraft::where('logbook_entry_id', $entry->id)->where('user_id', $this->dosen->id)->firstOrFail();
        $draft->update(['archive_reason' => 'Alasan arsip tersimpan.']);

        // Respons baru saat draf sudah punya alasan arsip: nilai saat ini.
        $own2 = $this->comment($entry, $this->dosen->id, 'Catatan alasan arsip dua.', ['page_number' => 3]);
        $second = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-archive-reason-2',
            'source_ids' => ['comment:'.$own2->id],
        ])->assertOk()
            ->assertJsonPath('reused', false)
            ->assertJsonPath('archive_reason', 'Alasan arsip tersimpan.');

        // Replay operasi yang sama tetap membawa alasan arsip draf saat ini.
        $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-archive-reason-2',
            'source_ids' => ['comment:'.$own2->id],
        ])->assertOk()
            ->assertJsonPath('reused', true)
            ->assertJsonPath('archive_reason', 'Alasan arsip tersimpan.');

        // Setelah draf dibuang, replay membawa field yang sama bernilai null.
        $this->actingAs($this->dosen)->deleteJson(route('review-drafts.destroy', $entry), [
            'draft_version' => $second->json('draft_version'),
        ])->assertOk();
        $afterDelete = $this->actingAs($this->dosen)->postJson($url, [
            'operation_id' => 'op-archive-reason-2',
            'source_ids' => ['comment:'.$own2->id],
        ])->assertOk()->assertJsonPath('reused', true);
        $this->assertArrayHasKey('archive_reason', $afterDelete->json());
        $this->assertNull($afterDelete->json('archive_reason'));
    }
}
