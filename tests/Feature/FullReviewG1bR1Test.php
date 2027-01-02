<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewDecision;
use App\Models\LogbookReviewPoint;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\ReviewDraft;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * G1b-R1 — koreksi backend review: status lintas penilai/putaran, sumber dan
 * riwayat, versi/replay, draf CAS, versi penilaian, dan inspeksi keamanan.
 */
class FullReviewG1bR1Test extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $dosen2;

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

        $this->dosen = $this->makeUser('Dosen R1', 'dosen', ['nidn' => 'R1'.substr(md5(uniqid()), 0, 8)]);
        $this->dosen2 = $this->makeUser('Dosen Dua R1', 'dosen', ['nidn' => 'R1'.substr(md5(uniqid()), 0, 8)]);
        $this->dosenLuar = $this->makeUser('Dosen Luar R1', 'dosen', ['nidn' => 'R1'.substr(md5(uniqid()), 0, 8)]);
        $this->mhs = $this->makeUser('Mhs R1', 'mahasiswa', ['nim' => 'R1'.substr(md5(uniqid()), 0, 8)]);
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'judul_ta' => 'Judul R1',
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

    private function project(LogbookEntry $entry, User $user, array $query = []): array
    {
        $url = route('logbook.review-data', $entry->id);
        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        return $this->actingAs($user)->getJson($url)->assertOk()->json();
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

    private function makeSubmittedLogbook(string $topik = 'Topik Awal', int $page = 12, string $note = 'Apakah satuan konsentrasi di tabel ini sudah tepat?'): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Ringkasan awal.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf(),
        ])->assertCreated();
        $entry = LogbookEntry::findOrFail($res->json('entry_id'));

        $this->annotate($entry, $this->mhs, $note, $page);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry->id), array_merge([
            'confirm_new_despite_revision' => 1,
        ], $this->versions($entry)))->assertOk();

        $fresh = $entry->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->status);

        return $fresh;
    }

    private function scenarioRequestsOnly(string $topik = 'Topik Awal'): array
    {
        $e0 = $this->makeSubmittedLogbook($topik);

        $c1 = $this->annotate($e0, $this->dosen, 'Perbaiki satuan konsentrasi pada tabel.', 12, [0.30, 0.10, 0.45, 0.14]);
        $c2 = $this->annotate($e0, $this->dosen, 'Cantumkan sumber data pada tabel.', 12, [0.30, 0.16, 0.52, 0.20]);
        $c3 = $this->annotate($e0, $this->dosen, 'Tata letak tabel sudah rapi.', 12, [0.10, 0.30, 0.25, 0.34]);

        $this->assess($e0, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Perbaiki satuan konsentrasi menjadi mol/L.',
            'source_comment_id' => $c1['id'],
        ], $this->freshToken($e0, $this->dosen))->assertOk();
        $this->assess($e0, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Cantumkan sumber untuk setiap kolom tabel.',
            'source_comment_id' => $c2['id'],
        ], $this->freshToken($e0, $this->dosen))->assertOk();
        $this->assess($e0, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_CATATAN,
            'note' => 'Catatan tata letak: sudah baik.',
            'source_comment_id' => $c3['id'],
        ], $this->freshToken($e0, $this->dosen))->assertOk();

        $token = $this->freshToken($e0, $this->dosen);
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $e0->id), [
            'feedback_dosen' => 'Perbaiki satuan dan sumber data tabel pada halaman 12.',
            'review_token' => $token,
        ])->assertOk();

        $e0 = $e0->fresh();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $e0->status);
        $requests = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->orderBy('id')->get();
        $this->assertCount(3, $requests);

        return compact('e0', 'c1', 'c2', 'c3', 'requests');
    }

    private function scenarioSubmittedRevision(): array
    {
        ['e0' => $e0, 'c1' => $c1, 'c2' => $c2, 'c3' => $c3, 'requests' => $requests] = $this->scenarioRequestsOnly();

        $draft = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $e0->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi.pdf'),
        ])->assertCreated();
        $r1 = LogbookEntry::findOrFail($draft->json('entry_id'));

        $a1Text = 'Sudah diperbaiki menjadi mol/L.';
        $a2Text = 'Sumber sudah ditambahkan untuk sebagian sampel.';
        $a1 = $this->annotate($r1, $this->mhs, $a1Text, 16, [0.20, 0.30, 0.40, 0.34]);
        $a2 = $this->annotate($r1, $this->mhs, $a2Text, 16, [0.20, 0.36, 0.50, 0.42]);

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $a1['id'], 'perbaikan' => $a1Text, 'status' => 'Sudah'],
            ],
        ], $this->versions($r1)))->assertOk();

        $r1 = $r1->fresh();
        $rows = collect($r1->riwayat_perbaikan)->keyBy('anotasi_comment_id');
        $fullRows = [
            array_merge($rows[$a1['id']], [
                'perbaikan' => $a1Text,
                'status' => 'Sudah',
                'point_id' => $requests[0]->point_id,
                'review_request_id' => $requests[0]->id,
            ]),
            [
                'anotasi_comment_id' => $a2['id'],
                'perbaikan' => $a2Text,
                'status' => 'Sebagian',
                'point_id' => $requests[1]->point_id,
                'review_request_id' => $requests[1]->id,
            ],
        ];
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $fullRows,
        ], $this->versions($r1)))->assertOk();

        $beforeSubmit = LogbookEntry::findOrFail($r1->id);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r1->id), $this->versions($beforeSubmit))
            ->assertOk();
        $r1 = $r1->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->status);

        return compact('e0', 'c1', 'c2', 'c3', 'requests', 'r1', 'a1', 'a2');
    }

    private function pointByPointId(array $projection, int $pointId): array
    {
        $point = collect($projection['points'])->firstWhere('point_id', $pointId);
        $this->assertNotNull($point, 'Poin '.$pointId.' tidak ditemukan di proyeksi.');

        return $point;
    }

    // ============================================================ R1-6 inspeksi

    public function test_r1_inspection_source_pair_must_match_request_point_and_comment(): void
    {
        $s = $this->scenarioRequestsOnly();
        $e0 = $s['e0'];
        $req1 = $s['requests'][0];
        $req2 = $s['requests'][1];
        $c1 = $s['c1'];
        $c2 = $s['c2'];

        $r1 = $this->createRevisionDraft($e0, 'pair.pdf');
        $a1 = $this->annotate($r1, $this->mhs, 'Jawaban satu.', 16, [0.1, 0.1, 0.2, 0.2]);
        $a2 = $this->annotate($r1, $this->mhs, 'Jawaban dua.', 16, [0.3, 0.1, 0.4, 0.2]);

        // komentar_comment_id salah (c2 untuk request yang sumbernya c1) → 422.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $a1['id'], 'perbaikan' => 'Jawaban satu.', 'status' => 'Sudah',
                    'review_request_id' => $req1->id, 'point_id' => $req1->point_id, 'komentar_comment_id' => $c2['id']],
                ['anotasi_comment_id' => $a2['id'], 'perbaikan' => 'Jawaban dua.', 'status' => 'Sebagian',
                    'review_request_id' => $req2->id, 'point_id' => $req2->point_id, 'komentar_comment_id' => $c2['id']],
            ],
        ], $this->versions($r1)))->assertStatus(422);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $r1->fresh()->status);

        // Manipulasi point_id saja (request benar, poin lain) → 422.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $a1['id'], 'perbaikan' => 'Jawaban satu.', 'status' => 'Sudah',
                    'review_request_id' => $req1->id, 'point_id' => $req2->point_id],
                ['anotasi_comment_id' => $a2['id'], 'perbaikan' => 'Jawaban dua.', 'status' => 'Sebagian',
                    'review_request_id' => $req2->id, 'point_id' => $req2->point_id],
            ],
        ], $this->versions($r1)))->assertStatus(422);

        // Pasangan sah (komentar sesuai sumber request) → bisa disimpan dan dikirim.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $a1['id'], 'perbaikan' => 'Jawaban satu.', 'status' => 'Sudah',
                    'review_request_id' => $req1->id, 'point_id' => $req1->point_id, 'komentar_comment_id' => $c1['id']],
                ['anotasi_comment_id' => $a2['id'], 'perbaikan' => 'Jawaban dua.', 'status' => 'Sebagian',
                    'review_request_id' => $req2->id, 'point_id' => $req2->point_id, 'komentar_comment_id' => $c2['id']],
            ],
        ], $this->versions($r1)))->assertOk();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r1->id), $this->versions($r1))->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);
    }

    public function test_r1_inspection_source_resolve_does_not_match_comment_by_text_only(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $s['r1'];
        $c2 = $s['c2'];
        $rows = collect($r1->fresh()->riwayat_perbaikan)->values()->all();
        // ID salah + teks sama persis pada baris tanpa request: tidak boleh menutup komentar sumber.
        unset($rows[0]['review_request_id'], $rows[0]['point_id']);
        $rows[0]['komentar_comment_id'] = 999999;
        $rows[0]['komentar_dosen'] = 'Cantumkan sumber data pada tabel.';
        $r1->update(['riwayat_perbaikan' => $rows]);

        $first = $this->actingAs($this->dosen)->postJson(route('logbook.jawaban-reply', $r1->id), [
            'index' => 0,
            'reply' => 'Terima kasih, akan ditindaklanjuti.',
            'resolve_source' => 1,
        ])->assertOk();
        $this->assertFalse((bool) $first->json('source_resolved'));
        $this->assertSame(PdfComment::STATUS_OPEN, PdfComment::findOrFail($c2['id'])->resolution_status);

        // Pasangan ID yang benar tetap sah dan menutup sumber.
        $rows[0]['komentar_comment_id'] = $c2['id'];
        $r1->update(['riwayat_perbaikan' => $rows]);
        $second = $this->actingAs($this->dosen)->postJson(route('logbook.jawaban-reply', $r1->id), [
            'index' => 0,
            'reply' => 'Terima kasih, akan ditindaklanjuti.',
            'resolve_source' => 1,
        ])->assertOk();
        $this->assertTrue((bool) $second->json('source_resolved'));
        $this->assertSame(PdfComment::STATUS_RESOLVED, PdfComment::findOrFail($c2['id'])->resolution_status);
    }

    public function test_r1_inspection_modern_annotated_note_has_valid_link_and_legacy_does_not(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Catatan Modern');
        $rows = collect($e0->fresh()->riwayat_perbaikan)->values()->all();
        $modernAnnId = (int) ($rows[0]['anotasi_comment_id'] ?? 0);
        $this->assertGreaterThan(0, $modernAnnId);
        $rows[] = [
            'halaman' => 'Hal. 12',
            'komentar_dosen' => 'Perbaiki lagu.',
            'perbaikan' => 'Teks legacy tanpa anotasi.',
            'status' => 'Sudah',
        ];
        $e0->update(['riwayat_perbaikan' => $rows]);

        $p = $this->project($e0, $this->dosen);
        $modern = collect($p['points'])->first(function ($item) use ($modernAnnId) {
            return collect($item['responses'] ?? [])->contains('anotasi_comment_id', $modernAnnId);
        });
        $this->assertNotNull($modern, 'Catatan modern beranotasi harus ada di proyeksi.');
        $this->assertTrue($modern['legacy']);
        $this->assertSame('catatan', $modern['origin']);
        $this->assertNull($modern['point_id']);
        $this->assertTrue($modern['location_available']);
        $this->assertSame(12, (int) ($modern['location']['page'] ?? 0));
        $modernResp = collect($modern['responses'])->firstWhere('anotasi_comment_id', $modernAnnId);
        $this->assertTrue($modernResp['tautan_valid']);
        $this->assertTrue($modernResp['evidence_available']);

        $legacy = collect($p['points'])->first(fn ($item) => ($item['text'] ?? null) === 'Teks legacy tanpa anotasi.');
        $this->assertNotNull($legacy);
        $this->assertTrue($legacy['legacy']);
        $this->assertFalse($legacy['location_available']);
        $this->assertNull($legacy['location']);
    }

    public function test_r1_inspection_obligations_use_stored_source_cycle_not_latest_parent_cycle(): void
    {
        $s = $this->scenarioRequestsOnly('Topik Siklus Sumber');
        $e0 = $s['e0'];
        $r1 = $this->createRevisionDraft($e0, 'child-cycle.pdf');
        $this->assertSame(1, (int) $r1->review_source_cycle);
        // Induk bergerak ke siklus lebih baru; kewajiban anak tetap putaran terbit 1.
        $e0->update(['review_cycle' => 2]);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r1->id), $this->versions($r1))
            ->assertStatus(422);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $r1->fresh()->status);
    }

    public function test_r1_inspection_decision_reads_entry_only_after_program_lock(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Urutan Kunci');
        $token = $this->freshToken($e0, $this->dosen);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $e0->id), [
            'review_token' => $token,
        ])->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        $firstProgram = $queries->search(fn ($q) => str_contains($q, 'from "mahasiswa_ta"') && str_contains($q, 'where "mahasiswa_ta"."id" ='));
        $this->assertNotFalse($firstProgram, 'Kunci program tidak terlihat di query log.');
        $entryReadsBefore = $queries->take($firstProgram)->filter(
            fn ($q) => str_contains($q, 'from "logbook_entries"')
                && (str_contains($q, '"logbook_entries"."id" =') || str_contains($q, 'where "id" ='))
        )->count();
        $this->assertSame(1, $entryReadsBefore, 'Hanya route binding entri yang boleh membaca entri sebelum kunci program.');
    }

    // ============================================================ R1-5 G penilaian

    public function test_r1_g_assessment_always_requires_fresh_version_and_auth_conflict_invalid_order(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $s['r1'];
        $req2 = $s['requests'][1];
        $oldToken = $this->freshToken($r1, $this->dosen);

        // Perlu perbaikan dengan versi segar → blokir aktif.
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Sumber data belum lengkap.',
            'point_id' => $req2->point_id,
            'review_request_id' => $req2->id,
        ], $oldToken)->assertOk();
        $this->assertSame(1, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->where('decision', 'perlu_perbaikan')->count());

        // Terima dengan versi lama (eksplisit basi) → 409, blokir tetap.
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'point_id' => $req2->point_id,
            'review_request_id' => $req2->id,
        ], $oldToken)->assertStatus(409);
        $this->assertSame(1, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->where('decision', 'perlu_perbaikan')->count());
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->where('decision', 'terima')->count());

        // Tanpa versi / null / kosong bukan jalan pintas (409), blokir tetap.
        foreach ([null, '', 'null'] as $badToken) {
            $payload = [
                'decision' => LogbookReviewAssessment::DECISION_TERIMA,
                'point_id' => $req2->point_id,
                'review_request_id' => $req2->id,
            ];
            if ($badToken === 'null') {
                $payload['review_token'] = null;
            } elseif ($badToken !== null) {
                $payload['review_token'] = $badToken;
            }
            $this->assess($r1, $this->dosen, $payload, null)->assertStatus(409);
        }
        $this->assertSame(1, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->where('decision', 'perlu_perbaikan')->count());
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->where('decision', 'terima')->count());

        // Otorisasi sebelum versi: non-reviewer tetap 403.
        $this->assess($r1, $this->dosenLuar, [
            'decision' => 'tidak-valid',
        ], $oldToken)->assertForbidden();
        $this->assess($r1, $this->mhs, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'point_id' => $req2->point_id,
        ], null)->assertForbidden();

        // Versi eksplisit basi didahulukan dari 422 invalid.
        $this->assess($r1, $this->dosen, [
            'decision' => 'tidak-valid',
        ], $oldToken)->assertStatus(409);

        // Kontrol positif: versi segar dengan payload invalid → 422 tanpa mutasi.
        $freshToken = $this->freshToken($r1, $this->dosen);
        $this->assess($r1, $this->dosen, [
            'decision' => 'tidak-valid',
        ], $freshToken)->assertStatus(422);
        $this->assertSame(1, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->where('decision', 'perlu_perbaikan')->count());

        // Kontrol positif: Terima dengan versi segar menghapus blokir.
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'point_id' => $req2->point_id,
            'review_request_id' => $req2->id,
        ], $freshToken)->assertOk();
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->where('decision', 'perlu_perbaikan')->count());
        $this->assertSame(1, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->where('decision', 'terima')->count());
        $p = $this->project($r1, $this->dosen);
        $this->assertSame(0, $p['review']['blocked']);
        $this->assertSame('accepted', $this->pointByPointId($p, $req2->point_id)['verification']);
    }

    // ============================================================ R1-4 F draf

    public function test_r1_f_draft_cas_version_stale_delete_and_retry_recreate(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Draft F');
        $url = route('review-drafts.store');

        // Draf awal (versi 0 → 1).
        $initial = $this->actingAs($this->dosen)->postJson($url, [
            'logbook_entry_id' => $e0->id,
            'feedback_dosen' => 'awal',
            'review_decision' => 'revisi',
            'draft_version' => 0,
        ])->assertOk();
        $T = (int) $initial->json('draft_version');
        $this->assertSame(1, $T);

        // Simpan feedback 'baru' memakai T (versi yang dipegang tab).
        $updated = $this->actingAs($this->dosen)->postJson($url, [
            'logbook_entry_id' => $e0->id,
            'feedback_dosen' => 'baru',
            'review_decision' => 'revisi',
            'draft_version' => $T,
        ])->assertOk();
        $freshT = (int) $updated->json('draft_version');
        $this->assertGreaterThan($T, $freshT);
        $this->assertSame('baru', ReviewDraft::where('logbook_entry_id', $e0->id)->where('user_id', $this->dosen->id)->value('feedback_dosen'));

        // Simpan feedback 'lama' dengan T yang sama (sekarang basi) → 409, tidak menimpa.
        $this->actingAs($this->dosen)->postJson($url, [
            'logbook_entry_id' => $e0->id,
            'feedback_dosen' => 'lama',
            'review_decision' => 'approve',
            'draft_version' => $T,
        ])->assertStatus(409);
        $this->assertSame('baru', ReviewDraft::where('logbook_entry_id', $e0->id)->where('user_id', $this->dosen->id)->value('feedback_dosen'));

        // Kontrol positif: simpan ulang dengan versi segar dari respons berhasil.
        $second = $this->actingAs($this->dosen)->postJson($url, [
            'logbook_entry_id' => $e0->id,
            'feedback_dosen' => 'baru v2',
            'review_decision' => 'revisi',
            'draft_version' => $freshT,
        ])->assertOk();
        $T2 = (int) $second->json('draft_version');
        $this->assertGreaterThan($freshT, $T2);
        $this->assertSame('baru v2', ReviewDraft::where('logbook_entry_id', $e0->id)->where('user_id', $this->dosen->id)->value('feedback_dosen'));

        // Delete dari tab lama memakai versi lama → 409, draf baru tetap ada.
        $this->actingAs($this->dosen)->deleteJson(route('review-drafts.destroy', $e0->id), [
            'draft_version' => $freshT,
        ])->assertStatus(409);
        $this->assertSame('baru v2', ReviewDraft::where('logbook_entry_id', $e0->id)->where('user_id', $this->dosen->id)->value('feedback_dosen'));

        $deleted = $this->actingAs($this->dosen)->deleteJson(route('review-drafts.destroy', $e0->id), [
            'draft_version' => $T2,
        ])->assertOk();
        $T3 = (int) $deleted->json('draft_version');
        $this->assertGreaterThan($T2, $T3);
        $this->assertDatabaseMissing('review_drafts', ['logbook_entry_id' => $e0->id, 'user_id' => $this->dosen->id]);

        // Retry create memakai versi usang (T2) → 409, tidak membuat draf.
        $this->actingAs($this->dosen)->postJson($url, [
            'logbook_entry_id' => $e0->id,
            'feedback_dosen' => 'recreate stale',
            'draft_version' => $T2,
        ])->assertStatus(409);
        $this->assertDatabaseMissing('review_drafts', ['logbook_entry_id' => $e0->id, 'user_id' => $this->dosen->id]);

        // Recreate dengan versi tombstone terkini (T3) → 200, versi segar.
        $recreated = $this->actingAs($this->dosen)->postJson($url, [
            'logbook_entry_id' => $e0->id,
            'feedback_dosen' => 'dibuat ulang',
            'draft_version' => $T3,
        ])->assertOk();
        $this->assertGreaterThan($T3, (int) $recreated->json('draft_version'));
        $this->assertSame('dibuat ulang', ReviewDraft::where('logbook_entry_id', $e0->id)->where('user_id', $this->dosen->id)->value('feedback_dosen'));
    }

    public function test_r1_f_draft_cycle_isolation_after_other_decides_and_reopen(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $s['r1'];
        $url = route('review-drafts.store');
        $draftText = 'Draf privat dosen dua siklus satu.';

        $saved = $this->actingAs($this->dosen2)->postJson($url, [
            'logbook_entry_id' => $r1->id,
            'feedback_dosen' => $draftText,
            'review_decision' => 'revisi',
            'draft_version' => 0,
            'review_cycle' => 1,
        ])->assertOk();
        $v1 = (int) $saved->json('draft_version');
        $this->assertSame(1, (int) ReviewDraft::where('logbook_entry_id', $r1->id)->where('user_id', $this->dosen2->id)->value('cycle'));

        // Dosen 1 memutuskan; reopen → siklus 2.
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $r1->id), [
            'confirm_unreviewed' => 1,
            'review_token' => $this->freshToken($r1, $this->dosen),
        ])->assertOk();
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen', $r1->id), [
            'review_token' => $this->freshToken($r1, $this->dosen),
        ])->assertOk();
        $this->assertSame(2, (int) $r1->fresh()->review_cycle);

        // Data privat dosen lain tidak dihapus, tetapi tidak terbawa ke siklus baru.
        $this->assertDatabaseHas('review_drafts', [
            'logbook_entry_id' => $r1->id, 'user_id' => $this->dosen2->id, 'feedback_dosen' => $draftText, 'cycle' => 1,
        ]);
        $this->actingAs($this->dosen2)->get(route('logbook.show', $r1))
            ->assertOk()->assertDontSee($draftText, false);
        $this->actingAs($this->dosen2)->get(route('quick-review.index', ['item' => $r1->id]))
            ->assertOk()->assertDontSee($draftText, false);
        $materials = $this->actingAs($this->dosen2)->get(route('materials-review.index'))->assertOk();
        $materials->assertDontSee($draftText, false);
        $this->assertStringNotContainsString('Draf keputusan tersimpan', $materials->getContent());

        // Endpoint draf: tab siklus 1 ditolak pada siklus 2; versi siklus 1 tidak menyentuh siklus 2.
        $this->actingAs($this->dosen2)->postJson($url, [
            'logbook_entry_id' => $r1->id,
            'feedback_dosen' => 'Dari tab siklus satu.',
            'draft_version' => $v1,
            'review_cycle' => 1,
        ])->assertStatus(409);
        $this->actingAs($this->dosen2)->deleteJson(route('review-drafts.destroy', $r1->id), [
            'draft_version' => $v1,
            'review_cycle' => 1,
        ])->assertStatus(409);
        $this->assertDatabaseHas('review_drafts', [
            'logbook_entry_id' => $r1->id, 'user_id' => $this->dosen2->id, 'feedback_dosen' => $draftText, 'cycle' => 1,
        ]);

        // Simpan draf siklus 2 dengan versi/cakupan segar; draf siklus lama tetap.
        $new = $this->actingAs($this->dosen2)->postJson($url, [
            'logbook_entry_id' => $r1->id,
            'feedback_dosen' => 'Draf siklus dua.',
            'review_decision' => 'approve',
            'draft_version' => 0,
            'review_cycle' => 2,
        ])->assertOk();
        $this->assertGreaterThan(0, (int) $new->json('draft_version'));
        $this->assertSame(1, ReviewDraft::where('logbook_entry_id', $r1->id)->where('user_id', $this->dosen2->id)->where('cycle', 1)->count());
        $this->assertSame('Draf siklus dua.', ReviewDraft::where('logbook_entry_id', $r1->id)->where('user_id', $this->dosen2->id)->where('cycle', 2)->value('feedback_dosen'));
        $this->actingAs($this->dosen2)->get(route('logbook.show', $r1))
            ->assertOk()->assertSee('Draf siklus dua.', false)->assertDontSee($draftText, false);
        $this->actingAs($this->dosen2)->get(route('quick-review.index', ['item' => $r1->id]))
            ->assertOk()->assertSee('Draf siklus dua.', false)->assertDontSee($draftText, false);
    }

    // ============================================================ R1-3 D/E tab lama & replay

    public function test_r1_de_stale_archive_after_reopen_and_replay_approve_without_version(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik DE');
        Notification::fake();
        $beforeApproveToken = $this->freshToken($e0, $this->dosen);

        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $e0->id), [
            'feedback_dosen' => 'Disetujui awal.',
            'review_token' => $beforeApproveToken,
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $e0->fresh()->status);
        $afterApproveToken = $this->freshToken($e0, $this->dosen);
        $this->assertNotSame($beforeApproveToken, $afterApproveToken);

        // Reopen dengan versi sebelum approve eksplisit basi → bukan jalan pintas.
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen', $e0->id), [
            'review_token' => $beforeApproveToken,
        ])->assertStatus(409);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $e0->fresh()->status);

        // Buka kembali dengan versi terkini.
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen', $e0->id), [
            'review_token' => $afterApproveToken,
        ])->assertOk();
        $reopened = $e0->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $reopened->status);
        $this->assertSame(2, (int) $reopened->review_cycle);
        $decisionsBefore = LogbookReviewDecision::where('logbook_entry_id', $e0->id)->count();
        $this->assertSame(1, $decisionsBefore);

        // Arsip dari tab lama memakai versi sebelum approve → konflik, state tetap.
        $this->actingAs($this->dosen)->postJson(route('logbook.archive', $e0->id), [
            'archive_reason' => 'Arsip dari tab lama.',
            'review_token' => $beforeApproveToken,
        ])->assertStatus(409)->assertJsonPath('error', 'conflict');
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $e0->fresh()->status);
        $this->assertSame(2, (int) $e0->fresh()->review_cycle);
        $this->assertSame($decisionsBefore, LogbookReviewDecision::where('logbook_entry_id', $e0->id)->count());
        $this->assertDatabaseMissing('logbook_entries', ['id' => $e0->id, 'status' => LogbookEntry::STATUS_ARCHIVED]);

        // Ulangi persis approve awal tanpa versi setelah reopen → tolak, tanpa efek.
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $e0->id), [
            'feedback_dosen' => 'Disetujui awal.',
        ])->assertStatus(409);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $e0->fresh()->status);
        $this->assertSame(2, (int) $e0->fresh()->review_cycle);
        $this->assertSame($decisionsBefore, LogbookReviewDecision::where('logbook_entry_id', $e0->id)->count());
    }

    public function test_r1_de_quick_archive_reopen_revisi_batch_and_admin_per_entry_versions(): void
    {
        // Quick archiveNext memakai versi lama → konflik, antrean tidak maju.
        $q = $this->makeSubmittedLogbook('Topik Quick DE');
        $preApprove = $this->freshToken($q, $this->dosen);
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $q->id), [
            'review_token' => $preApprove,
        ])->assertOk();
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen', $q->id), [
            'review_token' => $this->freshToken($q, $this->dosen),
        ])->assertOk();
        $this->assertSame(2, (int) $q->fresh()->review_cycle);
        $decisionsQ = LogbookReviewDecision::where('logbook_entry_id', $q->id)->count();
        $resp = $this->actingAs($this->dosen)->postJson(route('quick-review.archive-next', $q->id), [
            'archive_reason' => 'Dari tab lama.',
            'review_token' => $preApprove,
        ]);
        $resp->assertStatus(409);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $q->fresh()->status);
        $this->assertSame(2, (int) $q->fresh()->review_cycle);
        $this->assertSame($decisionsQ, LogbookReviewDecision::where('logbook_entry_id', $q->id)->count());
        // Kontrol positif: versi terkini mengarsipkan dan mencatat keputusan.
        $this->actingAs($this->dosen)->postJson(route('quick-review.archive-next', $q->id), [
            'archive_reason' => 'Arsip versi terkini.',
            'review_token' => $this->freshToken($q, $this->dosen),
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_ARCHIVED, $q->fresh()->status);
        $this->assertSame($decisionsQ + 1, LogbookReviewDecision::where('logbook_entry_id', $q->id)->count());

        // reopenRevisi: versi basi ditolak; versi segar mencatat keputusan baru.
        $rr = $this->makeSubmittedLogbook('Topik Reopen Revisi DE');
        $tokenBeforeApprove = $this->freshToken($rr, $this->dosen);
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $rr->id), [
            'feedback_dosen' => 'Disetujui.',
            'review_token' => $tokenBeforeApprove,
        ])->assertOk();
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen-revisi', $rr->id), [
            'feedback_dosen' => 'Mohon revisi pembahasan hasil.',
            'review_token' => $tokenBeforeApprove,
        ])->assertStatus(409);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $rr->fresh()->status);
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen-revisi', $rr->id), [
            'feedback_dosen' => 'Mohon revisi pembahasan hasil.',
            'review_token' => $this->freshToken($rr, $this->dosen),
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $rr->fresh()->status);

        // Batch materials: versi + konfirmasi per entri terpisah.
        $s = $this->scenarioSubmittedRevision();
        $b = $s['r1'];
        $tokenB = $this->freshToken($b, $this->dosen);
        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$b->id],
            'versions' => [$b->id => $tokenB],
            'confirmations' => [$b->id => 1],
        ])->assertRedirect();
        $resB = session('bulk_review_results');
        $this->assertSame('diproses', $resB[$b->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $b->fresh()->status);

        // Batch menolak versi basi secara eksplisit tanpa menyetujui.
        $s2 = $this->scenarioSubmittedRevision();
        $c = $s2['r1'];
        $staleB = $this->freshToken($c, $this->dosen);
        // Perubahan state membuat token basi.
        $this->assess($c, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TINJAU_NANTI,
            'note' => 'Tinjau nanti.',
            'point_id' => $s2['requests'][0]->point_id,
        ], $this->freshToken($c, $this->dosen))->assertOk();
        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$c->id],
            'versions' => [$c->id => $staleB],
            'confirmations' => [$c->id => 1],
        ])->assertRedirect();
        $resC = session('bulk_review_results');
        $this->assertSame('perlu_konfirmasi', $resC[$c->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $c->fresh()->status);

        // Admin bulk: hasil per entri, alasan aman, blokir tidak dilewati.
        $admin = $this->makeUser('Admin R1', 'admin', ['registration_status' => 'active']);
        $admin->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'admin.bulk-review', 'guard_name' => 'web']));
        $s3 = $this->scenarioSubmittedRevision();
        $blocked = $s3['r1'];
        $privateNote = 'Catatan privat rahasia admin tidak boleh bocor.';
        $this->assess($blocked, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => $privateNote,
            'point_id' => $s3['requests'][0]->point_id,
        ], $this->freshToken($blocked, $this->dosen))->assertOk();
        // Token fixture dihitung dari keadaan server (admin tidak diberi akses proyeksi privat).
        $adminToken = app(\App\Services\Logbook\ReviewRoundService::class)->token($blocked->fresh());
        $this->actingAs($admin)->post(route('admin.bulk'), [
            'action' => 'approve',
            'ids' => [$blocked->id],
            'versions' => [$blocked->id => $adminToken],
            'confirmations' => [$blocked->id => 1],
        ])->assertRedirect();
        $adminResults = session('bulk_review_results');
        $this->assertIsArray($adminResults);
        $this->assertArrayHasKey($blocked->id, $adminResults);
        $this->assertSame('diblokir', $adminResults[$blocked->id]['status']);
        $this->assertStringNotContainsString($privateNote, json_encode($adminResults));
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $blocked->fresh()->status);
        $this->assertSame('0 entri berhasil diproses.', session('success'));
    }

    // ============================================================ R1-2 C sumber & riwayat

    public function test_r1_c_continued_request_keeps_original_source_snapshot_across_repeats_and_rename(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $e0 = $s['e0'];
        $r1 = $s['r1'];
        $req1 = $s['requests'][0];
        $req2 = $s['requests'][1];
        $c2 = $s['c2'];

        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'point_id' => $req1->point_id,
            'review_request_id' => $req1->id,
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Lengkapi sumber data untuk seluruh sampel.',
            'point_id' => $req2->point_id,
            'review_request_id' => $req2->id,
        ], $this->freshToken($r1, $this->dosen))->assertOk();

        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $r1->id), [
            'feedback_dosen' => 'Terima satuan; perbaiki kelengkapan sumber data.',
            'review_token' => $this->freshToken($r1, $this->dosen),
        ])->assertOk();

        $new = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->firstOrFail();
        $this->assertSame((int) $req2->point_id, (int) $new->point_id);
        $this->assertNotSame((int) $req2->id, (int) $new->id);
        $this->assertSame((int) $e0->id, (int) $new->source_entry_id, 'Anotasi sumber tetap menunjuk entri asli.');
        $this->assertSame((int) $c2['id'], (int) $new->source_comment_id);
        $this->assertSame((int) $e0->file_version, (int) $new->source_file_version);
        $this->assertSame($e0->lampiran_path, $new->source_file_path);
        $this->assertSame((int) $this->dosen->id, (int) $new->author_id);
        $this->assertSame('Dosen R1', $new->author_name);
        $this->assertSame('Dosen R1', $new->source_author_name);
        $this->assertSame(12, (int) $new->page_number, 'Halaman sumber 12, bukan halaman dokumen revisi.');
        $this->assertSame(0.30, (float) $new->location['x1']);
        $this->assertSame('Cantumkan sumber data pada tabel.', $new->text_snapshot);

        // Rename akun sesudah terbit: snapshot penerbit/sumber tidak berubah.
        $this->dosen->update(['name' => 'Dosen R1 Renamed']);
        $p = $this->project($r1, $this->dosen2);
        $payloadNew = collect($p['points'])->firstWhere('point_id', $req2->point_id)['requests'];
        $publishedNew = collect($payloadNew)->firstWhere('id', (int) $new->id);
        $this->assertSame('Dosen R1', $publishedNew['author_name']);
        $this->assertSame('Dosen R1', $publishedNew['source_author_name']);
        $this->assertSame((int) $e0->id, (int) $publishedNew['source_entry_id']);
        $this->assertTrue($publishedNew['source_link_valid']);
        $this->assertArrayNotHasKey('source_file_path', $publishedNew, 'Path storage privat tidak boleh dikirim.');
        $this->assertStringNotContainsString('lampiran/', json_encode($p));

        // Lanjutan kedua (R2): tetap menunjuk anotasi asli entri E0 halaman 12.
        $r2draft = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $r1->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi2.pdf'),
        ])->assertCreated();
        $r2 = LogbookEntry::findOrFail($r2draft->json('entry_id'));
        $a = $this->annotate($r2, $this->mhs, 'Sumber sudah dilengkapi seluruhnya.', 20, [0.2, 0.2, 0.4, 0.3]);
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r2->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'anotasi_comment_id' => $a['id'],
                'perbaikan' => 'Sumber sudah dilengkapi seluruhnya.',
                'status' => 'Sudah',
                'point_id' => $req2->point_id,
                'review_request_id' => $new->id,
            ]],
        ], $this->versions($r2)))->assertOk();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r2->id), $this->versions($r2))->assertOk();

        $this->assess($r2, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Tambahkan nomor tabel sumber.',
            'point_id' => $req2->point_id,
        ], $this->freshToken($r2, $this->dosen))->assertOk();
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $r2->id), [
            'feedback_dosen' => 'Perbaiki penomoran sumber data pada tabel.',
            'review_token' => $this->freshToken($r2, $this->dosen),
        ])->assertOk();

        $third = LogbookReviewRequest::where('logbook_entry_id', $r2->id)->firstOrFail();
        $this->assertSame((int) $req2->point_id, (int) $third->point_id);
        $this->assertSame((int) $e0->id, (int) $third->source_entry_id);
        $this->assertSame((int) $c2['id'], (int) $third->source_comment_id);
        $this->assertSame((int) $e0->file_version, (int) $third->source_file_version);
        $this->assertSame(12, (int) $third->page_number);
        $this->assertSame('Cantumkan sumber data pada tabel.', $third->text_snapshot);
        $this->assertSame('Dosen R1 Renamed', $third->author_name);
        $this->assertSame('Dosen R1', $third->source_author_name);
    }

    public function test_r1_c_source_missing_or_version_mismatch_never_links_wrong_file(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $e0 = $s['e0'];
        $r1 = $s['r1'];
        $req2 = $s['requests'][1];
        $c2 = $s['c2'];
        $this->assertTrue($this->requestPayload($this->project($r1, $this->dosen), $req2->point_id, $req2->id)['source_link_valid']);

        // Sumber dihapus: teks snapshot tetap, tetapi tautan/lokasi tidak sah.
        PdfComment::whereKey($c2['id'])->delete();
        $afterDelete = $this->requestPayload($this->project($r1, $this->dosen), $req2->point_id, $req2->id);
        $this->assertSame('Cantumkan sumber data pada tabel.', $afterDelete['text']);
        $this->assertFalse($afterDelete['source_link_valid']);
        $this->assertFalse($afterDelete['location_available']);
        $this->assertNull($afterDelete['location']);
        $this->assertArrayNotHasKey('source_file_path', $afterDelete);

        // Versi berkas sumber tidak cocok: jangan menautkan koordinat/berkas salah.
        $s2 = $this->scenarioRequestsOnly('Topik Versi Sumber');
        $r1b = $this->createRevisionDraft($s2['e0'], 'versi-sumber.pdf');
        // Proyeksi dosen hanya untuk entri terkirim; draft bukan inti tes ini.
        $r1b->update(['status' => LogbookEntry::STATUS_SUBMITTED, 'submitted_at' => now()]);
        $e0b = $s2['e0']->fresh();
        $e0b->update(['file_version' => (int) $e0b->file_version + 1]);
        $reqB = $s2['requests'][1];
        $payloadB = $this->requestPayload($this->project($r1b->fresh(), $this->dosen), $reqB->point_id, $reqB->id);
        $this->assertSame('Cantumkan sumber data pada tabel.', $payloadB['text']);
        $this->assertFalse($payloadB['source_link_valid']);
        $this->assertFalse($payloadB['location_available']);
        $this->assertNull($payloadB['location']);
    }

    public function test_r1_c_decision_snapshots_remain_immutable_after_reopen_revisi(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Snapshot');
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $e0->id), [
            'feedback_dosen' => 'Disetujui awal.',
            'review_token' => $this->freshToken($e0, $this->dosen),
        ])->assertOk();
        $first = LogbookReviewDecision::where('logbook_entry_id', $e0->id)->firstOrFail();
        $this->assertSame('approve', $first->decision);
        $this->assertSame('Disetujui awal.', $first->feedback_snapshot);

        $newFeedback = 'Mohon revisi pembahasan hasil pengujian.';
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen-revisi', $e0->id), [
            'feedback_dosen' => $newFeedback,
            'review_token' => $this->freshToken($e0, $this->dosen),
        ])->assertOk();

        $fresh = $e0->fresh();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $fresh->status);
        $this->assertSame(2, (int) $fresh->review_cycle);
        $this->assertSame($newFeedback, $fresh->feedback_dosen);

        $firstAfter = LogbookReviewDecision::whereKey($first->id)->firstOrFail();
        $this->assertSame('approve', $firstAfter->decision);
        $this->assertSame('Disetujui awal.', $firstAfter->feedback_snapshot, 'Snapshot keputusan lama tidak boleh berubah.');
        $latest = LogbookReviewDecision::where('logbook_entry_id', $e0->id)->orderByDesc('id')->first();
        $this->assertSame(2, LogbookReviewDecision::where('logbook_entry_id', $e0->id)->count());
        $this->assertSame('revisi', $latest->decision);
        $this->assertSame(2, (int) $latest->cycle);
        $this->assertSame($newFeedback, $latest->feedback_snapshot);
    }

    private function requestPayload(array $projection, int $pointId, int $requestId): array
    {
        $point = collect($projection['points'])->firstWhere('point_id', $pointId);
        $this->assertNotNull($point);
        $request = collect($point['requests'])->firstWhere('id', $requestId);
        $this->assertNotNull($request);

        return $request;
    }

    private function createRevisionDraft(LogbookEntry $parent, string $pdfName): LogbookEntry
    {
        $draft = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf($pdfName),
        ])->assertCreated();

        return LogbookEntry::findOrFail($draft->json('entry_id'));
    }

    // ============================================================ R1-1 A/B status & privasi

    public function test_r1_ab_status_and_privacy_across_reviewers_and_rounds(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $s['r1'];
        $req1 = $s['requests'][0];
        $req2 = $s['requests'][1];

        // Sesaat setelah submit: 2 pending, 0 blocked, tanpa own_assessment induk.
        $p = $this->project($r1, $this->dosen);
        $this->assertSame(0, $p['review']['blocked']);
        $this->assertSame(2, $p['review']['pending']);
        $this->assertSame(0, $p['review']['accepted']);
        $this->assertSame([], $p['review']['accepted_point_ids']);
        $this->assertSame([$req1->point_id, $req2->point_id], $p['review']['pending_point_ids']);
        $this->assertSame('pending', $this->pointByPointId($p, $req1->point_id)['verification']);
        $this->assertSame('pending', $this->pointByPointId($p, $req2->point_id)['verification']);
        foreach ($p['points'] as $point) {
            $this->assertArrayNotHasKey('own_assessment', $point, 'Penilaian induk tidak boleh terbawa ke revisi.');
        }

        // A terima satuan; A perlu perbaikan sumber; B terima sumber. Semua versi segar.
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'point_id' => $req1->point_id,
            'review_request_id' => $req1->id,
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Sumber data belum lengkap untuk semua sampel.',
            'point_id' => $req2->point_id,
            'review_request_id' => $req2->id,
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        $this->assess($r1, $this->dosen2, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'point_id' => $req2->point_id,
            'review_request_id' => $req2->id,
        ], $this->freshToken($r1, $this->dosen2))->assertOk();

        // Kartu, filter, ringkasan, izin Setujui sepakat: 1 diterima, 1 diblokir.
        foreach ([$this->dosen, $this->dosen2] as $viewer) {
            $pv = $this->project($r1, $viewer);
            $this->assertSame(1, $pv['review']['accepted']);
            $this->assertSame(1, $pv['review']['blocked']);
            $this->assertSame(0, $pv['review']['pending']);
            $this->assertFalse($pv['review']['can_approve']);
            $this->assertTrue($pv['review']['approval_blocked']);
            $this->assertSame('accepted', $this->pointByPointId($pv, $req1->point_id)['verification']);
            $this->assertSame('blocked', $this->pointByPointId($pv, $req2->point_id)['verification']);
            $this->assertSame([$req2->point_id], $pv['review']['blocking_point_ids']);

            $blockedFilter = $this->project($r1, $viewer, ['filter' => 'blocked']);
            $this->assertSame([$req2->point_id], array_column($blockedFilter['points'], 'point_id'));
            $this->assertSame($pv['summary'], $blockedFilter['summary']);
        }

        // Reviewer lain tidak melihat note draf privat dosen A.
        $pB = $this->project($r1, $this->dosen2);
        $this->assertStringNotContainsString('Sumber data belum lengkap untuk semua sampel.', json_encode($pB));
        $ownA = $this->project($r1, $this->dosen);
        $this->assertSame('Sumber data belum lengkap untuk semua sampel.', $this->pointByPointId($ownA, $req2->point_id)['own_assessment']['note']);
        $this->assertSame('terima', $this->pointByPointId($ownA, $req1->point_id)['own_assessment']['decision']);

        // Mahasiswa/non-reviewer tidak melihat status/angka/teks penilaian privat.
        $pMhs = $this->project($r1, $this->mhs);
        $this->assertSame(0, $pMhs['summary']['verified_accepted']);
        foreach ($pMhs['points'] as $point) {
            $this->assertSame('pending', $point['verification']);
            $this->assertArrayNotHasKey('own_assessment', $point);
        }
        $encodedStudent = json_encode($pMhs);
        $this->assertStringNotContainsString('Sumber data belum lengkap untuk semua sampel.', $encodedStudent);
        $this->assertStringNotContainsString('Perbaiki satuan konsentrasi menjadi mol/L.', $encodedStudent);

        // Izin Setujui diblokir untuk dosen kedua.
        $this->actingAs($this->dosen2)->postJson(route('logbook.approve', $r1->id), [
            'confirm_unreviewed' => 1,
            'review_token' => $this->freshToken($r1, $this->dosen2),
        ])->assertStatus(409)->assertJsonPath('error', 'blocked')->assertJsonPath('blocking_count', 1);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);
        $this->assertSame(0, LogbookReviewDecision::where('logbook_entry_id', $r1->id)->count());
    }
}
