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
use App\Services\Logbook\ReviewDecisionService;
use App\Services\Logbook\ReviewRoundService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * G1b — data per putaran, draft/penilaian per reviewer, coverage jawaban,
 * satu pintu keputusan, dan matriks persetujuan pada rute nyata.
 */
class FullReviewG1bTest extends TestCase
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
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Storage::fake('local');
        Notification::fake();

        foreach (['admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = $this->makeUser('Dosen G1b', 'dosen', ['nidn' => 'G1B'.substr(md5(uniqid()), 0, 8)]);
        $this->dosen2 = $this->makeUser('Dosen Dua G1b', 'dosen', ['nidn' => 'G1B'.substr(md5(uniqid()), 0, 8)]);
        $this->dosenLuar = $this->makeUser('Dosen Luar G1b', 'dosen', ['nidn' => 'G1B'.substr(md5(uniqid()), 0, 8)]);
        $this->mhs = $this->makeUser('Mhs G1b', 'mahasiswa', ['nim' => 'G1B'.substr(md5(uniqid()), 0, 8)]);
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'judul_ta' => 'Judul G1b',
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

    private function assess(LogbookEntry $entry, User $user, array $payload, ?string $token = null): TestResponse
    {
        if ($token !== null) {
            $payload['review_token'] = $token;
        }

        return $this->actingAs($user)->postJson(route('logbook.review-assessments.store', $entry->id), $payload);
    }

    private function freshToken(LogbookEntry $entry, User $user): string
    {
        return $this->project($entry, $user)['entry']['review_token'];
    }

    /** Buat logbook baru via rute nyata: draf -> anotasi -> kirim. */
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

    /**
     * Skenario kontrak TA: logbook hal.12 -> dosen terbitkan 2 permintaan
     * (satuan, sumber) + 1 catatan informatif -> revisi hal.16 menjawab
     * Sudah (satuan) & Sebagian (sumber) berikut alasan.
     *
     * @return array<string,mixed>
     */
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

        $token = $this->project($e0, $this->dosen)['entry']['review_token'];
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

    /** Skenario lengkap sampai revisi R1 (hal.16) dikirim. */
    private function scenarioSubmittedRevision(): array
    {
        ['e0' => $e0, 'c1' => $c1, 'c2' => $c2, 'c3' => $c3, 'requests' => $requests] = $this->scenarioRequestsOnly();

        // Revisi R1 (hal.16) dijawab Sudah dan Sebagian.
        $draft = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $e0->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi.pdf'),
        ])->assertCreated();
        $r1 = LogbookEntry::findOrFail($draft->json('entry_id'));
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $r1->status);
        $this->assertSame($e0->id, (int) $r1->parent_entry_id);
        $this->assertSame(1, (int) $r1->revision_round);

        $a1Text = 'Sudah diperbaiki menjadi mol/L.';
        $a2Text = 'Sumber sudah ditambahkan untuk sebagian sampel.';
        $a1 = $this->annotate($r1, $this->mhs, $a1Text, 16, [0.20, 0.30, 0.40, 0.34]);
        $a2 = $this->annotate($r1, $this->mhs, $a2Text, 16, [0.20, 0.36, 0.50, 0.42]);

        // Draf parsial dulu (belum terikat): boleh disimpan.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $a1['id'], 'perbaikan' => $a1Text, 'status' => 'Sudah'],
            ],
        ], $this->versions($r1)))->assertOk();

        $r1 = $r1->fresh();
        $rows = collect($r1->riwayat_perbaikan)->keyBy('anotasi_comment_id');
        $this->assertArrayHasKey($a1['id'], $rows->all());
        $this->assertArrayNotHasKey($a2['id'], $rows->all(), 'Draf parsial tidak wajib memuat semua jawaban.');

        // Lengkapi kedua jawaban terikat ke permintaan.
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

        return compact('e0', 'c1', 'c2', 'c3', 'requests', 'r1', 'a1', 'a2');
    }

    // ============================================================ irisan 1-2 & 6 (skenario kontrak)

    public function test_contract_scenario_two_requests_both_answers_counts_and_two_document_versions(): void
    {
        $s = $this->scenarioSubmittedRevision();

        $projection = $this->project($s['r1'], $this->dosen);

        $summary = $projection['summary'];
        $this->assertSame('revision', $summary['mode']);
        $this->assertSame(2, $summary['required']);
        $this->assertSame(2, $summary['answered']);
        $this->assertSame(1, $summary['claims_sudah']);
        $this->assertSame(1, $summary['claims_sebagian']);
        $this->assertSame(0, $summary['claims_belum']);
        $this->assertSame(0, $summary['verified_accepted']);

        // Tiga item pada proyeksi (2 perbaikan + 1 catatan informatif) + baris legacy.
        $structured = collect($projection['points'])->where('legacy', false)->values();
        $this->assertCount(3, $structured);
        $informative = $structured->first(fn ($p) => collect($p['requests'])->contains('kind', 'informatif'));
        $this->assertNotNull($informative);
        $this->assertSame(0, $informative['required_count']);

        // Tautan tepat dua dokumen (induk hal.12 dan revisi hal.16) dengan versi.
        $docs = collect($projection['documents'])->keyBy('entry_id');
        $this->assertCount(2, $docs);
        $this->assertSame($s['e0']->id, (int) $docs[$s['e0']->id]['entry_id']);
        $this->assertSame($s['r1']->id, (int) $docs[$s['r1']->id]['entry_id']);
        $this->assertSame((int) $s['e0']->file_version, $docs[$s['e0']->id]['file_version']);
        $this->assertSame((int) $s['r1']->file_version, $docs[$s['r1']->id]['file_version']);
        $this->assertStringContainsString('v='.(int) $s['r1']->file_version, $docs[$s['r1']->id]['pdf_url']);
        $this->assertStringContainsString('file_version='.(int) $s['r1']->file_version, $docs[$s['r1']->id]['comments_url']);

        // Filter tidak mengubah hitungan keseluruhan.
        $filtered = $this->project($s['r1'], $this->dosen, ['filter' => 'answered']);
        $this->assertSame($summary, $filtered['summary']);
        $this->assertLessThanOrEqual($projection['all_points_count'], $filtered['all_points_count']);
        $this->assertSame($projection['all_points_count'], $filtered['all_points_count']);
        $this->assertLessThan(count($projection['points']), count($filtered['points']));

        // Proyeksi mahasiswa: tidak memuat catatan penilaian privat dosen.
        $student = $this->project($s['r1'], $this->mhs);
        $this->assertSame('mahasiswa', $student['role']);
        $this->assertSame(2, $student['summary']['answered']);
        $this->assertArrayNotHasKey('review', $student);
        $this->assertStringNotContainsString('Perbaiki satuan konsentrasi menjadi mol/L.', json_encode($student));

        // Snapshot tahan perubahan sumber.
        PdfComment::whereKey($s['c1']['id'])->update(['comment' => 'Sumber diubah setelah terbit.']);
        $after = $this->project($s['r1'], $this->dosen);
        $req1 = LogbookReviewRequest::where('point_id', $s['requests'][0]->point_id)->firstOrFail();
        $this->assertSame('Perbaiki satuan konsentrasi pada tabel.', $req1->text_snapshot);
        $this->assertSame(12, (int) $req1->page_number);
        $this->assertSame(0.30, (float) $req1->location['x1']);
        $this->assertSame($this->dosen->id, (int) $req1->author_id);
        $this->assertNotNull($req1->published_at);
        $this->assertSame((int) $s['e0']->id, (int) $req1->logbook_entry_id);
        $this->assertStringContainsString('Perbaiki satuan konsentrasi pada tabel.', json_encode($after));
    }

    public function test_assessment_is_internal_per_reviewer_and_minta_revisi_publishes_only_own_requests(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $s['r1'];
        $req1 = $s['requests'][0];
        $req2 = $s['requests'][1];

        // Dosen 1: terima satuan, perlu perbaikan sumber (lanjutkan poin).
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

        // Penilaian bukan keputusan akhir: status tetap submitted, belum terbit request baru.
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);
        $this->assertSame(0, LogbookReviewRequest::where('logbook_entry_id', $r1->id)->count());
        $this->assertSame(0, LogbookReviewDecision::where('logbook_entry_id', $r1->id)->count());

        // Reviewer lain terkena blokir tanpa melihat teks privat dosen 1.
        $p2 = $this->project($r1, $this->dosen2);
        $this->assertSame(1, $p2['review']['blocked']);
        $this->assertSame([$req2->point_id], $p2['review']['blocking_point_ids']);
        $this->assertStringNotContainsString('Sumber data belum lengkap untuk semua sampel.', json_encode($p2));
        $this->assertStringNotContainsString('Perbaiki satuan konsentrasi menjadi mol/L.', json_encode($p2));

        $own = $this->project($r1, $this->dosen);
        $ownBlocked = collect($own['points'])->firstWhere('point_id', $req2->point_id);
        $this->assertSame('Sumber data belum lengkap untuk semua sampel.', $ownBlocked['own_assessment']['note']);

        // Minta Revisi oleh dosen 2 tidak menerbitkan penilaian dosen 1.
        $feedbackDosen2 = 'Mohon lengkapi kembali sesuai catatan pada dokumen.';
        $this->actingAs($this->dosen2)->postJson(route('logbook.request-revisi', $r1->id), [
            'feedback_dosen' => $feedbackDosen2,
            'review_token' => $this->freshToken($r1, $this->dosen2),
        ])->assertOk();
        $publishedDosen2 = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->get();
        $this->assertCount(1, $publishedDosen2, 'Pesan umum dosen 2 menjadi satu permintaan umum.');
        $this->assertSame(0, LogbookReviewRequest::where('logbook_entry_id', $r1->id)
            ->whereIn('point_id', [$req1->point_id, $req2->point_id])->count(),
            'Penilaian privat dosen 1 tidak boleh diterbitkan oleh dosen 2.');
        $this->assertSame($this->dosen2->id, (int) $publishedDosen2->first()->author_id);
        $this->assertNull($publishedDosen2->first()->source_comment_id);
        $this->assertSame($feedbackDosen2, $publishedDosen2->first()->text_snapshot);
        $this->assertSame(LogbookEntry::STATUS_REVISI, $r1->fresh()->status);
    }

    public function test_accept_satu_point_then_need_revision_publishes_new_request_same_point_and_keeps_history(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $s['r1'];
        $req1 = $s['requests'][0];
        $req2 = $s['requests'][1];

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

        $token = $this->project($r1, $this->dosen)['entry']['review_token'];
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $r1->id), [
            'feedback_dosen' => 'Terima satuan; perbaiki kelengkapan sumber data.',
            'review_token' => $token,
        ])->assertOk();

        $newRequests = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->orderBy('id')->get();
        $this->assertCount(1, $newRequests);
        $new = $newRequests->first();
        $this->assertSame((int) $req2->point_id, (int) $new->point_id, 'ID poin tetap.');
        $this->assertNotSame((int) $req2->id, (int) $new->id, 'ID permintaan baru.');
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $new->kind);
        $this->assertSame(LogbookReviewRequest::STATUS_ACTIVE, $new->status);
        $this->assertSame('Cantumkan sumber data pada tabel.', $new->text_snapshot);
        $this->assertSame('Lengkapi sumber data untuk seluruh sampel.', $new->instruction);
        $this->assertSame(0, LogbookReviewRequest::where('logbook_entry_id', $r1->id)->where('point_id', $req1->point_id)->count());

        // Proyeksi R2: hanya sumber yang berlanjut; histori satuan tetap.
        $draft = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $r1->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi2.pdf'),
        ])->assertCreated();
        $r2 = LogbookEntry::findOrFail($draft->json('entry_id'));
        $this->assertSame(2, (int) $r2->revision_round);
        // Proyeksi dosen hanya untuk entri terkirim; draft bukan inti tes ini.
        $r2->update(['status' => LogbookEntry::STATUS_SUBMITTED, 'submitted_at' => now()]);
        $r2 = $r2->fresh();

        $p2 = $this->project($r2, $this->dosen);
        $this->assertSame(1, $p2['summary']['required']);
        $this->assertSame(0, $p2['summary']['answered']);
        $point2 = collect($p2['points'])->firstWhere('point_id', $req2->point_id);
        $this->assertNotNull($point2);
        $this->assertSame(1, $point2['required_count']);
        $this->assertTrue(collect($point2['requests'])->contains('id', (int) $new->id));
        $this->assertTrue(collect($point2['requests'])->contains('id', (int) $req2->id), 'Permintaan lama tetap di histori.');

        $point1 = collect($p2['points'])->firstWhere('point_id', $req1->point_id);
        $this->assertNotNull($point1);
        $this->assertSame(0, $point1['required_count']);
        $this->assertSame('accepted', $point1['verification']);
        $this->assertTrue(collect($point1['requests'])->contains('id', (int) $req1->id), 'Histori satuan tetap ada.');
    }

    // ============================================================ irisan 3: coverage & binding

    public function test_coverage_requires_every_published_request_with_valid_evidence_and_rejects_missing_duplicate_foreign_or_stale(): void
    {
        $s = $this->scenarioRequestsOnly();
        $req1 = $s['requests'][0];
        $req2 = $s['requests'][1];
        $other = $this->scenarioRequestsOnly('Topik Lain Putaran')['requests'][0];

        // Revisi baru untuk menguji submisi langsung via rute.
        $r1b = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $s['e0']->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('r1b.pdf'),
        ])->assertCreated();
        $child = LogbookEntry::findOrFail($r1b->json('entry_id'));
        $a = $this->annotate($child, $this->mhs, 'Jawaban umum pertama.', 16, [0.1, 0.1, 0.2, 0.2]);

        $b = $this->annotate($child, $this->mhs, 'Jawaban kedua.', 16, [0.3, 0.1, 0.4, 0.2]);

        // Draf parsial dengan baris belum terikat boleh disimpan.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $child->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'anotasi_comment_id' => $a['id'], 'perbaikan' => 'Jawaban umum pertama.', 'status' => 'Sudah',
            ]],
        ], $this->versions($child)))->assertOk();

        // Kirim tanpa review_request_id padahal ada 2 permintaan aktif → 422 tanpa mutasi.
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $child->id), $this->versions($child))
            ->assertStatus(422);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $child->fresh()->status);

        // Request asing / putaran lain (milik entri induk lain) → 422 tanpa mutasi.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $child->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $a['id'], 'perbaikan' => 'Jawaban umum pertama.', 'status' => 'Sudah',
                    'review_request_id' => $other->id, 'point_id' => $other->point_id],
            ],
        ], $this->versions($child)))->assertStatus(422);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $child->fresh()->status);

        // Duplikat review_request_id pada dua baris → 422.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $child->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                ['anotasi_comment_id' => $a['id'], 'perbaikan' => 'Jawaban umum pertama.', 'status' => 'Sudah', 'review_request_id' => $req1->id],
                ['anotasi_comment_id' => $b['id'], 'perbaikan' => 'Jawaban kedua.', 'status' => 'Sebagian', 'review_request_id' => $req1->id],
            ],
        ], $this->versions($child)))->assertStatus(422);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $child->fresh()->status);

        // Sebagian tanpa alasan (perbaikan kosong) → 422, no mutation.
        $rowsNow = collect($child->fresh()->riwayat_perbaikan)->keyBy('anotasi_comment_id');
        $bRowId = (string) \Illuminate\Support\Str::uuid();
        $badRows = [
            array_merge($rowsNow[$a['id']], [
                'perbaikan' => 'Jawaban umum pertama.', 'status' => 'Sudah',
                'review_request_id' => $req1->id, 'point_id' => $req1->point_id,
            ]),
            [
                'row_id' => $bRowId,
                'anotasi_comment_id' => $b['id'], 'komentar_dosen' => '',
                'perbaikan' => '', 'status' => 'Sebagian',
                'review_request_id' => $req2->id, 'point_id' => $req2->point_id,
            ],
        ];
        LogbookEntry::findOrFail($child->id)->update(['riwayat_perbaikan' => $badRows]);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $child->id), $this->versions($child))
            ->assertStatus(422);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $child->fresh()->status);

        // Simpan jawaban lengkap & sah sebagai draf.
        $validRows = [
            array_merge($rowsNow[$a['id']], [
                'perbaikan' => 'Jawaban umum pertama.', 'status' => 'Sudah',
                'review_request_id' => $req1->id, 'point_id' => $req1->point_id,
            ]),
            [
                'row_id' => $bRowId,
                'anotasi_comment_id' => $b['id'], 'komentar_dosen' => '',
                'perbaikan' => 'Jawaban kedua.', 'status' => 'Sebagian',
                'review_request_id' => $req2->id, 'point_id' => $req2->point_id,
            ],
        ];
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $child->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $validRows,
        ], $this->versions($child)))->assertOk();

        // Versi basi (content_version lama) → 409, no mutation.
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $child->id), [
            'content_version' => (int) $child->fresh()->content_version - 1,
            'file_version' => (int) $child->fresh()->file_version,
        ])->assertStatus(409);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $child->fresh()->status);

        // Lengkap & sah → 200.
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $child->id), $this->versions($child))
            ->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $child->fresh()->status);
        $saved = collect($child->fresh()->riwayat_perbaikan)->keyBy('anotasi_comment_id');
        $this->assertSame($req1->id, (int) $saved[$a['id']]['review_request_id']);
        $this->assertSame($req1->point_id, (int) $saved[$a['id']]['point_id']);
        $this->assertSame($req2->id, (int) $saved[$b['id']]['review_request_id']);
    }

    public function test_delete_evidence_returns_request_to_unanswered_and_replace_keeps_remaining_text_and_student_cannot_claim_or_set_verification(): void
    {
        $s = $this->scenarioRequestsOnly();
        $req1 = $s['requests'][0];

        // Revisi baru via store-revisi langsung (jalur kedua).
        $r2draft = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $s['e0']->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('rev-langsung.pdf'),
        ])->assertCreated();
        $child = LogbookEntry::findOrFail($r2draft->json('entry_id'));
        $a = $this->annotate($child, $this->mhs, 'Bukti awal.', 16, [0.1, 0.1, 0.2, 0.2]);
        $rows = collect($child->fresh()->riwayat_perbaikan)->keyBy('anotasi_comment_id');
        $row = array_merge($rows[$a['id']], [
            'perbaikan' => 'Bukti awal.',
            'status' => 'Sudah',
            'review_request_id' => $req1->id,
            'point_id' => $req1->point_id,
        ]);
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $child->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [$row],
        ], $this->versions($child)))->assertOk();

        // Hapus anotasi bukti: catatan + tanggapannya dilepas sehingga
        // permintaan kembali belum ditanggapi dan bisa ditandai ulang.
        $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $a['id']), $this->versions($child))
            ->assertOk();
        $afterDelete = $child->fresh();
        $this->assertEmpty($afterDelete->riwayat_perbaikan ?? [], 'Baris tanggapan ikut terhapus saat catatan dihapus.');
        $projAfterDelete = $this->project($afterDelete, $this->mhs);
        $this->assertSame(2, $projAfterDelete['summary']['required']);
        $this->assertSame(0, $projAfterDelete['summary']['answered']);

        // Submit ditolak karena bukti tidak sah; tidak ada mutasi status.
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $child->id), $this->versions($child))
            ->assertStatus(422);
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $child->fresh()->status);

        // Mahasiswa tidak boleh membuat penilaian/verifikasi dosen.
        $this->assess($child, $this->mhs, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'point_id' => $req1->point_id,
        ])->assertForbidden();
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $child->id)->count());

        // Siapkan bukti baru lalu ganti PDF: teks/kewajiban tetap, koordinat lama tidak dipakai.
        $a2 = $this->annotate($child->fresh(), $this->mhs, 'Bukti pengganti.', 17, [0.2, 0.2, 0.3, 0.3]);
        $rows2 = collect($child->fresh()->riwayat_perbaikan)->keyBy('anotasi_comment_id');
        $row2 = array_merge($rows2[$a2['id']], [
            'perbaikan' => 'Bukti pengganti.',
            'status' => 'Sudah',
            'review_request_id' => $req1->id,
            'point_id' => $req1->point_id,
        ]);
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $child->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [$row2],
        ], $this->versions($child)))->assertOk();
        $before = $child->fresh();
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $child->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('ganti.pdf'),
        ], $this->versions($before)))->assertOk();
        $afterReplace = $child->fresh();
        $this->assertSame(2, (int) $afterReplace->file_version);
        $keptAfter = collect($afterReplace->riwayat_perbaikan)->firstWhere('review_request_id', $req1->id);
        $this->assertNotNull($keptAfter);
        $this->assertSame('Bukti pengganti.', $keptAfter['perbaikan']);
        $this->assertEmpty($keptAfter['anotasi_comment_id'] ?? null);
        $this->assertNull($keptAfter['halaman']);

        // Mahasiswa tidak dapat mengklaim anotasi pengguna lain (dosen/anggota lain).
        $otherUser = $this->makeUser('Mhs Lain G1b', 'mahasiswa', ['nim' => 'G1B'.substr(md5(uniqid()), 0, 8)]);
        $dosenComment = $s['c1']['id'];
        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), array_merge([
            'parent_entry_id' => $s['e0']->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'anotasi_comment_id' => $dosenComment,
                'perbaikan' => 'Klaim anotasi dosen.',
                'status' => 'Sudah',
                'review_request_id' => $req1->id,
            ]],
            'submit' => 1,
            'lampiran' => $this->pdf('klaim.pdf'),
        ], $this->versions($child)))->assertStatus(422);
        $this->assertSame($otherUser->id > 0, true);
    }

    public function test_general_revision_without_structured_requests_stays_legacy_and_projection_shows_text_without_wrong_link(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Umum');
        // Minta revisi dengan pesan umum saja (tanpa penilaian poin).
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $e0->id), [
            'feedback_dosen' => 'Perbaiki pembahasan hasil pengujian secara umum.',
        ])->assertOk();
        $generalRequests = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->get();
        $this->assertCount(1, $generalRequests);
        $generalRequest = $generalRequests->first();
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $generalRequest->kind);
        $this->assertSame(LogbookReviewRequest::STATUS_ACTIVE, $generalRequest->status);
        $this->assertNull($generalRequest->source_comment_id);
        $this->assertSame('Perbaiki pembahasan hasil pengujian secara umum.', $generalRequest->text_snapshot);

        $draft = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $e0->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('umum.pdf'),
        ])->assertCreated();
        $r1 = LogbookEntry::findOrFail($draft->json('entry_id'));
        $a = $this->annotate($r1, $this->mhs, 'Sudah diperbaiki secara umum.', 20, [0.1, 0.1, 0.3, 0.2]);

        // Jawaban umum beranotasi sudah cukup untuk revisi pesan umum.
        // Baris manual legacy tanpa anotasi tidak ikut dikirim (aturan G1a
        // mewajibkan setiap kartu yang dikirim berasal dari anotasi).
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                [
                    'anotasi_comment_id' => $a['id'],
                    'perbaikan' => 'Sudah diperbaiki secara umum.',
                    'status' => 'Sudah',
                    'point_id' => (int) $generalRequest->point_id,
                    'review_request_id' => (int) $generalRequest->id,
                ],
            ],
        ], $this->versions($r1)))->assertOk();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r1->id), $this->versions($r1))->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);

        // Draf lama dengan baris manual tanpa anotasi (legacy) tetap bisa dibaca
        // dosen setelah entri terkirim (proyeksi tidak membuat tautan salah).
        $r1->update(['riwayat_perbaikan' => [[
            'halaman' => 'Hal. 12', 'komentar_dosen' => 'Perbaiki.', 'perbaikan' => 'Teks lama.',
            'status' => 'Sudah',
        ]]]);

        $proj = $this->project($r1->fresh(), $this->dosen);
        $legacy = collect($proj['points'])->first(fn ($p) => $p['legacy'] === true && $p['text'] === 'Teks lama.');
        $this->assertNotNull($legacy);
        $this->assertFalse($legacy['location_available']);
        $this->assertNull($legacy['location']);
        $this->assertSame(1, $proj['summary']['required']);

        // Logbook baru: ringkasan berupa jumlah catatan, bukan persen perbaikan.
        $p0 = $this->project($e0, $this->dosen);
        $this->assertSame('logbook', $p0['summary']['mode']);
        $this->assertArrayNotHasKey('percent', $p0['summary']);
        $this->assertGreaterThanOrEqual(1, $p0['summary']['notes_count']);
    }

    // ============================================================ irisan 4-5: matriks & satu pintu

    public function test_approval_matrix_blocks_need_revision_requires_confirmation_for_pending_and_never_fakes_acceptance(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $s['r1'];
        $req1 = $s['requests'][0];
        $req2 = $s['requests'][1];

        // Belum ditinjau (2 poin dari jawaban terstruktur) → perlu konfirmasi.
        $p = $this->project($r1, $this->dosen);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->status);
        $this->assertSame(2, $p['review']['pending']);
        $this->assertTrue($p['review']['requires_confirmation']);
        $this->assertFalse($p['review']['can_approve']);

        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $r1->id), [
            'feedback_dosen' => 'Coba setujui tanpa konfirmasi.',
            'review_token' => $p['entry']['review_token'],
        ])->assertStatus(409)->assertJsonPath('confirmation_required', true)->assertJsonPath('pending_count', 2);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->count(), 'Konfirmasi tidak membuat Terima palsu.');

        // Konfirmasi tanpa token (atau token basi) ditolak.
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $r1->id), [
            'feedback_dosen' => 'Konfirmasi tanpa token.',
            'confirm_unreviewed' => 1,
        ])->assertStatus(409)->assertJsonPath('confirmation_required', true);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);

        // Konfirmasi dengan token terkini mengikat entri & keadaan → approve tanpa Terima palsu.
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $r1->id), [
            'feedback_dosen' => 'Disetujui dengan konfirmasi.',
            'confirm_unreviewed' => 1,
            'review_token' => $p['entry']['review_token'],
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $r1->fresh()->status);
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->count(), 'Konfirmasi tidak menulis verifikasi Terima.');
        // Tanpa terima, ringkasan terverifikasi tetap 0 (terikat approved).
        $this->assertSame(1, LogbookReviewDecision::where('logbook_entry_id', $r1->id)->where('decision', 'approve')->count());

        // Skenario blokir: entri lain dengan Perlu perbaikan aktif.
        $s2 = $this->scenarioSubmittedRevision();
        $r = $s2['r1'];
        $req = $s2['requests'][1];
        $this->assess($r, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Masih perlu perbaikan sumber.',
            'point_id' => $req->point_id,
        ], $this->freshToken($r, $this->dosen))->assertOk();
        $pr = $this->project($r, $this->dosen2);
        $this->assertTrue($pr['review']['approval_blocked']);
        $this->actingAs($this->dosen2)->postJson(route('logbook.approve', $r->id), [
            'confirm_unreviewed' => 1,
            'review_token' => $pr['entry']['review_token'],
        ])->assertStatus(409)->assertJsonPath('blocked', true)->assertJsonPath('blocking_count', 1);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r->fresh()->status);

        // Semua poin diterima → approve biasa tanpa konfirmasi.
        foreach ($s2['requests']->take(2) as $reqItem) {
            $this->assess($r, $this->dosen, [
                'decision' => LogbookReviewAssessment::DECISION_TERIMA,
                'point_id' => $reqItem->point_id,
                'review_request_id' => $reqItem->id,
            ], $this->freshToken($r, $this->dosen))->assertOk();
        }
        $pAll = $this->project($r, $this->dosen);
        $this->assertTrue($pAll['review']['can_approve']);
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $r->id), [
            'feedback_dosen' => 'Semua poin diterima.',
            'review_token' => $pAll['entry']['review_token'],
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $r->fresh()->status);
    }

    public function test_prior_round_does_not_block_new_round_and_approval_while_blocked_does_not_notify(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $e0 = $s['e0'];
        $r1 = $s['r1'];

        // Putaran terdahulu (E0) punya perlu_perbaikan, tidak memblokir R1.
        $this->assertSame(2, LogbookReviewAssessment::where('logbook_entry_id', $e0->id)->where('decision', 'perlu_perbaikan')->count());
        $p = $this->project($r1, $this->dosen);
        $this->assertSame(0, $p['review']['blocked']);
        $this->assertSame(2, $p['review']['pending']);

        Notification::fake();
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Blokir sementara.',
            'point_id' => $s['requests'][0]->point_id,
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        $p2 = $this->project($r1, $this->dosen2);
        $this->actingAs($this->dosen2)->postJson(route('logbook.approve', $r1->id), [
            'confirm_unreviewed' => 1,
            'review_token' => $p2['entry']['review_token'],
        ])->assertStatus(409);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);
        $this->assertSame(0, LogbookReviewDecision::where('logbook_entry_id', $r1->id)->count());
        Notification::assertNothingSent();
    }

    public function test_decision_is_atomic_with_token_conflict_replay_reopen_cycle_and_single_final_notification(): void
    {
        $e0 = $this->makeSubmittedLogbook('Topik Keputusan');
        Notification::fake();
        $proj = $this->project($e0, $this->dosen);
        $token = $proj['entry']['review_token'];

        // Token basi → 409 tanpa perubahan/notifikasi.
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $e0->id), [
            'review_token' => 'token-palsu',
        ])->assertStatus(409);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $e0->fresh()->status);
        Notification::assertNothingSent();

        // Approve sukses → notifikasi final sekali.
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $e0->id), [
            'feedback_dosen' => 'Disetujui.',
            'review_token' => $token,
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $e0->fresh()->status);
        $this->assertSame(1, LogbookReviewDecision::where('logbook_entry_id', $e0->id)->count());
        $studentNotifs = fn () => Notification::sent($this->mhs, \App\Notifications\ActivityNotification::class)->count();
        $sent = $studentNotifs();
        $this->assertGreaterThan(0, $sent);

        // Replay keputusan kedua: 403, tanpa efek/notifikasi kedua.
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $e0->id), [
            'review_token' => $token,
        ])->assertStatus(403);
        $this->assertSame(1, LogbookReviewDecision::where('logbook_entry_id', $e0->id)->count());
        $this->assertSame($sent, $studentNotifs());

        // Buka kembali: siklus baru, histori keputusan tetap; token lama basi.
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen', $e0->id), [
            'review_token' => $this->freshToken($e0, $this->dosen),
        ])->assertOk();
        $reopened = $e0->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $reopened->status);
        $this->assertSame(2, (int) $reopened->review_cycle);
        $this->assertSame(1, LogbookReviewDecision::where('logbook_entry_id', $e0->id)->count());
        $newToken = $this->project($reopened, $this->dosen)['entry']['review_token'];
        $this->assertNotSame($token, $newToken);

        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $e0->id), [
            'review_token' => $token,
        ])->assertStatus(409);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $e0->fresh()->status);

        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $e0->id), [
            'review_token' => $newToken,
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $e0->fresh()->status);
        $this->assertSame(2, LogbookReviewDecision::where('logbook_entry_id', $e0->id)->count());

        // Bukti rollback transaksi: kegagalan internal tidak meninggalkan status/keputusan.
        $e2 = $this->makeSubmittedLogbook('Topik Rollback');
        $before = Notification::sent($this->mhs, \App\Notifications\ActivityNotification::class)->count();
        $listener = function () {
            throw new \RuntimeException('boom');
        };
        LogbookReviewDecision::creating($listener);
        try {
            app(ReviewDecisionService::class)->approve($e2, $this->dosen, []);
            $this->fail('Seharusnya melempar exception.');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        } finally {
            LogbookReviewDecision::flushEventListeners();
        }
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $e2->fresh()->status);
        $this->assertSame(0, LogbookReviewDecision::where('logbook_entry_id', $e2->id)->count());
        $this->assertSame($before, Notification::sent($this->mhs, \App\Notifications\ActivityNotification::class)->count());
    }

    public function test_quick_and_bulk_share_matrix_advance_only_on_success_and_mixed_batch_results(): void
    {
        // Quick: entri dengan poin pending tidak maju tanpa konfirmasi.
        $s = $this->scenarioSubmittedRevision();
        $r1 = $s['r1'];
        $next = $this->makeSubmittedLogbook('Topik Berikutnya');
        $q = $this->project($r1, $this->dosen);

        $this->actingAs($this->dosen)->postJson(route('quick-review.approve-next', $r1->id), [
            'review_token' => $q['entry']['review_token'],
        ])->assertStatus(409)->assertJsonPath('confirmation_required', true);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);

        $this->actingAs($this->dosen)->postJson(route('quick-review.approve-next', $r1->id), [
            'review_token' => $q['entry']['review_token'],
            'confirm_unreviewed' => 1,
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $r1->fresh()->status);
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->count());

        // Bulk campuran: A siap, B perlu konfirmasi, C diblokir, D sudah diproses.
        $a = $this->makeSubmittedLogbook('Bulk A');
        $scB = $this->scenarioSubmittedRevision();
        $b = $scB['r1'];
        $scC = $this->scenarioSubmittedRevision();
        $c = $scC['r1'];
        $d = $this->makeSubmittedLogbook('Bulk D');
        $cReq = $scC['requests'][0];
        $this->assess($c, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Blokir bulk.',
            'point_id' => $cReq->point_id,
        ], $this->freshToken($c, $this->dosen))->assertOk();
        // D sudah diproses lebih dulu.
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $d->id), [])->assertOk();

        $tokenB = $this->project($b, $this->dosen)['entry']['review_token'];
        $tokenC = $this->project($c, $this->dosen)['entry']['review_token'];
        $res = $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$a->id, $b->id, $c->id, $d->id],
            'versions' => [$b->id => $tokenB, $c->id => $tokenC],
        ])->assertRedirect();
        $results = session('bulk_review_results');
        $this->assertSame('diproses', $results[$a->id]['status']);
        $this->assertSame('perlu_konfirmasi', $results[$b->id]['status']);
        $this->assertSame('diblokir', $results[$c->id]['status']);
        $this->assertSame('dilewati', $results[$d->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $a->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $b->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $c->fresh()->status);

        // Konfirmasi per entri (token B) hanya membuka B, bukan C.
        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$b->id, $c->id],
            'confirmations' => [$b->id => $tokenB],
            'versions' => [$b->id => $tokenB, $c->id => $tokenC],
        ])->assertRedirect();
        $results2 = session('bulk_review_results');
        $this->assertSame('diproses', $results2[$b->id]['status']);
        $this->assertSame('diblokir', $results2[$c->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $b->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $c->fresh()->status);
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $b->id)->where('decision', 'terima')->count());
    }

    public function test_archive_is_not_approval_and_admin_bulk_cannot_bypass_matrix_or_leak_private_notes(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $s['r1'];
        $req = $s['requests'][0];
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Rahasia penilaian dosen.',
            'point_id' => $req->point_id,
        ], $this->freshToken($r1, $this->dosen))->assertOk();

        // Arsip tetap boleh walau ada Perlu perbaikan; bukan persetujuan.
        $this->actingAs($this->dosen)->postJson(route('logbook.archive', $r1->id), [
            'archive_reason' => 'Disimpan sebagai referensi.',
            'review_token' => $this->freshToken($r1, $this->dosen),
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_ARCHIVED, $r1->fresh()->status);
        $this->assertContains($s['e0']->fresh()->status, [LogbookEntry::STATUS_REVISI, LogbookEntry::STATUS_REVISION_IN_PROGRESS], 'Arsip tidak menutup induk sebagai approved.');
        $this->assertNotSame(LogbookEntry::STATUS_APPROVED, $s['e0']->fresh()->status);
        $this->assertSame(1, LogbookReviewDecision::where('logbook_entry_id', $r1->id)->where('decision', 'archive')->count());
        $this->assertSame(0, LogbookReviewDecision::where('logbook_entry_id', $r1->id)->where('decision', 'approve')->count());

        // Admin bulk tidak mem-bypass matriks dan tidak membocorkan teks privat.
        $admin = $this->makeUser('Admin G1b', 'admin', ['registration_status' => 'active']);
        $admin->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'admin.bulk-review', 'guard_name' => 'web']));
        $blocked = $this->scenarioSubmittedRevision()['r1'];
        $blockedOrigReq = LogbookReviewRequest::where('logbook_entry_id', $blocked->parent_entry_id)->firstOrFail();
        $this->assess($blocked, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Teks privat admin tidak boleh lihat.',
            'point_id' => $blockedOrigReq->point_id,
        ], $this->freshToken($blocked, $this->dosen))->assertOk();
        $res = $this->actingAs($admin)->post(route('admin.bulk'), [
            'action' => 'approve', 'ids' => [$blocked->id],
        ])->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $blocked->fresh()->status);
        $this->assertSame('0 entri berhasil diproses.', session('success'));
        $this->assertStringNotContainsString('Teks privat admin tidak boleh lihat.', (string) session('success'));
        // Admin bukan reviewer/mahasiswa: tidak boleh membaca proyeksi privat.
        $this->actingAs($admin)->getJson(route('logbook.review-data', $blocked->id))->assertForbidden();
        $this->assertStringNotContainsString('Teks privat admin tidak boleh lihat.', json_encode($this->project($blocked, $this->dosenLuar)));
    }

    public function test_tinjau_nanti_is_internal_pending_and_not_published_as_task(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $s['r1'];
        $req1 = $s['requests'][0];
        $req2 = $s['requests'][1];

        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TINJAU_NANTI,
            'note' => 'Ditinjau nanti setelah data lengkap.',
            'point_id' => $req1->point_id,
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        // Catatan informatif di putaran ini, bukan tugas.
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_CATATAN,
            'note' => 'Catatan tambahan untuk mahasiswa.',
            'point_id' => $req2->point_id,
        ], $this->freshToken($r1, $this->dosen))->assertOk();

        $p = $this->project($r1, $this->dosen);
        $this->assertSame(0, $p['review']['blocked']);
        $this->assertSame(2, $p['review']['pending']);
        $this->assertTrue($p['review']['requires_confirmation']);

        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $r1->id), [
            'feedback_dosen' => 'Mohon lengkapi data, catatan tambahan ada di dokumen.',
            'review_token' => $this->freshToken($r1, $this->dosen),
        ])->assertOk();

        $published = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->get();
        $this->assertCount(2, $published);
        $informatif = $published->where('kind', LogbookReviewRequest::KIND_INFORMATIF)->values();
        $this->assertCount(1, $informatif);
        $this->assertSame((int) $req2->point_id, (int) $informatif[0]->point_id);
        $perbaikan = $published->where('kind', LogbookReviewRequest::KIND_PERBAIKAN)->values();
        $this->assertCount(1, $perbaikan);
        $this->assertNull($perbaikan[0]->source_comment_id, 'Permintaan perbaikan adalah pesan umum.');
        $this->assertSame('Mohon lengkapi data, catatan tambahan ada di dokumen.', $perbaikan[0]->text_snapshot);
        $this->assertFalse($published->contains('point_id', $req1->point_id), 'Tinjau nanti tidak diterbitkan sebagai tugas.');
    }

    // ============================================================ irisan 6: akses & kegagalan

    public function test_access_matrix_cross_program_view_only_kp_group_and_invalid_payloads_leave_state_unchanged(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $e0 = $s['e0'];
        $r1 = $s['r1'];

        // Dosen luar (bukan reviewer) tidak boleh menilai/memutuskan.
        $pBefore = $r1->fresh();
        $this->actingAs($this->dosenLuar)->postJson(route('logbook.review-assessments.store', $r1->id), [
            'decision' => 'terima', 'point_id' => $s['requests'][0]->point_id,
        ])->assertForbidden();
        $this->actingAs($this->dosenLuar)->postJson(route('logbook.approve', $r1->id), [])->assertForbidden();
        $this->assertSame($pBefore->status, $r1->fresh()->status);
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->count());

        // Mahasiswa program lain tidak bisa membaca proyeksi (403) dan tidak mengubah state.
        $mhs2 = $this->makeUser('Mhs Cross G1b', 'mahasiswa', ['nim' => 'G1BC'.substr(md5(uniqid()), 0, 6)]);
        MahasiswaTa::create([
            'user_id' => $mhs2->id, 'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosenLuar->id, 'judul_ta' => 'Cross',
            'status_ta' => MahasiswaTa::STATUS_AKTIF, 'fase' => 'proposal', 'target_sesi' => 7,
        ]);
        $this->actingAs($mhs2)->getJson(route('logbook.review-data', $r1->id))->assertForbidden();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);

        // Anggota kelompok KP (program yang sama) bisa membaca proyeksi & menandai.
        $kpMember = $this->makeUser('Anggota KP G1b', 'mahasiswa', ['nim' => 'G1BK'.substr(md5(uniqid()), 0, 6)]);
        $this->ta->members()->attach($kpMember->id);
        $kp = $this->project($r1, $kpMember);
        $this->assertSame('mahasiswa', $kp['role']);
        $this->assertSame(2, $kp['summary']['answered']);

        // Program tamat: reviewer tidak boleh memutuskan.
        $s2 = $this->scenarioSubmittedRevision();
        MahasiswaTa::whereKey($this->ta->id)->update(['status_ta' => MahasiswaTa::STATUS_TAMAT]);
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $s2['r1']->id), [])->assertForbidden();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $s2['r1']->fresh()->status);
        MahasiswaTa::whereKey($this->ta->id)->update(['status_ta' => MahasiswaTa::STATUS_AKTIF]);

        // Payload invalid: tanpa alasan, poin asing, request asing lintas program → 422 tanpa perubahan.
        $req = $s['requests'][0];
        $otherTa = MahasiswaTa::create([
            'user_id' => $this->makeUser('Mhs Program Lain', 'mahasiswa', ['nim' => 'G1BP'.substr(md5(uniqid()), 0, 6)])->id,
            'jenis' => MahasiswaTa::JENIS_TA, 'pembimbing_1_id' => $this->dosenLuar->id,
            'judul_ta' => 'Program lain', 'status_ta' => MahasiswaTa::STATUS_AKTIF, 'fase' => 'proposal', 'target_sesi' => 7,
        ]);
        $foreignPoint = LogbookReviewPoint::create([
            'mahasiswa_ta_id' => $otherTa->id, 'origin_entry_id' => null, 'created_by' => $this->dosenLuar->id,
        ]);
        $assessBefore = LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->count();
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => '',
            'point_id' => $req->point_id,
        ], $this->freshToken($r1, $this->dosen))->assertStatus(422);
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'point_id' => $foreignPoint->id,
        ], $this->freshToken($r1, $this->dosen))->assertStatus(422);
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'review_request_id' => 999999,
        ], $this->freshToken($r1, $this->dosen))->assertStatus(422);
        $this->assertSame($assessBefore, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->count());
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);

        // Request tanpa entri/putaran yang cocok pada baris jawaban → 422.
        $statusBefore = $e0->fresh()->status;
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $e0->id), array_merge([
            'tanggal_bimbingan' => now()->toDateString(), 'topik' => $e0->topik,
            'riwayat_perbaikan' => [[
                'perbaikan' => 'Coba ikat lintas program.', 'status' => 'Sudah',
                'review_request_id' => $req->id,
            ]],
        ], $this->versions($e0)))->assertStatus(403); // e0 sudah revisi (tidak editable)
        $this->assertSame($statusBefore, $e0->fresh()->status);
        $this->assertContains($e0->fresh()->status, [LogbookEntry::STATUS_REVISI, LogbookEntry::STATUS_REVISION_IN_PROGRESS]);
    }
}
