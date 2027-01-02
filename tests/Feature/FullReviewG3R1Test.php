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
 * G3-R1 J2: satu ringkasan domain yang sama untuk semua peran, tanpa metrik
 * perbaikan palsu di logbook progres, tanpa tombol "Pakai pesan ini" bagi
 * pengguna tanpa form/handler, dan tanpa membocorkan penilaian privat.
 */
class FullReviewG3R1Test extends TestCase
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
            'name' => 'Dosen G3R1', 'email' => 'g3r1-dosen-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nidn' => 'G3R'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->mhs = User::create([
            'name' => 'Mhs G3R1', 'email' => 'g3r1-mhs-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'G3R'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul G3R1',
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

    private function makeDraft(string $topik = 'Topik G3R1'): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Ringkasan awal.',
            'lampiran' => $this->pdf(),
            'operation_id' => 'g3r1-draft-'.uniqid(),
        ])->assertCreated();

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

    private function makeRevisionWithTwoResponses(): array
    {
        $e0 = $this->makeDraft('Topik revisi G3R1');
        $studentAnn = $this->annotate($e0, $this->mhs, 'Pertanyaan mahasiswa di tabel.', 12);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $e0), $this->versions($e0))->assertOk();
        $e0 = $e0->fresh();

        $this->addDosenRequest($e0, 12, 'Perbaiki satuan konsentrasi pada tabel.', 'Perbaiki satuan konsentrasi menjadi mol/L.');
        $this->addDosenRequest($e0, 12, 'Cantumkan sumber data pada tabel.', 'Cantumkan sumber untuk setiap kolom tabel.');
        $token = $this->actingAs($this->dosen)->getJson(route('logbook.review-data', $e0->id))->assertOk()->json('entry.review_token');
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $e0->id), [
            'feedback_dosen' => 'Perbaiki satuan dan sumber data tabel.',
            'review_token' => $token,
        ])->assertOk();
        $e0 = $e0->fresh();
        $requests = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->orderBy('id')->get();

        $r1 = LogbookEntry::findOrFail($this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $e0->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi.pdf'),
        ])->assertCreated()->json('entry_id'));

        $a1 = $this->annotate($r1, $this->mhs, 'Satuan sudah diperbaiki menjadi mmol/L.', 16);
        $a2 = $this->annotate($r1, $this->mhs, 'Sumber sudah ditambahkan untuk sebagian sampel.', 16);
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                [
                    'anotasi_comment_id' => $a1['id'],
                    'perbaikan' => 'Satuan sudah diperbaiki menjadi mmol/L.',
                    'status' => 'Sudah',
                    'point_id' => $requests[0]->point_id,
                    'review_request_id' => $requests[0]->id,
                    'halaman' => 'Hal. 16',
                ],
                [
                    'anotasi_comment_id' => $a2['id'],
                    'perbaikan' => 'Sumber sudah ditambahkan untuk sebagian sampel.',
                    'status' => 'Sebagian',
                    'point_id' => $requests[1]->point_id,
                    'review_request_id' => $requests[1]->id,
                    'halaman' => 'Hal. 16',
                ],
            ],
        ], $this->versions($r1)))->assertOk();

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r1), $this->versions($r1))->assertOk();
        $r1 = $r1->fresh();

        // Status dikirim kini dibersihkan; tanam sebagai data lama untuk tes klaim.
        $legacyRows = $r1->riwayat_perbaikan;
        foreach ($legacyRows as $i => $row) {
            if ((int) ($row['anotasi_comment_id'] ?? 0) === (int) $a1['id']) {
                $legacyRows[$i]['status'] = 'Sudah';
            } elseif ((int) ($row['anotasi_comment_id'] ?? 0) === (int) $a2['id']) {
                $legacyRows[$i]['status'] = 'Sebagian';
            }
        }
        $r1->update(['riwayat_perbaikan' => $legacyRows]);
        $r1 = $r1->fresh();

        return [$e0, $r1, $requests, $a1, $a2, $studentAnn];
    }

    public function test_logbook_progres_mahasiswa_menampilkan_jumlah_catatan_tanpa_persen_atau_tombol_pakai_pesan(): void
    {
        $entry = $this->makeDraft('Logbook progres');
        $this->annotate($entry, $this->mhs, 'Catatan progres pertama.', 1);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry), $this->versions($entry))->assertOk();

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $entry->fresh()))
            ->assertOk()
            ->assertSee('data-student-note', false)
            ->assertSee('Catatan progres pertama.')
            ->assertDontSee('diperbaiki')
            ->assertDontSee('data-jawaban-row=', false)
            ->assertDontSee('Pakai pesan ini')
            ->assertDontSee('class="use-last-feedback', false)
            ->getContent();
        $this->assertDoesNotMatchRegularExpression('/\d\s*%/', strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html)));
        $this->assertStringNotContainsString('data-review-domain-summary', $html);
    }

    public function test_revisi_ringkasan_konsisten_dan_tanpa_kebocoran_privat_serta_tombol_untuk_mahasiswa(): void
    {
        [$e0, $r1, $requests, $a1, $a2] = $this->makeRevisionWithTwoResponses();

        // Penilaian privat reviewer: Tinjau nanti + catatan privat.
        $token = $this->actingAs($this->dosen)->getJson(route('logbook.review-data', $r1->id))->assertOk()->json('entry.review_token');
        $this->actingAs($this->dosen)->postJson(route('logbook.review-assessments.store', $r1->id), [
            'decision' => LogbookReviewAssessment::DECISION_TINJAU_NANTI,
            'note' => 'Tinjau nanti setelah data lapangan lengkap.',
            'point_id' => $requests[0]->point_id,
            'review_token' => $token,
        ])->assertOk();

        $studentHtml = $this->actingAs($this->mhs)->get(route('logbook.show', $r1))
            ->assertOk()
            ->assertSee('data-jawaban-row="1"', false)
            ->assertSee('Ditandai: Sebagian')
            ->assertDontSee('data-unanswered-request', false)
            ->assertDontSee('diterima dosen')
            ->assertDontSee('Tinjau nanti setelah data lapangan lengkap.')
            ->assertDontSee('Pakai pesan ini')
            ->assertDontSee('class="use-last-feedback', false)
            ->assertDontSee('dari 2 diperbaiki')
            ->getContent();
        $this->assertStringNotContainsString('data-review-domain-summary', $studentHtml);

        $dosenHtml = $this->actingAs($this->dosen)->get(route('logbook.show', $r1))
            ->assertOk()
            ->assertSee('Ditandai: Sudah')
            ->assertSee('Ditandai: Sebagian')
            ->assertDontSee('Pakai pesan ini')
            ->getContent();
        $this->assertStringContainsString('id="review-workspace-root"', $dosenHtml);

        // Fallback reviewer yang sah tetap punya tombol lama + form target.
        $fallback = (string) $this->actingAs($this->dosen)->view('logbook.show', [
            'logbook' => $r1,
            'draftPdf' => null,
            'catatanPdf' => null,
            'templates' => collect(),
            'lastFeedback' => null,
            'otherPendingRevisions' => collect(),
            'reviewDraft' => null,
            'reviewWorkspace' => null,
            'reviewSummary' => ['mode' => 'revision', 'required' => 2, 'answered' => 2, 'claims_sudah' => 1, 'claims_sebagian' => 1, 'claims_belum' => 0],
            'reviewMatrix' => null,
            'reviewIsReviewer' => true,
            'lecturerDetail' => app(\App\Support\Logbook\LecturerDetailPresenter::class)->data($r1, $this->dosen, [], [], collect()),
        ]);
        $this->assertStringContainsString('id="feedback_dosen"', $fallback);
    }

    public function test_sumber_baris_tidak_memakai_anotasi_mahasiswa_atau_kecocokan_teks(): void
    {
        [, $r1] = $this->makeRevisionWithTwoResponses();
        // Dosen punya komentar dengan teks identik; baris hanya menunjuk anotasi
        // mahasiswa (anotasi_comment_id), bukan komentar_comment_id.
        $sameText = 'Perbaiki satuan konsentrasi pada tabel.';
        $dosenComment = PdfComment::create([
            'logbook_entry_id' => $r1->parent_entry_id,
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 12,
            'comment' => $sameText,
            'resolution_status' => PdfComment::STATUS_OPEN,
        ]);
        $mhsComment = PdfComment::where('logbook_entry_id', $r1->id)->where('user_id', $this->mhs->id)->firstOrFail();
        $rows = $r1->fresh()->riwayat_perbaikan;
        $rows[0]['anotasi_comment_id'] = $mhsComment->id;
        $rows[0]['komentar_comment_id'] = null;
        $rows[0]['komentar_dosen'] = $sameText;
        $r1->update(['riwayat_perbaikan' => $rows]);

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $r1->fresh()))
            ->assertOk()
            ->getContent();
        // Tidak ada chip sumber yang dipasangkan lewat anotasi mahasiswa/teks.
        $this->assertStringNotContainsString('Anotasi: Baru', $html);
        $this->assertStringNotContainsString('Anotasi: Selesai', $html);
        $this->assertNotNull($dosenComment);
    }
}
