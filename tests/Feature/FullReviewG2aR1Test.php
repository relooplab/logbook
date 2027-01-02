<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * G2a-R1 — perbaikan temuan review G2a:
 * F1 urutan versi klien (POST anotasi -> PUT memakai versi respons),
 * F4 gerbang localDirty, F6 dampak ganti PDF + versi URL PDF.
 */
class FullReviewG2aR1Test extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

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

        $this->dosen = User::create([
            'name' => 'Dosen G2aR1', 'email' => 'g2ar1-dosen-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nidn' => 'G2R'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->mhs = User::create([
            'name' => 'Mhs G2aR1', 'email' => 'g2ar1-mhs-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'G2R'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul G2aR1',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function pdf(string $name = 'draft.pdf'): UploadedFile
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

    private function makeDraft(string $topik = 'Topik G2aR1', array $extra = []): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Ringkasan awal.',
            'lampiran' => $this->pdf(),
            'operation_id' => 'g2ar1-draft-'.uniqid(),
        ], $extra))->assertCreated();

        return LogbookEntry::findOrFail($res->json('entry_id'));
    }

    private function annotate(LogbookEntry $entry, User $user, string $text, int $page = 2, array $extra = []): array
    {
        return $this->actingAs($user)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => $page,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
        ], $this->versions($entry), $extra))->assertCreated()->json();
    }

    private function configFromHtml(string $html): array
    {
        $this->assertMatchesRegularExpression('/<script type="application\/json" id="student-workspace-config">(.+?)<\/script>/s', $html);
        preg_match('/<script type="application\/json" id="student-workspace-config">(.+?)<\/script>/s', $html, $m);

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    private function addDosenRequest(LogbookEntry $e0, int $page, string $comment, string $note): array
    {
        $c = $this->annotate($e0, $this->dosen, $comment, $page, ['pos_x' => 0.30, 'pos_y' => 0.10, 'x2' => 0.45, 'y2' => 0.14]);
        $token = $this->actingAs($this->dosen)->getJson(route('logbook.review-data', $e0->id))->assertOk()->json('entry.review_token');
        $this->actingAs($this->dosen)->postJson(route('logbook.review-assessments.store', $e0->id), [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => $note,
            'source_comment_id' => $c['id'],
            'review_token' => $token,
        ])->assertOk();

        return $c;
    }

    private function parentWithRequiredRequest(): array
    {
        $e0 = $this->makeDraft('Topik revisi G2aR1');
        $this->annotate($e0, $this->mhs, 'Pertanyaan mahasiswa di tabel.', 12);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $e0), $this->versions($e0))->assertOk();
        $e0 = $e0->fresh();

        $this->addDosenRequest($e0, 12, 'Perbaiki satuan konsentrasi pada tabel.', 'Perbaiki satuan konsentrasi menjadi mol/L.');
        $token = $this->actingAs($this->dosen)->getJson(route('logbook.review-data', $e0->id))->assertOk()->json('entry.review_token');
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $e0->id), [
            'feedback_dosen' => 'Perbaiki satuan pada tabel.',
            'review_token' => $token,
        ])->assertOk();

        $request = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->orderBy('id')->firstOrFail();

        return [$e0->fresh(), $request];
    }

    public function test_f1_client_sequence_post_annotation_then_put_with_response_versions_and_stale_version_409(): void
    {
        [$parent, $request] = $this->parentWithRequiredRequest();

        $draftRes = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi-r1.pdf'),
        ])->assertCreated();
        $draft = LogbookEntry::findOrFail($draftRes->json('entry_id'));

        $before = $this->versions($draft);

        // 1) POST anotasi memakai versi sebelum mutasi.
        $annotation = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Satuan sudah diperbaiki menjadi mol/L.',
            'page_number' => 16,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
            'operation_id' => 'g2ar1-f1-'.uniqid(),
        ], $before))->assertCreated()->json();

        // 2) Klien wajib mengadopsi versi dari respons POST sebelum PUT berantai.
        $fromResponse = [
            'content_version' => (int) $annotation['content_version'],
            'file_version' => (int) $annotation['file_version'],
        ];
        $this->assertGreaterThan($before['content_version'], $fromResponse['content_version']);
        $this->assertSame($before['file_version'], $fromResponse['file_version']);

        $rows = [[
            'anotasi_comment_id' => $annotation['id'],
            'perbaikan' => 'Satuan sudah diperbaiki menjadi mol/L.',
            'status' => 'Sudah',
            'point_id' => $request->point_id,
            'review_request_id' => $request->id,
            'halaman' => 'Hal. 16',
        ]];

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $rows,
        ], $fromResponse))->assertOk();

        $bound = $draft->fresh()->riwayat_perbaikan[0];
        $this->assertSame((int) $annotation['id'], (int) $bound['anotasi_comment_id']);
        $this->assertSame((int) $request->point_id, (int) $bound['point_id']);
        $this->assertSame((int) $request->id, (int) $bound['review_request_id']);
        $this->assertSame('Sudah', $bound['status']);

        $mid = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draft))->assertOk()->json();
        $this->assertSame(1, $mid['summary']['answered']);

        // 3) Versi lama (sebelum POST) tetap ditolak 409: perilaku server tidak berubah.
        $stale = $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $rows,
        ], $before));
        $stale->assertStatus(409)->assertJsonPath('conflict', true);
        $this->assertSame((int) $annotation['id'], (int) $draft->fresh()->riwayat_perbaikan[0]['anotasi_comment_id']);
    }

    public function test_f4_blade_gate_mentions_unsaved_local_edit(): void
    {
        $create = $this->actingAs($this->mhs)->get(route('logbook.create'))->assertOk()->getContent();
        $this->assertStringContainsString('simpan atau batalkan perubahan yang belum tersimpan', $create);
        $this->assertStringContainsString('localDirty', $create);

        $draft = $this->makeDraft('Topik gate G2aR1');
        $rev = $this->actingAs($this->mhs)->get(route('logbook.create', ['draft_id' => $draft->id]))->assertOk()->getContent();
        $this->assertStringContainsString('simpan atau batalkan perubahan yang belum tersimpan', $rev);
        $this->assertStringContainsString('localDirty', $rev);
    }

    public function test_f6_replace_pdf_impact_template_and_pdf_url_version_query(): void
    {
        $draft = $this->makeDraft('Topik dampak G2aR1');
        $html = $this->actingAs($this->mhs)->get(route('logbook.create', ['draft_id' => $draft->id]))->assertOk()->getContent();
        $config = $this->configFromHtml($html);
        $this->assertStringContainsString('v=1', $config['viewer']['urls']['pdf']);
        $this->assertStringContainsString('data-file-replace', $html);
        $this->assertStringContainsString('Mengganti PDF dengan', $html);
        $this->assertStringContainsString('Perlu anotasi', $html);
        $this->assertStringContainsString('melepas tautan serta koordinat lama', $html);

        // Ganti PDF menaikkan file_version dan URL PDF ikut versi baru (anti-cache).
        $this->annotate($draft, $this->mhs, 'Catatan versi satu.', 2);
        $beforeReplace = $draft->fresh();
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik dampak G2aR1',
            'lampiran' => $this->pdf('pengganti.pdf'),
        ], $this->versions($beforeReplace)))->assertOk();
        $this->assertSame(2, (int) $draft->fresh()->file_version);

        $html2 = $this->actingAs($this->mhs)->get(route('logbook.create', ['draft_id' => $draft->id]))->assertOk()->getContent();
        $config2 = $this->configFromHtml($html2);
        $this->assertStringContainsString('v=2', $config2['viewer']['urls']['pdf']);
    }
}
