<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * G1a-R1 — bukti revisi untuk R1–R6 (rollback diuji terpisah di acceptance M).
 */
class FullReviewG1aRevisionTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        foreach (['admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = User::create([
            'name' => 'Dosen R1', 'email' => 'r1-dosen-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nidn' => 'R1'.substr(md5(uniqid()), 0, 9),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->mhs = User::create([
            'name' => 'Mahasiswa R1', 'email' => 'r1-mhs-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'R1'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul R1',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function pdf(string $name = 'draft.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 100, 'application/pdf');
    }

    /** Versi aktif entri untuk payload mutasi (kontrak G1a-R2). */
    private function versionsFor($target): array
    {
        $entry = $target instanceof \App\Models\LogbookEntry
            ? $target->fresh()
            : \App\Models\LogbookEntry::find($target->logbook_entry_id);
        $entry ??= $target->fresh();

        return [
            'content_version' => (int) ($entry->content_version ?? 1),
            'file_version' => (int) ($entry->file_version ?? 1),
        ];
    }

    private function createDraft(array $overrides = []): LogbookEntry
    {
        $response = $this->actingAs($this->mhs)->postJson(route('logbook.store'), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik R1',
            'lampiran' => $this->pdf(),
        ], $overrides));
        $response->assertOk();

        return LogbookEntry::findOrFail($response->json('entry_id'));
    }

    private function annotate(LogbookEntry $entry, string $text = 'Catatan R1.', int $page = 1, array $extra = []): array
    {
        return $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $entry), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => $page,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
            'content_version' => (int) ($entry->fresh()->content_version ?? 1),
            'file_version' => (int) ($entry->fresh()->file_version ?? 1),
        ], $extra))->assertCreated()->json();
    }

    private function w3cPayload(string $text, int $page = 2, array $coords = [0.1, 0.2, 0.3, 0.4]): array
    {
        return [
            '@context' => 'http://www.w3.org/ns/anno.jsonld',
            'type' => 'Annotation',
            'motivation' => 'commenting',
            'body' => [[
                'type' => 'TextualBody', 'value' => $text, 'purpose' => 'commenting', 'resolved' => false,
            ]],
            'target' => [
                'type' => 'SpecificResource',
                'selector' => [
                    'type' => 'FragmentSelector',
                    'conformsTo' => 'http://www.w3.org/TR/media-frags/',
                    'value' => 'page='.$page.'&xywh=normalized:'.implode(',', $coords),
                ],
            ],
        ];
    }

    private function replacePdf(LogbookEntry $entry, string $name = 'pengganti.pdf'): void
    {
        $fresh = $entry->fresh();
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $entry), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $fresh->topik,
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
            'lampiran' => $this->pdf($name),
        ])->assertOk();
    }

    private function makeParentInRevisi(): LogbookEntry
    {
        return LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 99,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk R1',
            'status' => LogbookEntry::STATUS_REVISI,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subHour(),
            'lampiran_path' => 'lampiran/parent.pdf',
            'lampiran_original_name' => 'parent.pdf',
        ]);
    }

    private function createRevisiDraft(LogbookEntry $parent, array $overrides = []): LogbookEntry
    {
        $response = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), array_merge([
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi.pdf'),
        ], $overrides))->assertCreated();

        return LogbookEntry::findOrFail($response->json('entry_id'));
    }

    // ---------------------------------------------------------------- R2

    public function test_old_tab_versions_stale_after_pdf_replaced_rejected_for_all_mutations(): void
    {
        $draft = $this->createDraft(['topik' => 'Stale semua jalur']);
        $created = $this->annotate($draft, 'Bukti versi satu.', 1);
        $draft = $draft->fresh();
        $comment = PdfComment::findOrFail($created['id']);
        $oldContent = (int) $draft->content_version;
        $oldFile = (int) $draft->file_version;
        $this->assertSame(1, $oldFile);

        $this->replacePdf($draft, 'versi2.pdf');
        $fresh = $draft->fresh();
        $this->assertSame(2, (int) $fresh->file_version);
        $this->assertGreaterThan($oldContent, (int) $fresh->content_version);
        $this->assertCount(1, $fresh->riwayat_perbaikan);

        // POST anotasi tab lama.
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $fresh), [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Dari tab lama.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'content_version' => $oldContent,
            'file_version' => $oldFile,
        ])->assertStatus(409);
        $this->assertSame(1, $fresh->comments()->count());

        // Tanpa file_version setelah PDF diganti juga tidak boleh lolos.
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $fresh), [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Tanpa versi setelah ganti.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
        ])->assertStatus(409);
        $this->assertSame(1, $fresh->comments()->count());

        // PUT/autosave tab lama.
        $rows = $fresh->riwayat_perbaikan;
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $fresh), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Tulis basi',
            'content_version' => $oldContent,
            'riwayat_perbaikan' => $rows,
        ])->assertStatus(409);

        // PATCH anotasi versi lama.
        $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), [
            'comment' => 'Edit tab lama.',
            'content_version' => $oldContent,
            'file_version' => $oldFile,
        ])->assertStatus(409);
        $this->assertSame('Bukti versi satu.', $comment->fresh()->comment);

        // DELETE anotasi versi lama.
        $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $comment), [
            'content_version' => $oldContent,
            'file_version' => $oldFile,
        ])->assertStatus(409);
        $this->assertNotNull($comment->fresh());

        // Pull basi + hapus lampiran basi.
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $fresh), [
            'content_version' => $oldContent,
            'file_version' => $oldFile,
        ])->assertStatus(409);

        $this->actingAs($this->mhs)->deleteJson(route('logbook.remove-lampiran', $fresh), [
            'content_version' => $oldContent,
            'file_version' => $oldFile,
        ])->assertStatus(409);
        $this->assertNotNull($fresh->fresh()->lampiran_path);
        $this->assertSame(2, (int) $fresh->fresh()->file_version);
        $this->assertCount(1, $fresh->fresh()->riwayat_perbaikan);
        $this->assertSame('Stale semua jalur', $fresh->fresh()->topik);

        // Input versi rusak (0 / bukan angka) => 422, bukan diabaikan.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $fresh), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Versi nol',
            'content_version' => 0,
        ])->assertStatus(422);
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $fresh), [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Versi huruf.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'file_version' => 'abc',
        ])->assertStatus(422);
        $this->assertSame(1, $fresh->comments()->count());
    }

    public function test_edit_first_card_of_two_returns_exact_card_and_version_conflict(): void
    {
        $draft = $this->createDraft(['topik' => 'Edit kartu pertama']);
        $first = $this->annotate($draft, 'Kartu pertama.', 1);
        $second = $this->annotate($draft, 'Kartu kedua.', 2);
        $comment = PdfComment::findOrFail($first['id']);
        $version = (int) $draft->fresh()->content_version;

        $res = $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), [
            'comment' => 'Kartu pertama diedit.',
            'content_version' => $version,
        ])->assertOk()->json();

        $this->assertNotNull($res['row']);
        $this->assertSame($first['row']['row_id'], $res['row']['row_id']);
        $this->assertSame('Kartu pertama diedit.', $res['row']['perbaikan']);
        $this->assertSame($first['id'], $res['row']['anotasi_comment_id']);
        $this->assertNotSame($second['row']['row_id'], $res['row']['row_id']);
        $this->assertGreaterThan($version, $res['content_version']);

        $rows = collect($draft->fresh()->riwayat_perbaikan)->keyBy('row_id');
        $this->assertSame('Kartu pertama diedit.', $rows[$first['row']['row_id']]['perbaikan']);
        $this->assertSame('Kartu kedua.', $rows[$second['row']['row_id']]['perbaikan']);

        // Versi konten basi pada PATCH -> 409 tanpa mutasi.
        $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), [
            'comment' => 'Basi.',
            'content_version' => $version,
        ])->assertStatus(409);
        $this->assertSame('Kartu pertama diedit.', $comment->fresh()->comment);
    }

    public function test_comments_default_reads_current_version_and_old_version_history_readable(): void
    {
        $draft = $this->createDraft(['topik' => 'Versi komentar']);
        $old = $this->annotate($draft, 'Anotasi versi lama.', 1);
        $this->replacePdf($draft, 'versi2.pdf');
        $new = $this->annotate($draft, 'Anotasi versi baru.', 4, [
            'file_version' => (int) $draft->fresh()->file_version,
        ]);

        $current = $this->actingAs($this->mhs)
            ->getJson(route('logbook.pdf.comments', $draft))
            ->assertOk()->json();
        $texts = collect($current)->pluck('comment')->all();
        $this->assertContains('Anotasi versi baru.', $texts);
        $this->assertNotContains('Anotasi versi lama.', $texts);

        $history = $this->actingAs($this->mhs)
            ->getJson(route('logbook.pdf.comments', ['logbook' => $draft, 'file_version' => 1]))
            ->assertOk()->json();
        $oldTexts = collect($history)->pluck('comment')->all();
        $this->assertContains('Anotasi versi lama.', $oldTexts);
        $this->assertNotContains('Anotasi versi baru.', $oldTexts);
        $this->assertNotNull(PdfComment::find($old['id']));
        $this->assertNotNull(PdfComment::find($new['id']));
    }

    // ---------------------------------------------------------------- R3

    public function test_annotation_requires_active_pdf_and_valid_placement_and_rejects_spoofed_metadata(): void
    {
        $draft = $this->createDraft(['topik' => 'Validasi lokasi']);
        $this->assertSame(0, $draft->comments()->count());

        $cases = [
            // teks saja tanpa penempatan (tidak boleh fallback halaman 1)
            ['file_type' => PdfComment::FILE_TYPE_DRAFT, 'comment' => 'Teks tanpa lokasi.'],
            // W3C rusak tanpa selector
            ['file_type' => PdfComment::FILE_TYPE_DRAFT, 'payload' => [
                '@context' => 'http://www.w3.org/ns/anno.jsonld',
                'type' => 'Annotation',
                'body' => [['type' => 'TextualBody', 'value' => 'Tanpa target.']],
                'target' => ['type' => 'SpecificResource', 'source' => 'urn:test'],
            ]],
            // W3C halaman nol / koordinat terbalik
            ['file_type' => PdfComment::FILE_TYPE_DRAFT, 'payload' => $this->w3cPayload('Halaman nol.', 0)],
            ['file_type' => PdfComment::FILE_TYPE_DRAFT, 'payload' => $this->w3cPayload('Koordinat rendah.', 1, [0.1, 0.1, 0.05, 0.2])],
            ['file_type' => PdfComment::FILE_TYPE_DRAFT, 'payload' => $this->w3cPayload('Koordinat tinggi.', 1, [0.1, 0.1, 1.2, 0.2])],
            // flat rusak
            ['file_type' => PdfComment::FILE_TYPE_DRAFT, 'payload' => [
                'type' => 'highlight', 'page' => 1, 'comment' => 'Flat rusak.',
                'pos_x' => 0.4, 'pos_y' => 0.2, 'x2' => 0.1, 'y2' => 0.3,
            ]],
            // teks spasi
            ['file_type' => PdfComment::FILE_TYPE_DRAFT, 'comment' => '   ', 'page_number' => 1,
                'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2],
        ];
        foreach ($cases as $payload) {
            $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $payload)
                ->assertStatus(422);
        }
        $this->assertSame(0, $draft->comments()->count());
        $this->assertSame([], $draft->fresh()->riwayat_perbaikan ?? []);

        // Metadata palsu dari klien diabaikan; anotasi baru selalu open.
        $payload = $this->w3cPayload('Valid W3C.', 3);
        $payload['user_id'] = $this->dosen->id;
        $payload['body'][0]['resolved'] = true;
        $payload['body'][0]['resolution_status'] = PdfComment::STATUS_RESOLVED;
        $created = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            ...$this->versionsFor($draft),
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'payload' => $payload,
        ])->assertCreated()->json();
        $comment = PdfComment::findOrFail($created['id']);
        $this->assertSame($this->mhs->id, (int) $comment->user_id);
        $this->assertSame(3, (int) $comment->page_number);
        $this->assertSame(0.1, $comment->pos_x);
        $this->assertSame(0.4, $comment->y2);
        $this->assertSame(PdfComment::STATUS_OPEN, $comment->resolution_status);
        $this->assertFalse((bool) $comment->is_resolved);

        // Flat legacy valid dengan koordinat normal tetap diterima.
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            ...$this->versionsFor($draft),
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'payload' => [
                'type' => 'highlight', 'page' => 2, 'comment' => 'Flat valid.',
                'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
            ],
        ])->assertCreated();

        // Tanpa PDF aktif: anotasi mahasiswa ditolak tanpa mutasi.
        $draft2 = $this->createDraft(['topik' => 'Tanpa PDF']);
        $fresh2 = $draft2->fresh();
        $this->actingAs($this->mhs)->deleteJson(route('logbook.remove-lampiran', $draft2), [
            'content_version' => (int) $fresh2->content_version,
            'file_version' => (int) $fresh2->file_version,
        ])->assertOk();
        $count = $draft2->comments()->count();
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft2), [
            'content_version' => (int) $draft2->fresh()->content_version,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Tanpa PDF.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'file_version' => 2,
        ])->assertStatus(422);
        $this->assertSame($count, $draft2->comments()->count());
    }

    // ---------------------------------------------------------------- R4

    public function test_submit_logbook_direct_json_requires_confirmation_when_revision_pending(): void
    {
        Notification::fake();
        $parent = $this->makeParentInRevisi();
        $draft = $this->createDraft([
            'topik' => 'Sesi baru saat revisi',
            'confirm_new_despite_revision' => '1',
        ]);
        $this->annotate($draft, 'Catatan sesi baru.', 1);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirm_new_despite_revision');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_REVISI, $parent->fresh()->status);
        Notification::assertNothingSent();

        // Versi basi pada POST submit langsung -> 409, bukan menulis status.
        $fresh = $draft->fresh();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), [
            'confirm_new_despite_revision' => 1,
            'content_version' => (int) $fresh->content_version - 1,
        ])->assertStatus(409)->assertJsonPath('conflict', true);
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);
        Notification::assertNothingSent();

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), [
            ...$this->versionsFor($draft),
            'confirm_new_despite_revision' => 1,
        ])->assertOk()->assertJsonPath('draft', false);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
        Notification::assertSentTo($this->dosen, ActivityNotification::class);
    }

    public function test_update_submit_flag_is_rejected_explicitly_and_normal_put_still_works(): void
    {
        Notification::fake();
        $draft = $this->createDraft(['topik' => 'Update submit flag']);
        $this->annotate($draft, 'Catatan update.', 1);

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Update submit flag',
            'submit' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('submit');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);
        Notification::assertNothingSent();

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik simpan biasa',
        ])->assertOk();
        $this->assertSame('Topik simpan biasa', $draft->fresh()->topik);
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);
    }

    public function test_submit_revisi_rejects_locked_or_mismatched_parent_without_partial_mutation(): void
    {
        Notification::fake();
        $parent = $this->makeParentInRevisi();
        $draft = $this->createRevisiDraft($parent);
        $row = $this->annotate($draft, 'Tanggapan revisi.', 2);
        $rowArr = [
            'row_id' => $row['row']['row_id'],
            'anotasi_comment_id' => $row['id'],
            'perbaikan' => 'Tanggapan revisi.',
            'status' => 'Sudah',
        ];

        // Induk terkunci (approved) saat submit langsung.
        $parent->update(['status' => LogbookEntry::STATUS_APPROVED]);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), [
            ...$this->versionsFor($draft),
            'riwayat_perbaikan' => [$rowArr],
        ])->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $parent->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $draft->fresh()->status);
        Notification::assertNothingSent();

        // Mismatch parent (draf berinduk A, request menyebut induk B).
        $parent->update(['status' => LogbookEntry::STATUS_REVISI]);
        $parentB = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 2,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk B',
            'status' => LogbookEntry::STATUS_REVISI,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subHour(),
            'lampiran_path' => 'lampiran/parent-b.pdf',
        ]);
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'parent_entry_id' => $parentB->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [$rowArr],
            'submit' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertSame($parent->id, $draft->fresh()->parent_entry_id);
        $this->assertSame(LogbookEntry::STATUS_REVISI, $parentB->fresh()->status);

        // Draf yatim tanpa induk tidak bisa dikirim langsung.
        $orphan = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran_path' => 'lampiran/orphan.pdf',
        ]);
        $orphanComment = $orphan->comments()->create([
            'user_id' => $this->mhs->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'Orphan.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $orphan), [
            ...$this->versionsFor($orphan),
            'riwayat_perbaikan' => [[
                'anotasi_comment_id' => $orphanComment->id,
                'perbaikan' => 'Orphan.',
                'status' => 'Sudah',
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $orphan->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_submit_logbook_incomplete_topik_rejected_without_status_or_notification(): void
    {
        Notification::fake();
        $createdId = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'lampiran' => $this->pdf(),
        ])->assertCreated()->json('entry_id');
        $draft = LogbookEntry::findOrFail($createdId);
        $this->annotate($draft, 'Catatan topik kosong.', 1);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertStatus(422)->assertJsonValidationErrors('topik');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);
        $this->assertNull($draft->fresh()->submitted_at);
        Notification::assertNothingSent();
    }

    // ---------------------------------------------------------------- R5

    public function test_adjacent_create_operations_never_overwrite_other_logbook_or_revisi_drafts(): void
    {
        $first = $this->createDraft(['topik' => 'Sesi satu', 'operation_id' => 'op-log-a']);
        $pathA = $first->lampiran_path;
        $second = $this->createDraft(['topik' => 'Sesi dua', 'operation_id' => 'op-log-b']);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame($pathA, $first->fresh()->lampiran_path);
        $this->assertSame('Sesi satu', $first->fresh()->topik);
        $this->assertSame(2, LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->where('jenis', LogbookEntry::JENIS_LOGBOOK)->count());

        $parent = $this->makeParentInRevisi();
        $rev1 = $this->createRevisiDraft($parent, ['operation_id' => 'op-rev-a']);
        $revPath = $rev1->lampiran_path;
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('lain.pdf'),
            'operation_id' => 'op-rev-b',
        ])->assertStatus(422)->assertJsonValidationErrors('parent_entry_id');
        $this->assertSame(1, LogbookEntry::where('parent_entry_id', $parent->id)->count());
        $this->assertSame($revPath, $rev1->fresh()->lampiran_path);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $parent->fresh()->status);
    }

    public function test_operation_id_retry_is_scoped_complete_and_consistent(): void
    {
        Notification::fake();
        $parent = $this->makeParentInRevisi();
        $payload = [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('rev.pdf'),
            'operation_id' => 'op-retry-rev-1',
        ];
        $first = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), $payload)
            ->assertCreated()->json();
        $second = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), $payload)
            ->assertOk()->assertJsonPath('reused', true)->json();

        $this->assertSame($first['entry_id'], $second['entry_id']);
        $this->assertSame(1, LogbookEntry::where('parent_entry_id', $parent->id)->count());
        foreach (['viewer_url', 'edit_url', 'pull_url', 'content_version', 'file_version'] as $key) {
            $this->assertArrayHasKey($key, $second);
        }

        // Operation id sama dengan induk berbeda -> konflik, bukan memakai/menimpa entri lain.
        $parentB = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 3,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk lain',
            'status' => LogbookEntry::STATUS_REVISI,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subHour(),
            'lampiran_path' => 'lampiran/lain.pdf',
        ]);
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), array_merge($payload, [
            'parent_entry_id' => $parentB->id,
        ]))->assertStatus(409);
        $this->assertSame(0, LogbookEntry::where('parent_entry_id', $parentB->id)->count());

        // Retry anotasi dengan operation_id sama idempoten; payload beda -> konflik.
        $draft = LogbookEntry::findOrFail($first['entry_id']);
        $annPayload = [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Satu anotasi idempoten.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'operation_id' => 'op-ann-1',
            'content_version' => 1,
            'file_version' => 1,
        ];
        $a1 = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $annPayload)
            ->assertCreated()->json();
        $a2 = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), $annPayload)
            ->assertOk()->json();
        $this->assertSame($a1['id'], $a2['id']);
        $this->assertSame(1, $draft->comments()->count());

        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), array_merge($annPayload, [
            'comment' => 'Payload berbeda dengan operation id sama.',
        ]))->assertStatus(409);
        $this->assertSame(1, $draft->comments()->count());
        Notification::assertNothingSent();
    }

    public function test_explicit_pdf_replacement_requires_matching_version(): void
    {
        $draft = $this->createDraft(['topik' => 'Ganti versi ketat']);
        $oldPath = $draft->lampiran_path;

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Ganti versi ketat',
            'content_version' => 99,
            'file_version' => (int) $draft->file_version,
            'lampiran' => $this->pdf('baru.pdf'),
        ])->assertStatus(409);
        $this->assertSame($oldPath, $draft->fresh()->lampiran_path);
        $this->assertSame(1, (int) $draft->fresh()->file_version);

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Ganti versi ketat',
            'content_version' => (int) $draft->content_version,
            'file_version' => (int) $draft->file_version,
            'lampiran' => $this->pdf('baru.pdf'),
        ])->assertOk();
        $this->assertNotSame($oldPath, $draft->fresh()->lampiran_path);
        $this->assertSame(2, (int) $draft->fresh()->file_version);
    }

    // ---------------------------------------------------------------- R6

    public function test_auto_card_uses_explicit_row_id_and_preserves_duplicate_text_rows(): void
    {
        $draft = $this->createDraft(['topik' => 'Relink eksplisit']);
        $row1 = $this->annotate($draft, 'Teks sama.', 1);
        $this->replacePdf($draft, 'versi2.pdf');
        $afterReplace = $draft->fresh()->riwayat_perbaikan;
        $this->assertCount(1, $afterReplace);
        $oldRowId = $afterReplace[0]['row_id'];
        $this->assertArrayNotHasKey('anotasi_comment_id', $afterReplace[0]);

        // Proyeksi publik menunjukkan tautan basi/kosong dan dua teks tetap ada.
        $proj = $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Relink eksplisit',
        ])->assertOk()->json();
        $this->assertFalse($proj['rows'][0]['tautan_valid']);
        $this->assertSame('none', $proj['rows'][0]['tautan_status']);
        $this->assertTrue($proj['rows'][0]['perlu_anotasi']);
        $this->assertSame('Teks sama.', $proj['rows'][0]['perbaikan']);

        // Tanpa penunjukan row_id: anotasi baru = kartu baru, baris lama tetap ada.
        $newNoRef = $this->annotate($draft, 'Teks sama.', 2, [
            'file_version' => (int) $draft->fresh()->file_version,
        ]);
        $rows = $draft->fresh()->riwayat_perbaikan;
        $this->assertCount(2, $rows);
        $this->assertSame($oldRowId, $rows[0]['row_id']);
        $this->assertArrayNotHasKey('anotasi_comment_id', $rows[0]);
        $this->assertNotSame($oldRowId, $newNoRef['row']['row_id']);
        $this->assertSame('Teks sama.', $rows[0]['perbaikan']);
        $this->assertSame('Teks sama.', $rows[1]['perbaikan']);

        // Relink eksplisit memakai row_id baris tak bertaut milik entri ini.
        $draft2 = $this->createDraft(['topik' => 'Relink kedua']);
        $this->annotate($draft2, 'Teks sama.', 1);
        $this->replacePdf($draft2, 'versi2b.pdf');
        $unlinkedId = $draft2->fresh()->riwayat_perbaikan[0]['row_id'];
        $relinked = $this->annotate($draft2, 'Teks sama.', 3, [
            'row_id' => $unlinkedId,
            'file_version' => (int) $draft2->fresh()->file_version,
        ]);
        $rows2 = $draft2->fresh()->riwayat_perbaikan;
        $this->assertCount(1, $rows2);
        $this->assertSame($unlinkedId, $rows2[0]['row_id']);
        $this->assertSame($relinked['id'], $rows2[0]['anotasi_comment_id']);
        $this->assertSame('Hal. 3', $rows2[0]['halaman']);

        // row_id yang sudah bertaut / tidak dikenal ditolak tanpa mutasi.
        $before = $draft2->comments()->count();
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft2), [
            'content_version' => (int) $draft2->fresh()->content_version,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Tautan ganda.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'row_id' => $unlinkedId,
            'file_version' => (int) $draft2->fresh()->file_version,
        ])->assertStatus(422);
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft2), [
            'content_version' => (int) $draft2->fresh()->content_version,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Row id palsu.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'row_id' => (string) Str::uuid(),
            'file_version' => (int) $draft2->fresh()->file_version,
        ])->assertStatus(422);
        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            'content_version' => (int) $draft->fresh()->content_version,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Row entri lain.',
            'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
            'row_id' => $unlinkedId,
            'file_version' => (int) $draft->fresh()->file_version,
        ])->assertStatus(422);
        $this->assertSame($before, $draft2->comments()->count());
    }

    public function test_row_identity_mismatch_and_duplicate_identity_rejected(): void
    {
        $draft = $this->createDraft(['topik' => 'Identitas baris']);
        $a = $this->annotate($draft, 'Anotasi A.', 1);
        $b = $this->annotate($draft, 'Anotasi B.', 2);

        $rows = $draft->fresh()->riwayat_perbaikan;
        $rows[0]['dosen_reply'] = 'Balasan privat A.';
        $rows[0]['dosen_reply_ack'] = true;
        $draft->update(['riwayat_perbaikan' => $rows]);

        // row_id milik A dipasangkan dengan anotasi milik B -> tolak, jangan pindahkan metadata.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Identitas baris',
            'riwayat_perbaikan' => [[
                'row_id' => $a['row']['row_id'],
                'anotasi_comment_id' => $b['id'],
                'perbaikan' => 'Tukar identitas.',
                'status' => 'Sudah',
            ]],
        ])->assertStatus(422);
        $after = collect($draft->fresh()->riwayat_perbaikan)->keyBy('row_id');
        $this->assertSame('Balasan privat A.', $after[$a['row']['row_id']]['dosen_reply']);
        $this->assertArrayNotHasKey('dosen_reply', $after[$b['row']['row_id']]);

        // Duplikat row_id / duplikat anotasi -> tolak, bukan digabung diam-diam.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Identitas baris',
            'riwayat_perbaikan' => [
                ['row_id' => $a['row']['row_id'], 'anotasi_comment_id' => $a['id'], 'perbaikan' => 'A.', 'status' => 'Sudah'],
                ['row_id' => $a['row']['row_id'], 'anotasi_comment_id' => $b['id'], 'perbaikan' => 'B.', 'status' => 'Sudah'],
            ],
        ])->assertStatus(422);
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Identitas baris',
            'riwayat_perbaikan' => [
                ['row_id' => $a['row']['row_id'], 'anotasi_comment_id' => $a['id'], 'perbaikan' => 'A.', 'status' => 'Sudah'],
                ['row_id' => $b['row']['row_id'], 'anotasi_comment_id' => $a['id'], 'perbaikan' => 'A lagi.', 'status' => 'Sudah'],
            ],
        ])->assertStatus(422);

        // Dua baris lama berbeda ID dengan isi identik tidak boleh dicollapse.
        $draft2 = $this->createDraft(['topik' => 'Tanpa collapse']);
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft2), [
            ...$this->versionsFor($draft2),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Tanpa collapse',
            'riwayat_perbaikan' => [
                ['row_id' => (string) Str::uuid(), 'halaman' => 'Hal. 1', 'komentar_dosen' => '', 'perbaikan' => 'Sama.', 'status' => 'Draf'],
                ['row_id' => (string) Str::uuid(), 'halaman' => 'Hal. 1', 'komentar_dosen' => '', 'perbaikan' => 'Sama.', 'status' => 'Draf'],
            ],
        ])->assertOk();
        $this->assertCount(2, $draft2->fresh()->riwayat_perbaikan);
    }

    public function test_text_conflict_blocks_submit_until_explicit_choice_syncs_both_sides(): void
    {
        $draft = $this->createDraft(['topik' => 'Konflik teks']);
        $ann = $this->annotate($draft, 'Teks anotasi.', 1, [
            'payload' => $this->w3cPayload('Teks anotasi.', 1),
            'comment' => null,
        ]);
        $rows = $draft->fresh()->riwayat_perbaikan;
        $rows[0]['perbaikan'] = 'Teks kartu.';
        $draft->update(['riwayat_perbaikan' => $rows]);

        $res = $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Konflik teks',
            'riwayat_perbaikan' => [$rows[0]],
        ])->assertOk()->json();
        $public = $res['rows'][0];
        $this->assertSame('Teks kartu.', $public['perbaikan']);
        $this->assertSame('Teks anotasi.', $public['anotasi_text']);
        $this->assertTrue($public['konflik_teks']);
        $this->assertTrue($public['tautan_valid']);
        $this->assertSame('Teks anotasi.', PdfComment::findOrFail($ann['id'])->comment);

        // Pull biasa tidak menyelesaikan konflik diam-diam.
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('pulled', 0);
        $this->assertSame('Teks kartu.', $draft->fresh()->riwayat_perbaikan[0]['perbaikan']);
        $this->assertSame('Teks anotasi.', PdfComment::findOrFail($ann['id'])->comment);

        // Kirim ditolak sebelum resolusi eksplisit.
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);

        // Pilih teks kartu secara eksplisit -> sinkron anotasi + payload, lalu kirim lolos.
        $row = $draft->fresh()->riwayat_perbaikan[0];
        $resolved = $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Konflik teks',
            'riwayat_perbaikan' => [array_merge($row, ['resolve_conflict' => 'card'])],
        ])->assertOk()->json();
        $this->assertFalse($resolved['rows'][0]['konflik_teks']);
        $comment = PdfComment::findOrFail($ann['id']);
        $this->assertSame('Teks kartu.', $comment->comment);
        $this->assertSame('Teks kartu.', $comment->payload['body'][0]['value'] ?? null);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertOk()->assertJsonPath('draft', false);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);

        // Pilihan teks anotasi pada draf lain.
        $draft2 = $this->createDraft(['topik' => 'Konflik pilih anotasi']);
        $ann2 = $this->annotate($draft2, 'Pilih teks anotasi.', 2);
        $rows2 = $draft2->fresh()->riwayat_perbaikan;
        $rows2[0]['perbaikan'] = 'Teks kartu lama.';
        $draft2->update(['riwayat_perbaikan' => $rows2]);
        $res2 = $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft2), [
            ...$this->versionsFor($draft2),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Konflik pilih anotasi',
            'riwayat_perbaikan' => [array_merge($rows2[0], ['resolve_conflict' => 'annotation'])],
        ])->assertOk()->json();
        $this->assertSame('Pilih teks anotasi.', $res2['rows'][0]['perbaikan']);
        $this->assertFalse($res2['rows'][0]['konflik_teks']);
        $this->assertSame('Pilih teks anotasi.', PdfComment::findOrFail($ann2['id'])->comment);
    }

    public function test_source_comment_requires_dosen_author_draft_type_and_correct_parent(): void
    {
        $parent = $this->makeParentInRevisi();
        $draft = $this->createRevisiDraft($parent);
        $ann = $this->annotate($draft, 'Tanggapan.', 2);

        $wrongType = $parent->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_CATATAN,
            'page_number' => 1,
            'comment' => 'Bukan file draft.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'row_id' => $ann['row']['row_id'],
                'anotasi_comment_id' => $ann['id'],
                'komentar_comment_id' => $wrongType->id,
                'perbaikan' => 'Tanggapan.',
                'status' => 'Sudah',
            ]],
            'submit' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $draft->fresh()->status);

        // Sumber sah: dosen + file draft + pada induk yang sama.
        $validSource = $parent->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 3,
            'comment' => 'Perbaiki metodologi.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), [
            ...$this->versionsFor($draft),
            'draft_id' => $draft->id,
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'row_id' => $ann['row']['row_id'],
                'anotasi_comment_id' => $ann['id'],
                'komentar_comment_id' => $validSource->id,
                'perbaikan' => 'Tanggapan.',
                'status' => 'Sudah',
            ]],
            'submit' => 1,
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
        $this->assertSame('Perbaiki metodologi.', $draft->fresh()->riwayat_perbaikan[0]['komentar_dosen']);
    }

    public function test_duplicate_unlinked_identical_rows_need_explicit_row_id_per_card(): void
    {
        $draft = $this->createDraft(['topik' => 'Duplikat teks tanpa tautan']);
        $this->annotate($draft, 'Teks kembar.', 1);
        $this->annotate($draft, 'Teks kembar.', 2);
        $this->assertCount(2, $draft->fresh()->riwayat_perbaikan);

        $this->replacePdf($draft, 'versi2.pdf');
        $rows = $draft->fresh()->riwayat_perbaikan;
        $this->assertCount(2, $rows);
        $ids = array_column($rows, 'row_id');
        $this->assertCount(2, array_unique($ids));

        // Autosave/reload mempertahankan kedua teks dan ID-nya.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Duplikat teks tanpa tautan',
            'riwayat_perbaikan' => $rows,
        ])->assertOk();
        $this->assertCount(2, $draft->fresh()->riwayat_perbaikan);

        // Tanpa row_id, anotasi baru menambah kartu baru (tidak menebak pasangan).
        $this->annotate($draft, 'Teks kembar.', 3, [
            'file_version' => (int) $draft->fresh()->file_version,
        ]);
        $this->assertCount(3, $draft->fresh()->riwayat_perbaikan);

        // row_id eksplisit menautkan tepat satu baris.
        $this->annotate($draft, 'Teks kembar.', 4, [
            'row_id' => $ids[1],
            'file_version' => (int) $draft->fresh()->file_version,
        ]);
        $after = collect($draft->fresh()->riwayat_perbaikan)->keyBy('row_id');
        $this->assertCount(3, $after);
        $this->assertEmpty($after[$ids[0]]['anotasi_comment_id'] ?? null);
        $this->assertNotEmpty($after[$ids[1]]['anotasi_comment_id'] ?? null);
        $this->assertSame('Teks kembar.', $after[$ids[0]]['perbaikan']);
        $this->assertSame('Teks kembar.', $after[$ids[1]]['perbaikan']);
    }

    public function test_submit_and_mutations_reject_malformed_stored_annotation_and_locked_entry(): void
    {
        $draft = $this->createDraft(['topik' => 'Payload tersimpan rusak']);
        $bad = $draft->comments()->create([
            'user_id' => $this->mhs->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'Payload rusak.',
            'payload' => [
                '@context' => 'http://www.w3.org/ns/anno.jsonld',
                'type' => 'Annotation',
                'body' => [['type' => 'TextualBody', 'value' => 'Payload rusak.']],
                'target' => ['type' => 'SpecificResource', 'source' => 'urn:test'],
            ],
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
        $draft->update(['riwayat_perbaikan' => [[
            'row_id' => (string) Str::uuid(),
            'halaman' => 'Hal. 1',
            'komentar_dosen' => '',
            'perbaikan' => 'Payload rusak.',
            'anotasi_comment_id' => $bad->id,
        ]]]);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versionsFor($draft))
            ->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');
        $this->assertSame(LogbookEntry::STATUS_DRAFT, $draft->fresh()->status);

        // Setelah entri terkirim, pull/remove ditolak dan tidak mengubah state.
        $draft2 = $this->createDraft(['topik' => 'Terkunci setelah kirim']);
        $ann = $this->annotate($draft2, 'Bukti final.', 1);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft2), $this->versionsFor($draft2))->assertOk();
        $fresh = $draft2->fresh();
        $this->actingAs($this->mhs)->postJson(route('logbook.annotations.pull', $fresh), $this->versionsFor($fresh))->assertForbidden();
        $this->actingAs($this->mhs)->deleteJson(route('logbook.remove-lampiran', $fresh), [
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
        ])->assertForbidden();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->fresh()->status);
        $this->assertNotNull($fresh->fresh()->lampiran_path);
        $this->assertNotNull(PdfComment::find($ann['id']));
    }
}
