<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewDecision;
use App\Models\LogbookReviewPoint;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Permintaan revisi otomatis dari catatan PDF reviewer dan pesan umum.
 * Semua aksi diuji lewat endpoint HTTP (bukan memanggil service langsung).
 */
class PermintaanRevisiOtomatisTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $dosen2;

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

        $this->dosen = $this->makeUser('Dosen Otomatis', 'dosen', ['nidn' => 'AUTO'.substr(md5(uniqid()), 0, 8)]);
        $this->dosen2 = $this->makeUser('Dosen Lain Otomatis', 'dosen', ['nidn' => 'AUTO'.substr(md5(uniqid()), 0, 8)]);
        $this->mhs = $this->makeUser('Mhs Otomatis', 'mahasiswa', ['nim' => 'AUTO'.substr(md5(uniqid()), 0, 8)]);
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'judul_ta' => 'Judul Otomatis',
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

    private function annotate(LogbookEntry $entry, User $user, string $text, int $page = 12, array $coords = [0.1, 0.1, 0.2, 0.2]): array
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

    private function assess(LogbookEntry $entry, User $user, array $payload, ?string $token = null): TestResponse
    {
        if ($token !== null) {
            $payload['review_token'] = $token;
        }

        return $this->actingAs($user)->postJson(route('logbook.review-assessments.store', $entry->id), $payload);
    }

    private function makeSubmittedLogbook(string $topik = 'Topik Otomatis', int $page = 12): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Ringkasan awal.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf(),
        ])->assertCreated();
        $entry = LogbookEntry::findOrFail($res->json('entry_id'));

        $this->annotate($entry, $this->mhs, 'Pertanyaan mahasiswa awal.', $page);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry->id), array_merge([
            'confirm_new_despite_revision' => 1,
        ], $this->versions($entry)))->assertOk();

        $fresh = $entry->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->status);

        return $fresh;
    }

    private function requestRevisi(LogbookEntry $entry, User $actor, string $feedback, ?string $token = null): TestResponse
    {
        $payload = ['feedback_dosen' => $feedback];
        $payload['review_token'] = $token ?? $this->freshToken($entry, $actor);

        return $this->actingAs($actor)->postJson(route('logbook.request-revisi', $entry->id), $payload);
    }

    private function submitRevisionAnswer(LogbookEntry $parent, LogbookReviewRequest $request, string $answerText, int $page = 2): LogbookEntry
    {
        $draftRes = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi.pdf'),
        ])->assertCreated();
        $r1 = LogbookEntry::findOrFail($draftRes->json('entry_id'));

        $annotation = $this->annotate($r1, $this->mhs, $answerText, $page, [0.2, 0.3, 0.4, 0.5]);
        $row = $annotation['row'];
        $this->assertNotEmpty($row);
        $row['perbaikan'] = $answerText;
        $row['status'] = 'Sudah';
        $row['point_id'] = (int) $request->point_id;
        $row['review_request_id'] = (int) $request->id;

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [$row],
        ], $this->versions($r1)))->assertOk();

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r1->id), $this->versions($r1->fresh()))
            ->assertOk();

        // Status dikirim kini dibersihkan; tanam sebagai data lama untuk tes klaim.
        $fresh = $r1->fresh();
        $legacyRows = $fresh->riwayat_perbaikan;
        foreach ($legacyRows as $i => $legacyRow) {
            if ((int) ($legacyRow['review_request_id'] ?? 0) === (int) $request->id) {
                $legacyRows[$i]['status'] = 'Sudah';
            }
        }
        $fresh->update(['riwayat_perbaikan' => $legacyRows]);

        return $fresh->fresh();
    }

    public function test_dua_catatan_pdf_tanpa_penilaian_menjadi_dua_permintaan_aktif(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Dua Catatan');
        $c1 = $this->annotate($e0, $this->dosen, 'Perbaiki tabel distribusi data.', 5, [0.11, 0.22, 0.33, 0.44]);
        $c2 = $this->annotate($e0, $this->dosen, 'Tambahkan sumber pada gambar.', 7, [0.15, 0.25, 0.45, 0.55]);

        $before = $this->project($e0, $this->dosen);
        $this->assertSame(2, $before['review']['request_count']);
        $noteRequests = collect($before['review']['note_requests']);
        $this->assertSame(2, $noteRequests->count());
        $this->assertEqualsCanonicalizing([(int) $c1['id'], (int) $c2['id']], $noteRequests->pluck('comment_id')->all());
        $this->assertEqualsCanonicalizing([5, 7], $noteRequests->pluck('page_number')->all());
        $this->assertEqualsCanonicalizing(
            ['Perbaiki tabel distribusi data.', 'Tambahkan sumber pada gambar.'],
            $noteRequests->pluck('text')->all()
        );
        $student = $this->project($e0, $this->mhs);
        $this->assertArrayNotHasKey('review', $student);
        $this->assertStringNotContainsString('note_requests', json_encode($student));
        $this->assertStringNotContainsString('request_count', json_encode($student));

        $feedback = 'Mohon perbaiki kedua bagian pada dokumen sesuai catatan.';
        $out = $this->requestRevisi($e0, $this->dosen, $feedback)->assertOk();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $e0->fresh()->status);
        $this->assertCount(2, $out->json('published_requests') ?? []);

        $requests = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->orderBy('id')->get();
        $this->assertCount(2, $requests);

        $expected = [
            $c1['id'] => ['text' => 'Perbaiki tabel distribusi data.', 'page' => 5, 'coords' => [0.11, 0.22, 0.33, 0.44]],
            $c2['id'] => ['text' => 'Tambahkan sumber pada gambar.', 'page' => 7, 'coords' => [0.15, 0.25, 0.45, 0.55]],
        ];
        foreach ($expected as $commentId => $spec) {
            $req = $requests->first(fn ($r) => (int) $r->source_comment_id === (int) $commentId);
            $this->assertNotNull($req, 'Permintaan untuk komentar '.$commentId.' harus terbit.');
            $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $req->kind);
            $this->assertSame(LogbookReviewRequest::STATUS_ACTIVE, $req->status);
            $this->assertSame($spec['text'], $req->text_snapshot);
            $this->assertSame($spec['page'], (int) $req->page_number);
            $this->assertIsArray($req->location);
            $this->assertEqualsWithDelta($spec['coords'][0], (float) $req->location['x1'], 0.0001);
            $this->assertEqualsWithDelta($spec['coords'][1], (float) $req->location['y1'], 0.0001);
            $this->assertEqualsWithDelta($spec['coords'][2], (float) $req->location['x2'], 0.0001);
            $this->assertEqualsWithDelta($spec['coords'][3], (float) $req->location['y2'], 0.0001);

            $point = LogbookReviewPoint::findOrFail($req->point_id);
            $this->assertSame((int) $commentId, (int) $point->source_comment_id);
            $this->assertSame($this->ta->id, (int) $point->mahasiswa_ta_id);
        }

        $assessments = LogbookReviewAssessment::where('logbook_entry_id', $e0->id)->get();
        $this->assertCount(2, $assessments);
        foreach ($assessments as $assessment) {
            $this->assertSame(LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN, $assessment->decision);
            $this->assertTrue($assessment->note === null || $assessment->note === '');
            $this->assertNotNull($assessment->source_comment_id);
        }
    }

    public function test_satu_catatan_berpenilaian_catatan_dan_satu_tanpa_penilaian_menjadi_perbaikan_dan_informatif(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Campuran');
        $cNoted = $this->annotate($e0, $this->dosen, 'Tata letak tabel sudah rapi.', 4);
        $cAuto = $this->annotate($e0, $this->dosen, 'Perbaiki penulisan rumus.', 6);

        $this->assess($e0, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_CATATAN,
            'note' => 'Pertahankan tata letak tabel.',
            'source_comment_id' => $cNoted['id'],
        ], $this->freshToken($e0, $this->dosen))->assertOk();

        $this->requestRevisi($e0, $this->dosen, 'Perbaiki bagian yang ditandai pada dokumen revisi.')
            ->assertOk();

        $requests = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->orderBy('id')->get();
        $this->assertCount(2, $requests);

        $perbaikan = $requests->where('kind', LogbookReviewRequest::KIND_PERBAIKAN)->values();
        $this->assertCount(1, $perbaikan);
        $this->assertSame((int) $cAuto['id'], (int) $perbaikan[0]->source_comment_id);
        $this->assertSame('Perbaiki penulisan rumus.', $perbaikan[0]->text_snapshot);
        $this->assertSame(LogbookReviewRequest::STATUS_ACTIVE, $perbaikan[0]->status);
        $this->assertSame(6, (int) $perbaikan[0]->page_number);

        $informatif = $requests->where('kind', LogbookReviewRequest::KIND_INFORMATIF)->values();
        $this->assertCount(1, $informatif);
        $this->assertSame((int) $cNoted['id'], (int) $informatif[0]->source_comment_id);
        $this->assertSame('Tata letak tabel sudah rapi.', $informatif[0]->text_snapshot);
        $this->assertSame(LogbookReviewRequest::STATUS_INFORMATIONAL, $informatif[0]->status);
        $this->assertSame('Pertahankan tata letak tabel.', $informatif[0]->instruction);
    }

    public function test_catatan_berpenilaian_perlu_perbaikan_dengan_instruksi_tidak_digandakan(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Instruksi');
        $c = $this->annotate($e0, $this->dosen, 'Perbaiki kesimpulan penelitian.', 8);

        $instruction = 'Tulis ulang kesimpulan agar menjawab rumusan masalah.';
        $this->assess($e0, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => $instruction,
            'source_comment_id' => $c['id'],
        ], $this->freshToken($e0, $this->dosen))->assertOk();

        $this->requestRevisi($e0, $this->dosen, 'Silakan lengkapi perbaikan sesuai instruksi pada poin.')
            ->assertOk();

        $requests = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->get();
        $this->assertCount(1, $requests);
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $requests[0]->kind);
        $this->assertSame(LogbookReviewRequest::STATUS_ACTIVE, $requests[0]->status);
        $this->assertSame((int) $c['id'], (int) $requests[0]->source_comment_id);
        $this->assertSame('Perbaiki kesimpulan penelitian.', $requests[0]->text_snapshot);
        $this->assertSame($instruction, $requests[0]->instruction);

        $assessments = LogbookReviewAssessment::where('logbook_entry_id', $e0->id)->get();
        $this->assertCount(1, $assessments);
        $this->assertSame($instruction, $assessments[0]->note);
    }

    public function test_pesan_umum_saja_menjadi_permintaan_dan_siklus_revisi_utuh_berhasil(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Pesan Umum');
        $feedback = 'Perbaiki pembahasan hasil pengujian secara menyeluruh.';

        $this->requestRevisi($e0, $this->dosen, $feedback)->assertOk();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $e0->fresh()->status);

        $requests = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->get();
        $this->assertCount(1, $requests);
        $request = $requests->first();
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $request->kind);
        $this->assertSame(LogbookReviewRequest::STATUS_ACTIVE, $request->status);
        $this->assertNull($request->source_comment_id);
        $this->assertSame($feedback, $request->text_snapshot);

        $point = LogbookReviewPoint::findOrFail($request->point_id);
        $this->assertSame((int) $e0->id, (int) $point->origin_entry_id);
        $this->assertNull($point->source_comment_id);

        $proj = $this->project($e0, $this->dosen);
        $requestPayload = collect($proj['points'])
            ->flatMap(fn ($p) => $p['requests'])
            ->firstWhere('id', (int) $request->id);
        $this->assertNotNull($requestPayload);
        $this->assertTrue($requestPayload['is_general']);

        // Siklus utuh lewat HTTP: revisi, unggah PDF, tandai, jawab, kirim.
        $r1 = $this->submitRevisionAnswer($e0, $request, 'Pembahasan hasil pengujian sudah diperbaiki.', 2);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->status);

        $seen = $this->project($r1, $this->dosen);
        $this->assertSame(1, $seen['summary']['required']);
        $this->assertSame(1, $seen['summary']['answered']);
        $this->assertSame(1, $seen['summary']['claims_sudah']);

        $answeredPoint = collect($seen['points'])->firstWhere('point_id', (int) $request->point_id);
        $this->assertNotNull($answeredPoint);
        $this->assertSame(1, $answeredPoint['answered_count']);
        $response = collect($answeredPoint['responses'])->firstWhere('review_request_id', (int) $request->id);
        $this->assertNotNull($response);
        $this->assertSame('Pembahasan hasil pengujian sudah diperbaiki.', $response['reason']);
        $this->assertSame('Sudah', $response['status']);
        $this->assertTrue($response['valid']);
    }

    public function test_pesan_umum_bersama_catatan_pdf_tidak_menjadi_permintaan_tambahan(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Umum Plus Catatan');
        $comment = $this->annotate($e0, $this->dosen, 'Lengkapi pembahasan bab empat.', 9);
        $feedback = 'Secara umum rapikan struktur penulisan dan pembahasan hasil.';

        $this->requestRevisi($e0, $this->dosen, $feedback)->assertOk();

        $requests = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->get();
        $this->assertCount(1, $requests);
        $request = $requests->first();
        $this->assertSame((int) $comment['id'], (int) $request->source_comment_id);
        $this->assertSame('Lengkapi pembahasan bab empat.', $request->text_snapshot);
        $this->assertNotSame($feedback, $request->text_snapshot);
        $this->assertSame(0, LogbookReviewRequest::where('logbook_entry_id', $e0->id)
            ->where('text_snapshot', $feedback)->count());

        $proj = $this->project($e0, $this->dosen);
        $payload = collect($proj['points'])
            ->flatMap(fn ($p) => $p['requests'])
            ->firstWhere('id', (int) $request->id);
        $this->assertNotNull($payload);
        $this->assertFalse($payload['is_general']);
    }

    public function test_dosen_boleh_mengubah_catatannya_sendiri_hanya_sebelum_terbit(): void
    {
        $e0 = $this->makeSubmittedLogbook();
        $id = (int) $this->annotate($e0, $this->dosen, 'Catatan salah ketik.')['id'];
        $editable = fn (User $user) => collect($this->actingAs($user)
            ->getJson(route('logbook.pdf.comments', ['logbook' => $e0->id, 'type' => 'draft']))
            ->assertOk()->json())->firstWhere('id', $id)['reviewer_editable'];

        $this->assertTrue($editable($this->dosen));
        $this->assertFalse($editable($this->dosen2));
        $this->actingAs($this->dosen2)
            ->patchJson(route('pdf-comments.update', $id), ['comment' => 'Diubah dosen lain.'] + $this->versions($e0))
            ->assertForbidden();

        $this->actingAs($this->dosen)
            ->patchJson(route('pdf-comments.update', $id), ['comment' => 'Catatan sudah diperbaiki.'] + $this->versions($e0))
            ->assertOk()->assertJson(['comment' => 'Catatan sudah diperbaiki.']);

        // Teks yang diubah yang diterbitkan sebagai permintaan revisi.
        $this->requestRevisi($e0, $this->dosen, '')->assertOk();
        $this->assertSame('Catatan sudah diperbaiki.', LogbookReviewRequest::where('source_comment_id', $id)->value('text_snapshot'));

        // Sudah terbit ke mahasiswa: tidak bisa diubah lagi.
        $this->assertFalse($editable($this->dosen));
        $this->actingAs($this->dosen)
            ->patchJson(route('pdf-comments.update', $id), ['comment' => 'Terlambat.'] + $this->versions($e0))
            ->assertForbidden();
        $this->assertSame('Catatan sudah diperbaiki.', PdfComment::findOrFail($id)->comment);
    }

    public function test_catatan_dosen_lain_resolved_dan_versi_lama_tidak_ikut_dan_tidak_muncul_di_proyeksi(): void
    {
        // Draf versi 1: catatan dosen akan menjadi catatan versi berkas lama.
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik Pengecualian',
            'progres_kendala' => 'Ringkasan awal.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf('v1.pdf'),
        ])->assertCreated();
        $e0 = LogbookEntry::findOrFail($res->json('entry_id'));

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $e0->id), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $e0->topik,
            'lampiran' => $this->pdf('v2.pdf'),
        ], $this->versions($e0)))->assertOk();
        $e0 = $e0->fresh();
        $this->assertSame(2, (int) $e0->file_version);

        $this->annotate($e0, $this->mhs, 'Pertanyaan mahasiswa versi dua.', 12);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $e0->id), array_merge([
            'confirm_new_despite_revision' => 1,
        ], $this->versions($e0)))->assertOk();
        $e0 = $e0->fresh();

        // Catatan dosen versi berkas lama (data terkirim sebelum aturan draf).
        $cOldModel = $e0->comments()->create([
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'file_version' => 1,
            'page_number' => 3,
            'comment' => 'Catatan versi berkas lama.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
        $cOld = ['id' => $cOldModel->id, 'file_version' => 1];
        $this->assertSame(1, (int) $cOld['file_version']);

        $cOther = $this->annotate($e0, $this->dosen2, 'Catatan milik dosen lain.', 4);
        $cResolved = $this->annotate($e0, $this->dosen, 'Catatan yang sudah selesai.', 5);
        $this->actingAs($this->dosen)
            ->postJson(route('pdf-comments.resolve', $cResolved['id']))
            ->assertOk();

        $proj = $this->project($e0, $this->dosen);
        $this->assertSame([], $proj['review']['note_requests']);
        $this->assertSame(0, $proj['review']['request_count']);
        $encoded = json_encode($proj);
        foreach (['Catatan versi berkas lama.', 'Catatan milik dosen lain.', 'Catatan yang sudah selesai.'] as $excluded) {
            $this->assertStringNotContainsString($excluded, $encoded);
        }

        $feedback = 'Silakan perbaiki pembahasan sesuai catatan terbaru.';
        $this->requestRevisi($e0, $this->dosen, $feedback)->assertOk();

        $excludedIds = [(int) $cOld['id'], (int) $cOther['id'], (int) $cResolved['id']];
        $this->assertSame(0, LogbookReviewRequest::whereIn('source_comment_id', $excludedIds)->count());
        $this->assertSame(0, LogbookReviewPoint::whereIn('source_comment_id', $excludedIds)->count());
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $e0->id)->count());

        $requests = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->get();
        $this->assertCount(1, $requests);
        $this->assertNull($requests->first()->source_comment_id);
        $this->assertSame($feedback, $requests->first()->text_snapshot);

        $after = $this->project($e0, $this->dosen);
        $encodedAfter = json_encode($after);
        foreach (['Catatan versi berkas lama.', 'Catatan milik dosen lain.', 'Catatan yang sudah selesai.'] as $excluded) {
            $this->assertStringNotContainsString($excluded, $encodedAfter);
        }
    }

    public function test_reopen_revisi_membuat_satu_permintaan_umum_pada_siklus_baru(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Reopen Revisi');
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $e0->id), [
            'feedback_dosen' => 'Disetujui sebelumnya.',
            'review_token' => $this->freshToken($e0, $this->dosen),
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $e0->fresh()->status);

        $feedback = 'Perbaiki kembali pembahasan hasil pengujian pada siklus baru.';
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen-revisi', $e0->id), [
            'feedback_dosen' => $feedback,
            'review_token' => $this->freshToken($e0, $this->dosen),
        ])->assertOk();

        $fresh = $e0->fresh();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $fresh->status);
        $this->assertSame(2, (int) $fresh->review_cycle);

        $requests = LogbookReviewRequest::where('logbook_entry_id', $fresh->id)
            ->where('cycle', 2)->get();
        $this->assertCount(1, $requests);
        $request = $requests->first();
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $request->kind);
        $this->assertSame(LogbookReviewRequest::STATUS_ACTIVE, $request->status);
        $this->assertNull($request->source_comment_id);
        $this->assertSame($feedback, $request->text_snapshot);
        $point = LogbookReviewPoint::findOrFail($request->point_id);
        $this->assertSame((int) $fresh->id, (int) $point->origin_entry_id);
        $this->assertNull($point->source_comment_id);

        $this->assertDatabaseHas('logbook_review_decisions', [
            'logbook_entry_id' => $fresh->id,
            'cycle' => 2,
            'decision' => LogbookReviewDecision::DECISION_REVISI,
            'feedback_snapshot' => $feedback,
        ]);
    }

    public function test_token_basi_409_dan_tidak_meninggalkan_poin_penilaian_atau_permintaan_yatim(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Token Basi');
        $cScored = $this->annotate($e0, $this->dosen, 'Catatan yang sudah dinilai.', 4);
        $cPending = $this->annotate($e0, $this->dosen, 'Catatan yang belum dinilai.', 6);

        $tokenAwal = $this->freshToken($e0, $this->dosen);
        $this->assess($e0, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $cScored['id'],
        ], $tokenAwal)->assertOk();

        $pointsBefore = LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->count();
        $assessmentsBefore = LogbookReviewAssessment::where('logbook_entry_id', $e0->id)->count();
        $requestsBefore = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->count();

        // Token lama (sebelum penilaian) sudah basi → 409 tanpa mutasi apa pun.
        $this->requestRevisi($e0, $this->dosen, 'Pesan revisi yang seharusnya tidak diproses.', $tokenAwal)
            ->assertStatus(409);

        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $e0->fresh()->status);
        $this->assertSame($pointsBefore, LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->count());
        $this->assertSame($assessmentsBefore, LogbookReviewAssessment::where('logbook_entry_id', $e0->id)->count());
        $this->assertSame($requestsBefore, LogbookReviewRequest::where('logbook_entry_id', $e0->id)->count());
        $this->assertSame(0, LogbookReviewPoint::where('source_comment_id', $cPending['id'])->count());
        $this->assertSame(0, LogbookReviewAssessment::where('source_comment_id', $cPending['id'])->count());
        $this->assertSame(0, LogbookReviewRequest::where('source_comment_id', $cPending['id'])->count());
    }

    public function test_jalur_massal_dan_admin_menghasilkan_minimal_satu_permintaan(): void
    {
        $feedback = 'Silakan perbaiki bagian pembahasan pada revisi berikutnya.';

        // Jalur massal dosen (materials-review.bulk).
        $bulkEntry = $this->makeSubmittedLogbook('Topik Bulk Otomatis');
        $bulkToken = $this->freshToken($bulkEntry, $this->dosen);
        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'revisi',
            'ids' => [$bulkEntry->id],
            'feedback_dosen' => $feedback,
            'versions' => [$bulkEntry->id => $bulkToken],
        ])->assertRedirect();

        $this->assertSame(LogbookEntry::STATUS_REVISI, $bulkEntry->fresh()->status);
        $bulkRequests = LogbookReviewRequest::where('logbook_entry_id', $bulkEntry->id)
            ->where('kind', LogbookReviewRequest::KIND_PERBAIKAN)
            ->where('status', LogbookReviewRequest::STATUS_ACTIVE)
            ->get();
        $this->assertGreaterThanOrEqual(1, $bulkRequests->count());
        $this->assertSame($feedback, $bulkRequests->first()->text_snapshot);

        // Jalur admin (admin.bulk).
        $admin = $this->makeUser('Admin Otomatis', 'admin', ['registration_status' => 'active']);
        $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'admin.bulk-review', 'guard_name' => 'web']));
        $adminEntry = $this->makeSubmittedLogbook('Topik Admin Otomatis');
        $adminToken = $this->freshToken($adminEntry, $this->dosen);
        $this->actingAs($admin)->postJson(route('admin.bulk'), [
            'action' => 'revisi',
            'ids' => [$adminEntry->id],
            'feedback_dosen' => $feedback,
            'versions' => [$adminEntry->id => $adminToken],
        ])->assertStatus(302);

        $this->assertSame(LogbookEntry::STATUS_REVISI, $adminEntry->fresh()->status);
        $adminRequests = LogbookReviewRequest::where('logbook_entry_id', $adminEntry->id)
            ->where('kind', LogbookReviewRequest::KIND_PERBAIKAN)
            ->where('status', LogbookReviewRequest::STATUS_ACTIVE)
            ->get();
        $this->assertGreaterThanOrEqual(1, $adminRequests->count());
        $this->assertSame($feedback, $adminRequests->first()->text_snapshot);
    }

    public function test_setelah_disetujui_dibuka_kembali_lalu_minta_revisi_lagi_tanpa_galat_unique(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Siklus Berulang');
        $comment = $this->annotate($e0, $this->dosen, 'Perbaiki bagian metode penelitian.', 5);

        $this->requestRevisi($e0, $this->dosen, 'Silakan perbaiki bagian metode pada revisi.')->assertOk();
        $firstRequest = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->firstOrFail();
        $this->assertSame((int) $comment['id'], (int) $firstRequest->source_comment_id);

        $r1 = $this->submitRevisionAnswer($e0, $firstRequest, 'Bagian metode sudah diperbaiki.');
        $approveToken = $this->freshToken($r1, $this->dosen);
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $r1->id), [
            'feedback_dosen' => 'Disetujui.',
            'confirm_unreviewed' => 1,
            'review_token' => $approveToken,
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $e0->fresh()->status);

        $this->actingAs($this->dosen)->postJson(route('logbook.reopen', $e0->id), [
            'review_token' => $this->freshToken($e0, $this->dosen),
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $e0->fresh()->status);
        $this->assertSame(2, (int) $e0->fresh()->review_cycle);

        $feedback2 = 'Perbaiki kembali pembahasan hasil pengujian pada siklus kedua.';
        $this->requestRevisi($e0, $this->dosen, $feedback2)->assertOk();
        $fresh = $e0->fresh();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $fresh->status);

        $cycle2 = LogbookReviewRequest::where('logbook_entry_id', $fresh->id)
            ->where('cycle', 2)
            ->where('kind', LogbookReviewRequest::KIND_PERBAIKAN)
            ->where('status', LogbookReviewRequest::STATUS_ACTIVE)
            ->get();
        $this->assertCount(1, $cycle2);
        $this->assertSame($feedback2, $cycle2->first()->text_snapshot);
        $this->assertSame(2, LogbookReviewRequest::where('logbook_entry_id', $fresh->id)->count());
    }
}
