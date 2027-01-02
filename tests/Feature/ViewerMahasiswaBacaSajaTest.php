<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Services\Logbook\ReviewRoundService;
use App\Support\Logbook\StudentPdfViewerPresenter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Viewer PDF mahasiswa baca saja: readOnly dihitung server, permintaan dosen
 * yang sudah terbit tampil, penilaian draf/internal tidak pernah bocor.
 */
class ViewerMahasiswaBacaSajaTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $dosenLain;

    private User $admin;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        Storage::fake('local');
        Notification::fake();

        foreach (['admin', 'system_admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = $this->makeUser('Dosen Viewer Baca', 'dosen');
        $this->dosenLain = $this->makeUser('Dosen Lain Viewer Baca', 'dosen');
        $this->mhs = $this->makeUser('Mahasiswa Viewer Baca', 'mahasiswa');
        $this->admin = $this->makeUser('Admin Viewer Baca', 'admin');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosenLain->id,
            'judul_ta' => 'Judul Viewer Baca Saja',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function makeUser(string $name, string $role): User
    {
        $suffix = substr(md5(uniqid('', true)), 0, 8);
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

    private function pdf(string $name = 'dokumen.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 100, 'application/pdf');
    }

    private function versions(LogbookEntry $entry): array
    {
        $fresh = $entry->fresh();

        return [
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
        ];
    }

    private function makeEntry(array $overrides = []): LogbookEntry
    {
        $path = 'lampiran/viewer-'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n% viewer\n");

        return LogbookEntry::create(array_merge([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik Viewer Baca',
            'progres_kendala' => 'Progres viewer baca.',
            'status' => LogbookEntry::STATUS_DRAFT,
            'submitted_at' => null,
            'lampiran_path' => $path,
            'lampiran_original_name' => 'viewer.pdf',
            'content_version' => 1,
            'file_version' => 1,
        ], $overrides));
    }

    private function annotate(LogbookEntry $entry, User $user, string $text, int $page = 3, array $coords = [0.1, 0.2, 0.3, 0.4]): array
    {
        return $this->actingAs($user)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => $page,
            'pos_x' => $coords[0],
            'pos_y' => $coords[1],
            'x2' => $coords[2],
            'y2' => $coords[3],
        ], $this->versions($entry)))->assertCreated()->json();
    }

    private function makeSubmittedLogbook(
        string $topik = 'Topik Submitted Viewer',
        string $studentNote = 'Catatan awal mahasiswa.',
        int $page = 1,
        array $coords = [0.1, 0.2, 0.3, 0.4]
    ): LogbookEntry {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Ringkasan awal.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf(),
        ])->assertCreated();
        $entry = LogbookEntry::findOrFail($res->json('entry_id'));
        $this->annotate($entry, $this->mhs, $studentNote, $page, $coords);
        $entry->refresh();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry->id), array_merge([
            'confirm_new_despite_revision' => 1,
        ], $this->versions($entry)))->assertOk();

        return $entry->fresh();
    }

    private function freshToken(LogbookEntry $entry, User $user): string
    {
        return $this->actingAs($user)->getJson(route('logbook.review-data', $entry->id))
            ->assertOk()->json('entry.review_token');
    }

    private function assertViewerReadOnly(LogbookEntry $entry, User $user, bool $expected, array $query = []): TestResponse
    {
        $url = route('logbook.pdf-viewer', array_merge(['logbook' => $entry->id], $query));
        $response = $this->actingAs($user)->get($url);
        $response->assertOk();
        $response->assertSee('readOnly: '.($expected ? 'true' : 'false'), false);

        return $response;
    }

    public function test_read_only_true_untuk_mahasiswa_pada_entri_terkirim_revisi_dan_disetujui(): void
    {
        foreach ([
            LogbookEntry::STATUS_SUBMITTED,
            LogbookEntry::STATUS_REVISI,
            LogbookEntry::STATUS_APPROVED,
        ] as $index => $status) {
            $entry = $this->makeEntry([
                'sesi_ke' => $index + 1,
                'status' => $status,
                'submitted_at' => now()->subDay(),
                'reviewed_at' => in_array($status, [LogbookEntry::STATUS_REVISI, LogbookEntry::STATUS_APPROVED], true)
                    ? now()->subHours(2) : null,
            ]);

            $this->assertViewerReadOnly($entry, $this->mhs, true);
            $this->assertTrue(app(StudentPdfViewerPresenter::class)->configFor($entry, $this->mhs)['readOnly']);
        }
    }

    public function test_read_only_false_untuk_draf_sendiri_termasuk_wizard(): void
    {
        $draft = $this->makeEntry();
        $this->assertViewerReadOnly($draft, $this->mhs, false, ['from' => 'create-logbook']);

        $parent = $this->makeEntry([
            'sesi_ke' => 2,
            'status' => LogbookEntry::STATUS_REVISI,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subHour(),
        ]);
        $revisi = $this->makeEntry([
            'jenis' => LogbookEntry::JENIS_REVISI,
            'parent_entry_id' => $parent->id,
            'sesi_ke' => null,
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'submitted_at' => null,
        ]);

        $this->assertViewerReadOnly($draft, $this->mhs, false);
        $this->assertViewerReadOnly($revisi, $this->mhs, false, ['from' => 'create-revisi']);
    }

    public function test_read_only_false_untuk_dosen_dan_admin(): void
    {
        $submitted = $this->makeEntry([
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now()->subDay(),
        ]);
        $approved = $this->makeEntry([
            'sesi_ke' => 2,
            'status' => LogbookEntry::STATUS_APPROVED,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subHour(),
        ]);

        $presenter = app(StudentPdfViewerPresenter::class);
        $dosenSubmitted = $presenter->configFor($submitted, $this->dosen);
        $dosenApproved = $presenter->configFor($approved, $this->dosen);
        $adminSubmitted = $presenter->configFor($submitted, $this->admin);
        $this->assertFalse($dosenSubmitted['readOnly']);
        $this->assertSame([], $dosenSubmitted['requests']);
        $this->assertFalse($dosenApproved['readOnly']);
        $this->assertSame([], $dosenApproved['requests']);
        $this->assertFalse($adminSubmitted['readOnly']);
        $this->assertSame([], $adminSubmitted['requests']);

        // Dosen non-reviewer/riwayat tetap viewer lama dan tidak baca saja.
        $this->assertViewerReadOnly($approved, $this->dosen, false);
    }

    public function test_dosen_dan_admin_tidak_memanggil_projection_untuk_permintaan(): void
    {
        $submitted = $this->makeEntry([
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now()->subDay(),
        ]);

        $this->mock(ReviewRoundService::class, function ($mock) {
            $mock->shouldNotReceive('projection');
        });

        $presenter = app(StudentPdfViewerPresenter::class);
        $dosen = $presenter->configFor($submitted, $this->dosen);
        $admin = $presenter->configFor($submitted, $this->admin);
        $this->assertSame([], $dosen['requests']);
        $this->assertSame([], $admin['requests']);
    }

    public function test_permintaan_terbit_tampil_di_data_viewer_sedangkan_penilaian_draf_tidak(): void
    {
        $entry = $this->makeSubmittedLogbook(
            'Topik Permintaan Terbit',
            'Catatan mahasiswa yang dirujuk.',
            3,
            [0.12, 0.23, 0.34, 0.45]
        );
        $studentNoteId = (int) collect($entry->riwayat_perbaikan)->first()['anotasi_comment_id'];

        $assessmentNote = 'Perbaiki analisis pada bagian yang ditandai dosen.';
        app(ReviewRoundService::class)->saveAssessment($entry->fresh(), $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => $assessmentNote,
            'source_comment_id' => $studentNoteId,
        ]);

        // Penilaian draf saja belum menjadi permintaan terbit.
        $before = app(StudentPdfViewerPresenter::class)->configFor($entry->fresh(), $this->mhs);
        $this->assertSame([], $before['requests']);
        $beforeHtml = $this->assertViewerReadOnly($entry->fresh(), $this->mhs, true)->getContent();
        $this->assertStringNotContainsString($assessmentNote, $beforeHtml);
        $this->assertSame(0, LogbookReviewRequest::where('logbook_entry_id', $entry->id)->count());

        // Terbitkan lewat jalur nyata: penilaian menjadi permintaan perbaikan.
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $entry->id), [
            'feedback_dosen' => 'Silakan perbaiki seluruh bagian sesuai catatan pada dokumen.',
            'review_token' => $this->freshToken($entry, $this->dosen),
        ])->assertOk();

        $entry = $entry->fresh();
        $requests = LogbookReviewRequest::where('logbook_entry_id', $entry->id)->orderBy('id')->get();
        $this->assertCount(1, $requests);
        $this->assertSame($assessmentNote, $requests[0]->text_snapshot);

        $after = app(StudentPdfViewerPresenter::class)->configFor($entry, $this->mhs);
        $this->assertTrue($after['readOnly']);
        $this->assertCount(1, $after['requests']);
        $item = $after['requests'][0];
        $this->assertSame($assessmentNote, $item['text']);
        $this->assertSame(3, $item['page_number']);
        $this->assertSame($this->dosen->name, $item['author_name']);
        $this->assertSame('Catatan mahasiswa yang dirujuk.', $item['student_note']);
        $this->assertSame(0.12, $item['location']['x1']);
        $this->assertTrue($item['location_available']);

        $html = $this->assertViewerReadOnly($entry, $this->mhs, true)->getContent();
        $this->assertStringContainsString($assessmentNote, $html);
        $this->assertStringContainsString($this->dosen->name, $html);
        $this->assertStringContainsString('Catatan mahasiswa yang dirujuk.', $html);
    }

    public function test_draf_revisi_mahasiswa_tetap_bisa_menandai_dan_melihat_permintaan_terbit(): void
    {
        $parent = $this->makeSubmittedLogbook('Topik Induk Permintaan');
        $feedback = 'Perbaiki pembahasan hasil pengujian pada dokumen revisi.';
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $parent->id), [
            'feedback_dosen' => $feedback,
            'review_token' => $this->freshToken($parent, $this->dosen),
        ])->assertOk();

        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi-draft.pdf'),
        ])->assertCreated();
        $draft = LogbookEntry::findOrFail($res->json('entry_id'));

        $data = app(StudentPdfViewerPresenter::class)->configFor($draft->fresh(), $this->mhs);
        $this->assertFalse($data['readOnly']);
        $this->assertCount(1, $data['requests']);
        $this->assertSame($feedback, $data['requests'][0]['text']);

        $html = $this->assertViewerReadOnly($draft, $this->mhs, false, ['from' => 'create-revisi'])->getContent();
        $this->assertStringContainsString($feedback, $html);
    }

    public function test_instruksi_ganda_dinormalisasi_di_presenter(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Instruksi Ganda');
        $feedback = 'Catatan awal permintaan.';
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $entry->id), [
            'feedback_dosen' => $feedback,
            'review_token' => $this->freshToken($entry, $this->dosen),
        ])->assertOk();

        $request = \App\Models\LogbookReviewRequest::where('logbook_entry_id', $entry->id)
            ->latest('id')
            ->firstOrFail();
        $request->update(['instruction' => 'Instruksi: Instruksi: Perbaiki satuan debit pada tabel 2.']);

        $data = app(StudentPdfViewerPresenter::class)->configFor($entry->fresh(), $this->mhs);
        $this->assertCount(1, $data['requests']);
        $this->assertSame('Perbaiki satuan debit pada tabel 2.', $data['requests'][0]['instruction']);

        $html = $this->assertViewerReadOnly($entry->fresh(), $this->mhs, true)->getContent();
        $this->assertStringNotContainsString('Instruksi: Instruksi:', $html);
        $this->assertStringContainsString('Perbaiki satuan debit pada tabel 2.', $html);

        // Instruksi yang sama dengan teks permintaan tidak ditampilkan lagi.
        $request->update(['instruction' => 'Instruksi: '.$feedback]);
        $same = app(StudentPdfViewerPresenter::class)->configFor($entry->fresh(), $this->mhs);
        $this->assertNull($same['requests'][0]['instruction']);
    }

    public function test_permintaan_umum_tanpa_lokasi_tampil_tanpa_target_gulir(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Permintaan Umum');
        $feedback = 'Perbaiki pembahasan hasil pengujian secara menyeluruh.';
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $entry->id), [
            'feedback_dosen' => $feedback,
            'review_token' => $this->freshToken($entry, $this->dosen),
        ])->assertOk();

        $data = app(StudentPdfViewerPresenter::class)->configFor($entry->fresh(), $this->mhs);
        $this->assertCount(1, $data['requests']);
        $item = $data['requests'][0];
        $this->assertSame($feedback, $item['text']);
        $this->assertNull($item['page_number']);
        $this->assertNull($item['location']);
        $this->assertFalse($item['location_available']);
        $this->assertTrue($item['is_general']);
        $this->assertSame($this->dosen->name, $item['author_name']);

        $html = $this->assertViewerReadOnly($entry->fresh(), $this->mhs, true)->getContent();
        $this->assertStringContainsString($feedback, $html);
    }

    public function test_mahasiswa_tidak_bisa_mengubah_status_atau_menandai_entri_terkirim(): void
    {
        foreach ([LogbookEntry::STATUS_SUBMITTED, LogbookEntry::STATUS_REVISI, LogbookEntry::STATUS_APPROVED] as $i => $status) {
            $entry = $this->makeEntry(['sesi_ke' => $i + 1, 'status' => $status, 'submitted_at' => now()->subDay()]);
            $comment = PdfComment::create([
                'logbook_entry_id' => $entry->id,
                'user_id' => $this->dosen->id,
                'file_type' => PdfComment::FILE_TYPE_DRAFT,
                'comment' => 'Komentar terbit.',
                'page_number' => 1,
                'pos_x' => 0.1,
                'pos_y' => 0.1,
                'published_at' => now(),
            ])->fresh();

            $this->actingAs($this->mhs)->postJson('/pdf-comments/'.$comment->id.'/resolve')->assertForbidden();
            $this->assertSame($comment->resolution_status, $comment->fresh()->resolution_status);

            foreach ([PdfComment::FILE_TYPE_DRAFT, PdfComment::FILE_TYPE_CATATAN] as $type) {
                $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
                    'file_type' => $type, 'comment' => 'Tidak boleh.', 'page_number' => 1,
                    'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
                ], $this->versions($entry)))->assertForbidden();
            }
            $this->assertSame(1, $entry->comments()->count());
        }
    }
}
