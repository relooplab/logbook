<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Balasan dosen yang terbit sebagai `instruction` pada
 * logbook_review_requests harus terlihat mahasiswa pada baris jawaban
 * (halaman detail) dan daftar permintaan revisi (Blade/React).
 */
class BalasanDosenMahasiswaTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $dosen2;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Storage::fake('local');
        Notification::fake();

        foreach (['admin', 'system_admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = $this->makeUser('Dosen Balasan', 'dosen', ['nidn' => 'BLS'.substr(md5(uniqid()), 0, 8)]);
        $this->dosen2 = $this->makeUser('Dosen Balasan Dua', 'dosen', ['nidn' => 'BLS'.substr(md5(uniqid()), 0, 8)]);
        $this->mhs = $this->makeUser('Mhs Balasan', 'mahasiswa', ['nim' => 'BLS'.substr(md5(uniqid()), 0, 8)]);
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'judul_ta' => 'Judul Balasan Dosen',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function makeUser(string $name, string $role, array $extra = []): User
    {
        $user = User::create(array_merge([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid().'@test.com',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
        ], $extra));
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

    private function annotate(LogbookEntry $entry, User $user, string $text, int $page = 5, array $coords = [0.1, 0.2, 0.4, 0.3]): array
    {
        return $this->actingAs($user)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => $page,
            'pos_x' => $coords[0], 'pos_y' => $coords[1], 'x2' => $coords[2], 'y2' => $coords[3],
        ], $this->versions($entry)))->assertCreated()->json();
    }

    private function project(LogbookEntry $entry, User $user): array
    {
        return $this->actingAs($user)->getJson(route('logbook.review-data', $entry->id))->assertOk()->json();
    }

    private function freshToken(LogbookEntry $entry, User $user): string
    {
        return $this->project($entry, $user)['entry']['review_token'];
    }

    private function makeSubmittedLogbook(string $topik): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Ringkasan awal.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf(),
        ])->assertCreated();
        $entry = LogbookEntry::findOrFail($res->json('entry_id'));

        $this->annotate($entry, $this->mhs, 'Pertanyaan mahasiswa awal.', 5);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry->id), array_merge([
            'confirm_new_despite_revision' => 1,
        ], $this->versions($entry)))->assertOk();

        return $entry->fresh();
    }

    private function requestRevisi(LogbookEntry $entry, User $actor, string $feedback): TestResponse
    {
        return $this->actingAs($actor)->postJson(route('logbook.request-revisi', $entry->id), [
            'feedback_dosen' => $feedback,
            'review_token' => $this->freshToken($entry, $actor),
        ]);
    }

    private function assess(LogbookEntry $entry, array $payload): TestResponse
    {
        return $this->actingAs($this->dosen)->postJson(route('logbook.review-assessments.store', $entry->id), array_merge([
            'review_token' => $this->freshToken($entry, $this->dosen),
        ], $payload));
    }

    /**
     * Jawaban revisi mahasiswa dibuat lewat endpoint HTTP; opsi request
     * mengikat baris ke review_request_id (point_id bisa disertakan atau tidak).
     */
    private function createRevisionWithAnswers(LogbookEntry $parent, array $answers): LogbookEntry
    {
        $draftRes = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi.pdf'),
        ])->assertCreated();
        $revision = LogbookEntry::findOrFail($draftRes->json('entry_id'));

        $rows = [];
        foreach ($answers as $i => $answer) {
            $x = 0.1 + ($i * 0.05);
            $annotation = $this->annotate($revision, $this->mhs, $answer['text'], $answer['page'] ?? 2, [$x, 0.2, $x + 0.2, 0.3]);
            $row = $annotation['row'];
            $row['perbaikan'] = $answer['text'];
            $row['status'] = 'Sudah';
            if (! empty($answer['request'])) {
                $row['review_request_id'] = (int) $answer['request']->id;
                if (($answer['with_point'] ?? false) === true) {
                    $row['point_id'] = (int) $answer['request']->point_id;
                }
            }
            $rows[] = $row;
        }

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $revision->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $rows,
        ], $this->versions($revision)))->assertOk();

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $revision->id), $this->versions($revision))
            ->assertOk();

        return $revision->fresh();
    }

    private function rowArticle(string $html, string $answerText): string
    {
        preg_match_all('/<article\b[^>]*data-jawaban-row="[^"]*"[^>]*>.*?<\/article>/s', $html, $matches);
        foreach ($matches[0] ?? [] as $article) {
            if (str_contains($article, $answerText)) {
                return $article;
            }
        }
        $this->fail('Baris jawaban tidak ditemukan untuk teks: '.$answerText);
    }

    private function requestCard(string $html, int $requestId): string
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query('//*[@data-request-id="'.$requestId.'"]');
        $this->assertGreaterThan(0, $nodes->length, 'Elemen data-request-id tidak ditemukan: '.$requestId);

        return (string) $dom->saveHTML($nodes->item(0));
    }

    private function createDraftAfter(LogbookEntry $parent): int
    {
        return (int) $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('lanjutan.pdf'),
        ])->assertCreated()->json('entry_id');
    }

    public function test_balasan_dosen_tampil_di_detail_setelah_minta_revisi_dan_tidak_bocor_sebelum_dikirim(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Balasan Tampil');
        $this->annotate($e0, $this->dosen, 'Komentar awal dosen.', 6);
        $this->requestRevisi($e0, $this->dosen, 'Mohon perbaiki komentar dosen pada dokumen ini.')->assertOk();
        $req = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->whereNotNull('source_comment_id')->firstOrFail();

        $r1 = $this->createRevisionWithAnswers($e0, [[
            'text' => 'Jawaban mahasiswa sudah diperbaiki.',
            'page' => 2,
            'request' => $req,
            'with_point' => true,
        ]]);
        $balasan = 'Masih ada kekurangan pada pembahasan, lengkapi analisisnya.';

        $this->assess($r1, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'review_request_id' => $req->id,
            'note' => $balasan,
        ])->assertOk();

        // Penilaian internal tersimpan, tetapi belum boleh terlihat mahasiswa.
        $this->assertDatabaseHas('logbook_review_assessments', [
            'logbook_entry_id' => $r1->id,
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => $balasan,
        ]);
        $before = $this->actingAs($this->mhs)->get(route('logbook.show', $r1))->assertOk();
        $before->assertDontSee($balasan, false);
        $before->assertDontSee('data-jawaban-instruction', false);
        $this->assertStringNotContainsString($balasan, json_encode($this->project($r1, $this->mhs)));

        $this->requestRevisi($r1, $this->dosen, 'Lengkapi pembahasan sesuai balasan pada baris jawaban.')->assertOk();
        $newReq = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame($balasan, $newReq->instruction);
        $this->assertSame('Komentar awal dosen.', $newReq->text_snapshot);
        $this->assertNotNull($newReq->published_at);

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $r1))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, $balasan));
        $article = $this->rowArticle($html, 'Jawaban mahasiswa sudah diperbaiki.');
        $this->assertStringContainsString($balasan, $article);
        $this->assertStringContainsString('Balasan Dosen', $article);
        $this->assertStringContainsString('data-jawaban-bubble-time', $article);
        $this->assertMatchesRegularExpression('/Balasan Dosen\s*<span[^>]*data-jawaban-bubble-time[^>]*>[^<]+<\/span>/s', $article);
        $this->assertStringNotContainsString('Belum ada balasan dosen', $article);
        $this->assertStringNotContainsString('Sudah ditindaklanjuti', $article);
    }

    public function test_baris_tanpa_point_id_memakai_point_dari_review_request_id(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Tanpa Point');
        $this->annotate($e0, $this->dosen, 'Komentar awal tanpa point baris.', 5);
        $this->requestRevisi($e0, $this->dosen, 'Mohon perbaiki komentar awal pada dokumen ini.')->assertOk();
        $req = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->whereNotNull('source_comment_id')->firstOrFail();

        $r1 = $this->createRevisionWithAnswers($e0, [[
            'text' => 'Jawaban tanpa point_id.',
            'page' => 2,
            'request' => $req,
            'with_point' => false,
        ]]);

        // Simulasikan baris lama: hanya review_request_id, point_id tidak tersimpan.
        $rows = $r1->fresh()->riwayat_perbaikan;
        unset($rows[0]['point_id']);
        $r1->update(['riwayat_perbaikan' => $rows]);
        $stored = $r1->fresh()->riwayat_perbaikan[0];
        $this->assertArrayNotHasKey('point_id', $stored);
        $this->assertSame((int) $req->id, (int) $stored['review_request_id']);

        $balasan = 'Balasan dosen untuk baris tanpa point_id.';
        $this->assess($r1, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'review_request_id' => $req->id,
            'note' => $balasan,
        ])->assertOk();
        $this->requestRevisi($r1, $this->dosen, 'Lengkapi kembali jawaban tanpa point_id ini.')->assertOk();

        $newReq = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame((int) $req->point_id, (int) $newReq->point_id);

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $r1))->assertOk()->getContent();
        $article = $this->rowArticle($html, 'Jawaban tanpa point_id.');
        $this->assertStringContainsString($balasan, $article);
        $this->assertStringContainsString('Balasan Dosen', $article);
        $this->assertStringNotContainsString('Belum ada balasan dosen', $article);
    }

    public function test_balasan_tidak_muncul_di_baris_poin_lain(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Poin Lain');
        $cA = $this->annotate($e0, $this->dosen, 'Komentar poin A.', 5, [0.1, 0.1, 0.3, 0.3]);
        $cB = $this->annotate($e0, $this->dosen, 'Komentar poin B.', 7, [0.2, 0.2, 0.4, 0.4]);
        $this->requestRevisi($e0, $this->dosen, 'Mohon perbaiki semua komentar pada dokumen ini.')->assertOk();
        $requests = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->get()->keyBy('source_comment_id');
        $reqA = $requests->get((int) $cA['id']);
        $reqB = $requests->get((int) $cB['id']);
        $this->assertNotNull($reqA);
        $this->assertNotNull($reqB);
        $this->assertNotSame((int) $reqA->point_id, (int) $reqB->point_id);

        $r1 = $this->createRevisionWithAnswers($e0, [
            ['text' => 'Jawaban poin A.', 'page' => 2, 'request' => $reqA, 'with_point' => true],
            ['text' => 'Jawaban poin B.', 'page' => 3, 'request' => $reqB, 'with_point' => true],
        ]);

        $balasanA = 'Balasan dosen khusus untuk poin A.';
        $this->assess($r1, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'review_request_id' => $reqA->id,
            'note' => $balasanA,
        ])->assertOk();
        $this->assess($r1, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'review_request_id' => $reqB->id,
        ])->assertOk();
        $this->requestRevisi($r1, $this->dosen, 'Lengkapi jawaban poin A sesuai balasan dosen.')->assertOk();

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $r1))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, $balasanA));
        $articleA = $this->rowArticle($html, 'Jawaban poin A.');
        $articleB = $this->rowArticle($html, 'Jawaban poin B.');
        $this->assertStringContainsString($balasanA, $articleA);
        $this->assertStringNotContainsString($balasanA, $articleB);
        $this->assertStringContainsString('Belum ada balasan dosen', $articleB);
    }

    public function test_balasan_sama_dengan_komentar_awal_tidak_ditampilkan(): void
    {
        $awal = 'Komentar awal yang sama persis.';
        $e0 = $this->makeSubmittedLogbook('Topik Sama Awal');
        $this->annotate($e0, $this->dosen, $awal, 5);
        $this->requestRevisi($e0, $this->dosen, 'Mohon perbaiki komentar awal pada dokumen ini.')->assertOk();
        $req = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->whereNotNull('source_comment_id')->firstOrFail();

        $r1 = $this->createRevisionWithAnswers($e0, [[
            'text' => 'Jawaban untuk komentar awal.',
            'page' => 2,
            'request' => $req,
            'with_point' => true,
        ]]);
        $this->assess($r1, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'review_request_id' => $req->id,
            'note' => $awal,
        ])->assertOk();
        $this->requestRevisi($r1, $this->dosen, 'Lengkapi kembali pembahasan jawaban revisi ini.')->assertOk();

        $newReq = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame($awal, $newReq->text_snapshot);
        $this->assertSame($awal, $newReq->instruction);

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $r1))->assertOk()->getContent();
        $article = $this->rowArticle($html, 'Jawaban untuk komentar awal.');
        $this->assertStringNotContainsString('data-jawaban-instruction', $article);
        $this->assertStringNotContainsString('Balasan Dosen <span', $article);
        $this->assertSame(1, substr_count($article, $awal));
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$article);
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query('//p[normalize-space(.)="Komentar dosen"]/following-sibling::p[1]');
        $this->assertSame(1, $nodes->length, 'Elemen "Komentar dosen" harus tampil tepat satu kali.');
        $this->assertSame($awal, $nodes->item(0)->textContent);
        $this->assertStringContainsString('Belum ada balasan dosen', $article);

        $draftId = $this->createDraftAfter($r1);
        $blade = $this->actingAs($this->mhs)->get(route('logbook.create-revisi', [
            'parent_entry_id' => $r1->id,
            'program' => $this->ta->jenis,
            'step' => 3,
            'draft_id' => $draftId,
        ]))->assertOk()->getContent();
        $card = $this->requestCard($blade, (int) $newReq->id);
        $this->assertStringNotContainsString('Balasan dosen', $card);
        $this->assertStringNotContainsString('data-workspace-instruction', $card);
    }

    public function test_teks_balasan_html_ter_escape(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Escape');
        $this->annotate($e0, $this->dosen, 'Komentar awal untuk escape.', 5);
        $this->requestRevisi($e0, $this->dosen, 'Mohon perbaiki komentar awal pada dokumen ini.')->assertOk();
        $req = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->whereNotNull('source_comment_id')->firstOrFail();

        $r1 = $this->createRevisionWithAnswers($e0, [[
            'text' => 'Jawaban untuk uji escape.',
            'page' => 2,
            'request' => $req,
            'with_point' => true,
        ]]);
        $balasan = '<script>alert("xss")</script> <b>tebal</b>';
        $this->assess($r1, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'review_request_id' => $req->id,
            'note' => $balasan,
        ])->assertOk();
        $this->requestRevisi($r1, $this->dosen, 'Lengkapi kembali jawaban atas teks yang mengandung HTML.')->assertOk();
        $newReq = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->orderByDesc('id')->firstOrFail();

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $r1))->assertOk()->getContent();
        $this->assertStringNotContainsString($balasan, $html);
        $this->assertStringContainsString(e($balasan), $html);
        $article = $this->rowArticle($html, 'Jawaban untuk uji escape.');
        $this->assertStringContainsString(e($balasan), $article);

        $draftId = $this->createDraftAfter($r1);
        $blade = $this->actingAs($this->mhs)->get(route('logbook.create-revisi', [
            'parent_entry_id' => $r1->id,
            'program' => $this->ta->jenis,
            'step' => 3,
            'draft_id' => $draftId,
        ]))->assertOk()->getContent();
        $card = $this->requestCard($blade, (int) $newReq->id);
        $this->assertStringNotContainsString($balasan, $card);
        $this->assertStringContainsString('&lt;script&gt;', $card);
        $this->assertStringContainsString('&lt;b&gt;tebal&lt;/b&gt;', $card);
        $this->assertStringContainsString('alert("xss")', $card);
    }

    public function test_halaman_revisi_blade_memuat_balasan(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Halaman Revisi');
        $this->annotate($e0, $this->dosen, 'Komentar awal halaman revisi.', 5);
        $this->requestRevisi($e0, $this->dosen, 'Mohon perbaiki komentar awal pada dokumen ini.')->assertOk();
        $req = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->whereNotNull('source_comment_id')->firstOrFail();

        $r1 = $this->createRevisionWithAnswers($e0, [[
            'text' => 'Jawaban untuk halaman revisi.',
            'page' => 2,
            'request' => $req,
            'with_point' => true,
        ]]);
        $balasan = "Baris pertama balasan.\nBaris kedua yang panjang dan utuh untuk diuji pematahan.";
        $this->assess($r1, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'review_request_id' => $req->id,
            'note' => $balasan,
        ])->assertOk();
        $this->requestRevisi($r1, $this->dosen, 'Lengkapi kembali jawaban sesuai balasan pada baris.')->assertOk();
        $newReq = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->orderByDesc('id')->firstOrFail();

        $draftId = $this->createDraftAfter($r1);
        $html = $this->actingAs($this->mhs)->get(route('logbook.create-revisi', [
            'parent_entry_id' => $r1->id,
            'program' => $this->ta->jenis,
            'step' => 3,
            'draft_id' => $draftId,
        ]))->assertOk()->getContent();

        $card = $this->requestCard($html, (int) $newReq->id);
        $this->assertStringContainsString('Komentar awal halaman revisi.', $card);
        $this->assertStringContainsString('Balasan dosen', $card);
        $this->assertStringContainsString($balasan, $card);
        $this->assertStringContainsString('whitespace-pre-wrap break-words', $card);
    }

    public function test_dosen_reply_lama_dan_balasan_baru_keduanya_tampil(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Dua Balasan');
        $this->annotate($e0, $this->dosen, 'Komentar awal dua balasan.', 5);
        $this->requestRevisi($e0, $this->dosen, 'Mohon perbaiki komentar awal pada dokumen ini.')->assertOk();
        $req = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->whereNotNull('source_comment_id')->firstOrFail();

        $r1 = $this->createRevisionWithAnswers($e0, [[
            'text' => 'Jawaban untuk dua balasan.',
            'page' => 2,
            'request' => $req,
            'with_point' => true,
        ]]);
        $this->actingAs($this->dosen)->postJson(route('logbook.jawaban-reply', $r1->id), [
            'index' => 0,
            'reply' => 'Balasan lama dosen.',
        ])->assertOk();

        $balasanBaru = 'Balasan baru dosen.';
        $this->assess($r1, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'review_request_id' => $req->id,
            'note' => $balasanBaru,
        ])->assertOk();
        $this->requestRevisi($r1, $this->dosen, 'Lengkapi kembali jawaban sesuai balasan baru dosen.')->assertOk();

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $r1))->assertOk()->getContent();
        $article = $this->rowArticle($html, 'Jawaban untuk dua balasan.');
        $this->assertStringContainsString('Balasan lama dosen.', $article);
        $this->assertStringContainsString($balasanBaru, $article);
        $this->assertSame(2, substr_count($article, 'Balasan Dosen <span'));
        $this->assertStringContainsString('Sudah ditindaklanjuti', $article);
    }

    public function test_teks_balasan_sama_dengan_dosen_reply_lama_hanya_tampil_sekali(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Dedupe Balasan');
        $this->annotate($e0, $this->dosen, 'Komentar awal dedupe.', 5);
        $this->requestRevisi($e0, $this->dosen, 'Mohon perbaiki komentar awal pada dokumen ini.')->assertOk();
        $req = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->whereNotNull('source_comment_id')->firstOrFail();

        $r1 = $this->createRevisionWithAnswers($e0, [[
            'text' => 'Jawaban untuk dedupe balasan.',
            'page' => 2,
            'request' => $req,
            'with_point' => true,
        ]]);
        $balasan = 'Teks balasan yang sama persis.';
        $this->actingAs($this->dosen)->postJson(route('logbook.jawaban-reply', $r1->id), [
            'index' => 0,
            'reply' => $balasan,
        ])->assertOk();

        $this->assess($r1, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'review_request_id' => $req->id,
            'note' => $balasan,
        ])->assertOk();
        $this->requestRevisi($r1, $this->dosen, 'Lengkapi kembali jawaban sesuai teks balasan yang sama.')->assertOk();

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $r1))->assertOk()->getContent();
        $article = $this->rowArticle($html, 'Jawaban untuk dedupe balasan.');
        $this->assertSame(1, substr_count($article, $balasan));
        $this->assertSame(1, substr_count($article, 'Balasan Dosen <span'));
        $this->assertStringContainsString('Sudah ditindaklanjuti', $article);
    }
}
