<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewPoint;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Revisi 1 temuan review server:
 *  1. hak edit entri lama di Riwayat Umpan Balik,
 *  2. reopenRevisi membawa catatan PDF dan aturan pesan umum,
 *  3. konfirmasi catatan PDF belum dikirim (detail, Quick Review, bulk),
 *  4. penerima draf anak belum dikirim bukan reviewer induk,
 *  5. komentar addressed ikut menjadi permintaan revisi.
 */
class AkhirTahap1ServerTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $dosen2;

    private User $penguji;

    private User $dosenLuar;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PreventRequestForgery::class);
        Storage::fake('local');
        Notification::fake();

        foreach (['admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $suffix = substr(md5(uniqid('', true)), 0, 8);
        $this->dosen = $this->makeUser('Dosen Akhir '.$suffix, 'dosen');
        $this->dosen2 = $this->makeUser('Dosen Dua Akhir '.$suffix, 'dosen');
        $this->penguji = $this->makeUser('Penguji Akhir '.$suffix, 'dosen');
        $this->dosenLuar = $this->makeUser('Dosen Luar Akhir '.$suffix, 'dosen');
        $this->mhs = $this->makeUser('Mhs Akhir '.$suffix, 'mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'penguji_1_id' => $this->penguji->id,
            'judul_ta' => 'Judul Akhir Tahap 1 '.$suffix,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function makeUser(string $name, string $role): User
    {
        $suffix = substr(md5(uniqid('', true)), 0, 10);
        $user = User::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.$suffix.'@test.com',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'NIM'.$suffix : null,
            'nidn' => $role === 'dosen' ? 'NIDN'.$suffix : null,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function entry(array $extra = []): LogbookEntry
    {
        $n = (int) LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->max('sesi_ke') + 1;
        $path = 'lampiran/akhir-'.$n.'-'.substr(md5(uniqid('', true)), 0, 6).'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n% uji\n");

        return LogbookEntry::create(array_merge([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $n,
            'topik' => 'Topik akhir '.$n,
            'progres_kendala' => 'Progres akhir.',
            'tanggal_bimbingan' => now()->toDateString(),
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now()->subMinutes(10),
            'lampiran_path' => $path,
            'lampiran_original_name' => 'akhir.pdf',
            'content_version' => 1,
            'file_version' => 1,
            'review_cycle' => 1,
        ], $extra));
    }

    private function versions(LogbookEntry $entry): array
    {
        $fresh = $entry->fresh();

        return [
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
        ];
    }

    private function annotate(LogbookEntry $entry, User $user, string $text, int $page = 1): array
    {
        return $this->actingAs($user)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => $page,
            'pos_x' => 0.1,
            'pos_y' => 0.1,
            'x2' => 0.2,
            'y2' => 0.2,
        ], $this->versions($entry)))->assertCreated()->json();
    }

    private function project(LogbookEntry $entry, User $user): array
    {
        return $this->actingAs($user)->getJson(route('logbook.review-data', $entry->id))
            ->assertOk()->json();
    }

    private function freshToken(LogbookEntry $entry, User $user): string
    {
        return $this->project($entry, $user)['entry']['review_token'];
    }

    public function test_entri_lama_revision_in_progress_tanpa_submitted_at_tetap_editable_di_riwayat_umpan_balik(): void
    {
        $editable = $this->entry([
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'submitted_at' => null,
            'feedback_dosen' => 'Perbaiki bagian metode pada entri lama.',
            'reviewed_at' => now()->subHour(),
        ]);

        $locked = $this->entry([
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'submitted_at' => null,
            'feedback_dosen' => 'Sudah dibuat anak revisi.',
            'reviewed_at' => now()->subHours(2),
        ]);
        $this->entry([
            'jenis' => LogbookEntry::JENIS_REVISI,
            'parent_entry_id' => $locked->id,
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'sesi_ke' => null,
            'dosen_id' => $this->dosen->id,
        ]);

        $response = $this->actingAs($this->mhs)->get(route('logbook.feedback'))->assertOk();
        $threads = collect($response->viewData('threads'))->keyBy(fn (array $t) => (int) $t['root']->id);

        $this->assertArrayHasKey($editable->id, $threads->all());
        $this->assertSame('Lanjutkan Revisi', $threads[$editable->id]['action']['label'] ?? null);
        $this->assertSame(route('logbook.edit', $editable), $threads[$editable->id]['action']['url'] ?? null);

        $this->assertArrayHasKey($locked->id, $threads->all());
        $this->assertNull($threads[$locked->id]['action']);
    }

    public function test_reopen_revisi_membawa_catatan_pdf_baru_dan_aturan_pesan_umum(): void
    {
        // (a) Ada catatan PDF baru: menjadi permintaan; pesan umum tidak menambah permintaan.
        $withNote = $this->entry([
            'status' => LogbookEntry::STATUS_APPROVED,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subDay(),
            'feedback_dosen' => 'Disetujui sebelumnya.',
        ]);
        $comment = $this->annotate($withNote, $this->dosen, 'Perbaiki tabel distribusi data.', 3);

        $feedbackNote = 'Silakan perbaiki tabel distribusi data pada revisi berikutnya.';
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen-revisi', $withNote->id), [
            'feedback_dosen' => $feedbackNote,
            'review_token' => $this->freshToken($withNote, $this->dosen),
        ])->assertOk();

        $fresh = $withNote->fresh();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $fresh->status);
        $this->assertSame(2, (int) $fresh->review_cycle);

        $requests = LogbookReviewRequest::where('logbook_entry_id', $fresh->id)
            ->where('cycle', 2)->orderBy('id')->get();
        $this->assertCount(1, $requests);
        $this->assertSame((int) $comment['id'], (int) $requests[0]->source_comment_id);
        $this->assertSame('Perbaiki tabel distribusi data.', $requests[0]->text_snapshot);
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $requests[0]->kind);
        $this->assertSame(LogbookReviewRequest::STATUS_ACTIVE, $requests[0]->status);
        $this->assertSame(0, LogbookReviewRequest::where('logbook_entry_id', $fresh->id)
            ->where('cycle', 2)->where('text_snapshot', $feedbackNote)->count());
        $this->assertDatabaseHas('logbook_review_assessments', [
            'logbook_entry_id' => $fresh->id,
            'cycle' => 2,
            'source_comment_id' => (int) $comment['id'],
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
        ]);

        // (b) Tanpa catatan PDF: pesan umum menjadi satu permintaan.
        $withoutNote = $this->entry([
            'status' => LogbookEntry::STATUS_APPROVED,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subDay(),
            'feedback_dosen' => 'Disetujui sebelumnya.',
        ]);
        $feedbackGeneral = 'Perbaiki pembahasan hasil pengujian secara menyeluruh.';
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen-revisi', $withoutNote->id), [
            'feedback_dosen' => $feedbackGeneral,
            'review_token' => $this->freshToken($withoutNote, $this->dosen),
        ])->assertOk();

        $generalRequests = LogbookReviewRequest::where('logbook_entry_id', $withoutNote->id)
            ->where('cycle', 2)->get();
        $this->assertCount(1, $generalRequests);
        $this->assertNull($generalRequests[0]->source_comment_id);
        $this->assertSame($feedbackGeneral, $generalRequests[0]->text_snapshot);
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $generalRequests[0]->kind);
        $this->assertSame(LogbookReviewRequest::STATUS_ACTIVE, $generalRequests[0]->status);
    }

    public function test_approve_dengan_catatan_pdf_belum_dikirim_meminta_konfirmasi_di_detail_quick_dan_bulk(): void
    {
        // Detail.
        $detail = $this->entry();
        $comment = $this->annotate($detail, $this->dosen, 'Lengkapi pembahasan bab empat.', 4);

        $proj = $this->project($detail, $this->dosen);
        $this->assertSame(0, $proj['review']['pending']);
        $this->assertSame(0, $proj['review']['blocked']);
        $this->assertTrue($proj['review']['requires_confirmation']);
        $this->assertCount(1, $proj['review']['note_requests']);
        $this->assertSame((int) $comment['id'], $proj['review']['note_requests'][0]['comment_id']);

        $token = $proj['entry']['review_token'];
        $confirm = $this->actingAs($this->dosen)->postJson(route('logbook.approve', $detail->id), [
            'review_token' => $token,
        ])->assertStatus(409)->json();
        $this->assertSame('confirmation_required', $confirm['error']);
        $this->assertTrue($confirm['confirmation_required']);
        $this->assertSame($this->freshToken($detail, $this->dosen), $confirm['review_token']);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $detail->fresh()->status);
        $this->assertSame(PdfComment::STATUS_OPEN, PdfComment::findOrFail($comment['id'])->resolution_status);

        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $detail->id), [
            'confirm_unreviewed' => 1,
            'review_token' => $confirm['review_token'],
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $detail->fresh()->status);
        $this->assertSame(PdfComment::STATUS_RESOLVED, PdfComment::findOrFail($comment['id'])->resolution_status);

        // Quick Review.
        $quick = $this->entry();
        $quickComment = $this->annotate($quick, $this->dosen, 'Tambahkan sumber pada gambar.', 5);
        $quickToken = $this->freshToken($quick, $this->dosen);

        $quickRes = $this->actingAs($this->dosen)
            ->postJson(route('quick-review.approve-next', $quick->id), ['review_token' => $quickToken])
            ->assertStatus(409)->json();
        $this->assertSame('confirmation_required', $quickRes['error']);
        $this->assertTrue($quickRes['confirmation_required']);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $quick->fresh()->status);
        $this->assertSame(PdfComment::STATUS_OPEN, PdfComment::findOrFail($quickComment['id'])->resolution_status);

        $this->actingAs($this->dosen)->postJson(route('quick-review.approve-next', $quick->id), [
            'confirm_unreviewed' => 1,
            'review_token' => $quickRes['review_token'],
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $quick->fresh()->status);

        // Bulk (persetujuan massal) — dilaporkan perlu konfirmasi per entri, bukan 500.
        $bulk = $this->entry();
        $this->annotate($bulk, $this->dosen, 'Cantumkan satuan pada tabel.', 6);
        $bulkToken = $this->freshToken($bulk, $this->dosen);

        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$bulk->id],
            'versions' => [$bulk->id => $bulkToken],
        ])->assertStatus(302)->assertSessionHas('bulk_review_results');
        $results = session('bulk_review_results');
        $this->assertSame('perlu_konfirmasi', $results[$bulk->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $bulk->fresh()->status);
        $this->assertSame($this->freshToken($bulk, $this->dosen), $results[$bulk->id]['review_token']);

        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$bulk->id],
            'confirmations' => [$bulk->id => true],
            'versions' => [$bulk->id => $results[$bulk->id]['review_token']],
        ])->assertStatus(302);
        $this->assertSame('diproses', session('bulk_review_results')[$bulk->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $bulk->fresh()->status);
    }

    public function test_dosen_penerima_draf_anak_bukan_reviewer_induk_sampai_draf_dikirim(): void
    {
        $parent = $this->entry([
            'dosen_id' => $this->dosen->id,
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now()->subHours(3),
        ]);
        $draftChild = $this->entry([
            'jenis' => LogbookEntry::JENIS_REVISI,
            'parent_entry_id' => $parent->id,
            'dosen_id' => $this->dosenLuar->id,
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'submitted_at' => null,
            'sesi_ke' => null,
        ]);

        // Sebelum draf dikirim: bukan reviewer induk, view/aksi 403.
        $this->assertFalse($this->dosenLuar->can('view', $parent));
        $this->assertFalse($this->dosenLuar->can('review', $parent));
        $parentToken = $this->freshToken($parent, $this->dosen);
        $this->actingAs($this->dosenLuar)->get(route('logbook.show', $parent))->assertForbidden();
        $this->actingAs($this->dosenLuar)->getJson(route('logbook.review-data', $parent))->assertForbidden();
        $this->actingAs($this->dosenLuar)->postJson(route('logbook.request-revisi', $parent), [
            'feedback_dosen' => 'Perbaiki seluruh pembahasan hasil pengujian.',
            'review_token' => $parentToken,
        ])->assertForbidden();

        // Komentar induk tidak mengirim notifikasi ke dosen penerima draf anak.
        $this->annotate($parent, $this->dosen, 'Komentar induk sebelum revisi dikirim.', 2);
        Notification::assertNotSentTo($this->dosenLuar, ActivityNotification::class);

        // Setelah draf dikirim: dosen penerima mendapat akses dan notifikasi.
        $draftChild->update([
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        $this->assertTrue($this->dosenLuar->can('view', $parent));
        $this->assertTrue($this->dosenLuar->can('review', $parent));
        $this->actingAs($this->dosenLuar)->get(route('logbook.show', $parent))->assertOk();
        $this->actingAs($this->dosenLuar)->getJson(route('logbook.review-data', $parent))->assertOk();

        $this->annotate($parent, $this->dosen, 'Komentar induk setelah revisi dikirim.', 3);
        Notification::assertSentTo($this->dosenLuar, ActivityNotification::class);
    }

    public function test_komentar_addressed_ikut_menjadi_permintaan_revisi_saat_diminta(): void
    {
        $entry = $this->entry();
        $addressed = $this->annotate($entry, $this->dosen, 'Perbaiki penulisan rumus.', 2);
        $resolved = $this->annotate($entry, $this->dosen, 'Catatan yang sudah selesai.', 3);
        // Simulasikan komentar lama yang sudah terbit sebelum aturan satu paket.
        PdfComment::whereKey($addressed['id'])->update(['published_at' => now()]);
        PdfComment::whereKey($resolved['id'])->update(['published_at' => now()]);

        // Mahasiswa tidak lagi menandai komentar di entri terkirim; status
        // "addressed" datang dari Kirim Perbaikan atau data lama.
        PdfComment::whereKey($addressed['id'])->update(['resolution_status' => PdfComment::STATUS_ADDRESSED]);
        $this->actingAs($this->dosen)
            ->postJson(route('pdf-comments.resolve', $resolved['id']))
            ->assertOk()->assertJsonPath('resolution_status', PdfComment::STATUS_RESOLVED);

        $proj = $this->project($entry, $this->dosen);
        $noteIds = collect($proj['review']['note_requests'])->pluck('comment_id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([(int) $addressed['id']], $noteIds);
        $this->assertTrue($proj['review']['requires_confirmation']);

        $feedback = 'Perbaiki catatan yang masih belum selesai pada revisi berikutnya.';
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $entry->id), [
            'feedback_dosen' => $feedback,
            'review_token' => $proj['entry']['review_token'],
        ])->assertOk();

        $requests = LogbookReviewRequest::where('logbook_entry_id', $entry->id)->orderBy('id')->get();
        $this->assertCount(1, $requests);
        $this->assertSame((int) $addressed['id'], (int) $requests[0]->source_comment_id);
        $this->assertSame('Perbaiki penulisan rumus.', $requests[0]->text_snapshot);
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $requests[0]->kind);
        $this->assertSame(0, LogbookReviewRequest::where('source_comment_id', $resolved['id'])->count());
    }
}
