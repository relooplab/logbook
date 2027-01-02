<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewDecision;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Services\Logbook\ReviewRoundService;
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
 * G5-R1 — revisi temuan reviewer G5: form reopen ber-token, admin bulk
 * (versions/confirmations + hasil dirender), dan fallback tanpa JS.
 * Semua tes form memakai request non-JSON (Accept HTML/text) seperti UI.
 */
class FullReviewG5R1Test extends TestCase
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

        $this->dosen = $this->makeUser('Dosen G5R1', 'dosen', ['nidn' => 'G5'.substr(md5(uniqid()), 0, 8)]);
        $this->dosen2 = $this->makeUser('Dosen Dua G5R1', 'dosen', ['nidn' => 'G5'.substr(md5(uniqid()), 0, 8)]);
        $this->mhs = $this->makeUser('Mhs G5R1', 'mahasiswa', ['nim' => 'G5'.substr(md5(uniqid()), 0, 8)]);
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'judul_ta' => 'Judul G5R1',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    // ------------------------------------------------------------ helpers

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

    private function makeAdmin(string $name = 'Admin G5R1'): User
    {
        $admin = $this->makeUser($name, 'system_admin');
        $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'admin.bulk-review', 'guard_name' => 'web']));

        return $admin;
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

    private function scenarioSubmittedRevision(): array
    {
        $e0 = $this->makeSubmittedLogbook('Topik Awal');

        $c1 = $this->annotate($e0, $this->dosen, 'Perbaiki satuan konsentrasi pada tabel.', 12, [0.30, 0.10, 0.45, 0.14]);
        $c2 = $this->annotate($e0, $this->dosen, 'Cantumkan sumber data pada tabel.', 12, [0.30, 0.16, 0.52, 0.20]);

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

        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $e0->id), [
            'feedback_dosen' => 'Perbaiki satuan dan sumber data tabel pada halaman 12.',
            'review_token' => $this->freshToken($e0, $this->dosen),
        ])->assertOk();
        $e0 = $e0->fresh();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $e0->status);
        $requests = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->orderBy('id')->get();
        $this->assertCount(2, $requests);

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

        $rows = [
            [
                'anotasi_comment_id' => $a1['id'],
                'perbaikan' => $a1Text,
                'status' => 'Sudah',
                'point_id' => $requests[0]->point_id,
                'review_request_id' => $requests[0]->id,
            ],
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
            'riwayat_perbaikan' => $rows,
        ], $this->versions($r1)))->assertOk();

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r1->id), $this->versions($r1->fresh()))->assertOk();
        $r1 = $r1->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->status);

        return compact('e0', 'requests', 'r1');
    }

    /** Approve alur baru (menulis LogbookReviewDecision) memakai token terkini. */
    private function approveViaNewFlow(LogbookEntry $entry): LogbookEntry
    {
        $token = $this->freshToken($entry, $this->dosen);
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $entry->id), [
            'review_token' => $token,
            'confirm_unreviewed' => 1,
        ])->assertOk();
        $fresh = $entry->fresh();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $fresh->status);

        return $fresh;
    }

    /** Nilai hidden input name="{$field}[{$id}]" dari HTML. */
    private function hiddenValue(string $html, string $field, int $id): string
    {
        $pattern = '/name="'.preg_quote($field, '/').'\['.$id.'\]"\s+value="([^"]*)"/';
        $this->assertMatchesRegularExpression($pattern, $html, "Input {$field}[{$id}] tidak ditemukan di halaman.");
        preg_match($pattern, $html, $m);

        return html_entity_decode($m[1], ENT_QUOTES);
    }

    private function hiddenReviewToken(string $html): string
    {
        $pattern = '/name="review_token"\s+value="([^"]*)"/';
        $this->assertMatchesRegularExpression($pattern, $html, 'Hidden review_token tidak ditemukan di halaman.');
        preg_match($pattern, $html, $m);

        return html_entity_decode($m[1], ENT_QUOTES);
    }

    private function resultBlock(string $html, int $id): string
    {
        $pattern = '/data-bulk-result="'.$id.'".*?<\/li>/s';
        $this->assertMatchesRegularExpression($pattern, $html, "Blok hasil untuk entri {$id} tidak ditemukan.");
        preg_match($pattern, $html, $m);

        return $m[0];
    }

    // ------------------------------------------------------------ M1 reopen

    public function test_m1_form_reopen_memuat_token_server_dan_berhasil_setelah_approve_alur_baru(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $this->approveViaNewFlow($s['r1']);
        $current = app(ReviewRoundService::class)->token($r1);
        $this->assertSame(1, LogbookReviewDecision::where('logbook_entry_id', $r1->id)->count());

        $html = $this->actingAs($this->dosen)->get(route('logbook.show', $r1->id))
            ->assertOk()->getContent();

        $this->assertStringContainsString('action="'.route('logbook.reopen', $r1->id).'"', $html);
        $this->assertStringContainsString('action="'.route('logbook.reopen-revisi', $r1->id).'"', $html);
        $this->assertSame(2, substr_count($html, 'name="review_token"'), 'Kedua form reopen wajib memuat hidden review_token.');
        $this->assertStringContainsString('name="review_token" value="'.$current.'"', $html);

        // POST form non-JSON (Accept HTML) dengan token dari halaman → berhasil.
        $this->actingAs($this->dosen)->post(route('logbook.reopen', $r1->id), [
            'review_token' => $current,
        ])->assertRedirect();

        $fresh = $r1->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->status);
        $this->assertSame(2, (int) $fresh->review_cycle);
    }

    public function test_m1_form_reopen_revisi_non_json_berhasil_dengan_feedback_dan_token(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $this->approveViaNewFlow($s['r1']);
        $token = app(ReviewRoundService::class)->token($r1);

        $feedback = 'Perbaiki kembali pembahasan hasil pengujian dan tabelnya.';
        $this->actingAs($this->dosen)->post(route('logbook.reopen-revisi', $r1->id), [
            'feedback_dosen' => $feedback,
            'review_token' => $token,
        ])->assertRedirect();

        $fresh = $r1->fresh();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $fresh->status);
        $this->assertSame($feedback, $fresh->feedback_dosen);
        $this->assertSame(2, (int) $fresh->review_cycle);
        $this->assertSame(1, LogbookReviewDecision::where('logbook_entry_id', $r1->id)->where('decision', 'revisi')->count());
    }

    public function test_m1_token_basi_atau_absen_tetap_ditolak_tanpa_mengubah_status_atau_riwayat(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $tokenBeforeApprove = $this->freshToken($s['r1'], $this->dosen);
        $r1 = $this->approveViaNewFlow($s['r1']);
        $decisionsBefore = LogbookReviewDecision::where('logbook_entry_id', $r1->id)->count();
        $this->assertSame(1, $decisionsBefore);

        // Token basi (sebelum approve → state berubah) lewat form non-JSON.
        $this->actingAs($this->dosen)->post(route('logbook.reopen', $r1->id), [
            'review_token' => $tokenBeforeApprove,
        ])->assertRedirect();
        $this->assertTrue(session()->has('error'));
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $r1->fresh()->status);
        $this->assertSame(1, (int) $r1->fresh()->review_cycle);
        $this->assertSame($decisionsBefore, LogbookReviewDecision::where('logbook_entry_id', $r1->id)->count());

        // Token basi lewat JSON → 409.
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen', $r1->id), [
            'review_token' => $tokenBeforeApprove,
        ])->assertStatus(409);

        // Token absen lewat form non-JSON.
        $this->actingAs($this->dosen)->post(route('logbook.reopen', $r1->id), [])->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $r1->fresh()->status);
        $this->assertSame($decisionsBefore, LogbookReviewDecision::where('logbook_entry_id', $r1->id)->count());

        // Token absen lewat JSON → 409.
        $this->actingAs($this->dosen)->postJson(route('logbook.reopen', $r1->id), [])->assertStatus(409);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $r1->fresh()->status);

        // reopenRevisi dengan token basi tetap ditolak dan tidak menambah riwayat.
        $this->actingAs($this->dosen)->post(route('logbook.reopen-revisi', $r1->id), [
            'feedback_dosen' => 'Perbaiki kembali pembahasan hasil pengujian.',
            'review_token' => $tokenBeforeApprove,
        ])->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $r1->fresh()->status);
        $this->assertSame($decisionsBefore, LogbookReviewDecision::where('logbook_entry_id', $r1->id)->count());
    }

    // ------------------------------------------------------------ M3 fallback

    public function test_m3_partial_keputusan_memuat_token_dan_url_semua_endpoint(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $s['r1'];
        $token = $this->freshToken($r1, $this->dosen);

        $html = $this->actingAs($this->dosen)->get(route('logbook.show', $r1->id))
            ->assertOk()->getContent();
        $this->assertStringContainsString('id="review-decision-form"', $html);
        $this->assertStringContainsString('name="review_token" value="'.$token.'"', $html);
        $this->assertStringContainsString('formaction="'.route('logbook.approve', $r1->id).'"', $html);
        $this->assertStringContainsString('formaction="'.route('logbook.request-revisi', $r1->id).'"', $html);
        $this->assertStringContainsString('formaction="'.route('logbook.archive', $r1->id).'"', $html);

        // Tanpa token pada entri berstate terstruktur tetap ditolak.
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $r1->id), [])->assertStatus(409);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);

        // Mahasiswa tidak menerima token.
        $studentHtml = $this->actingAs($this->mhs)->get(route('logbook.show', $r1->id))
            ->assertOk()->getContent();
        $this->assertStringNotContainsString('name="review_token"', $studentHtml);
        $this->assertStringNotContainsString($token, $studentHtml);
    }

    public function test_m3_quick_review_fallback_memuat_token_dan_endpoint_quick(): void
    {
        $s = $this->scenarioSubmittedRevision();
        $r1 = $s['r1'];
        $token = $this->freshToken($r1, $this->dosen);

        $html = $this->actingAs($this->dosen)->get(route('quick-review.index', ['item' => $r1->id]))
            ->assertOk()->getContent();
        $this->assertStringContainsString('name="review_token" value="'.$token.'"', $html);
        $this->assertStringContainsString('formaction="'.route('quick-review.approve-next', $r1->id).'"', $html);
        $this->assertStringContainsString('formaction="'.route('quick-review.revisi-next', $r1->id).'"', $html);
        $this->assertStringContainsString('formaction="'.route('quick-review.archive-next', $r1->id).'"', $html);
    }

    public function test_m3_post_non_json_keputusan_dengan_token_dari_halaman_diterima(): void
    {
        // Approve: semua poin diterima → siap proses.
        $sA = $this->scenarioSubmittedRevision();
        $a = $sA['r1'];
        foreach ($sA['requests'] as $req) {
            $this->assess($a, $this->dosen, [
                'decision' => LogbookReviewAssessment::DECISION_TERIMA,
                'point_id' => $req->point_id,
                'review_request_id' => $req->id,
            ], $this->freshToken($a, $this->dosen))->assertOk();
        }
        $htmlA = $this->actingAs($this->dosen)->get(route('logbook.show', $a->id))->assertOk()->getContent();
        $tokenA = $this->hiddenReviewToken($htmlA);
        $this->assertSame(app(ReviewRoundService::class)->token($a->fresh()), $tokenA);

        $this->actingAs($this->dosen)->post(route('logbook.approve', $a->id), [
            'review_token' => $tokenA,
            'feedback_dosen' => '',
        ])->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $a->fresh()->status);

        // Revisi.
        $sR = $this->scenarioSubmittedRevision();
        $r = $sR['r1'];
        $htmlR = $this->actingAs($this->dosen)->get(route('logbook.show', $r->id))->assertOk()->getContent();
        $tokenR = $this->hiddenReviewToken($htmlR);
        $this->actingAs($this->dosen)->post(route('logbook.request-revisi', $r->id), [
            'review_token' => $tokenR,
            'feedback_dosen' => 'Perbaiki kembali pembahasan hasil pengujian.',
        ])->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $r->fresh()->status);

        // Arsip.
        $sAr = $this->scenarioSubmittedRevision();
        $ar = $sAr['r1'];
        $htmlAr = $this->actingAs($this->dosen)->get(route('logbook.show', $ar->id))->assertOk()->getContent();
        $tokenAr = $this->hiddenReviewToken($htmlAr);
        $this->actingAs($this->dosen)->post(route('logbook.archive', $ar->id), [
            'review_token' => $tokenAr,
            'archive_reason' => 'Disimpan sebagai referensi.',
        ])->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_ARCHIVED, $ar->fresh()->status);
    }

    // ------------------------------------------------------------ M2 admin bulk

    public function test_m2_admin_entries_mengirim_versions_token_dan_feedback_kosong_valid(): void
    {
        $admin = $this->makeAdmin();
        $s = $this->scenarioSubmittedRevision();
        $submitted = $s['r1'];
        $token = app(ReviewRoundService::class)->token($submitted);

        $draft = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 9,
            'tanggal_bimbingan' => now(),
            'topik' => 'Draf Admin',
            'progres_kendala' => 'x',
            'status' => LogbookEntry::STATUS_DRAFT,
        ]);

        $html = $this->actingAs($admin)->get(route('admin.entries'))->assertOk()->getContent();
        $this->assertStringContainsString('name="versions['.$submitted->id.']" value="'.$token.'"', $html);
        $this->assertStringNotContainsString('name="versions['.$draft->id.']"', $html, 'Token tidak boleh dikirim untuk entri non-submitted.');

        // feedback_dosen kosong (hidden form UI) tidak lagi 422 untuk approve.
        $this->actingAs($admin)->postJson(route('admin.bulk'), [
            'action' => 'approve',
            'ids' => [$submitted->id],
            'feedback_dosen' => '',
            'versions' => [$submitted->id => $token],
        ])->assertStatus(302);

        // delete dengan feedback kosong juga valid (tidak 422).
        $this->actingAs($admin)->postJson(route('admin.bulk'), [
            'action' => 'delete',
            'ids' => [$draft->id],
            'feedback_dosen' => '',
        ])->assertStatus(302);
        $this->assertDatabaseMissing('logbook_entries', ['id' => $draft->id]);

        // revisi tanpa feedback tetap ditolak validasi.
        $s2 = $this->scenarioSubmittedRevision();
        $this->actingAs($admin)->from(route('admin.entries'))->post(route('admin.bulk'), [
            'action' => 'revisi',
            'ids' => [$s2['r1']->id],
            'feedback_dosen' => '',
        ])->assertSessionHasErrors('feedback_dosen');
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $s2['r1']->fresh()->status);
    }

    public function test_m2_admin_bulk_revisi_valid_dengan_token_dan_feedback(): void
    {
        $admin = $this->makeAdmin();
        $s = $this->scenarioSubmittedRevision();
        $r = $s['r1'];
        $token = app(ReviewRoundService::class)->token($r);
        $feedback = 'Perbaiki kembali pembahasan hasil pengujian.';

        $this->actingAs($admin)->from(route('admin.entries', ['status' => 'submitted']))->post(route('admin.bulk'), [
            'action' => 'revisi',
            'ids' => [$r->id],
            'versions' => [$r->id => $token],
            'feedback_dosen' => $feedback,
        ])->assertRedirect();

        $fresh = $r->fresh();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $fresh->status);
        $this->assertSame($feedback, $fresh->feedback_dosen);
    }

    public function test_m2_admin_bulk_batch_campuran_non_json_merender_hasil_dan_form_konfirmasi_per_entri(): void
    {
        $admin = $this->makeAdmin();
        $url = route('admin.entries', ['status' => 'submitted']);

        // A siap: semua poin diterima.
        $sA = $this->scenarioSubmittedRevision();
        $a = $sA['r1'];
        foreach ($sA['requests'] as $req) {
            $this->assess($a, $this->dosen, [
                'decision' => LogbookReviewAssessment::DECISION_TERIMA,
                'point_id' => $req->point_id,
                'review_request_id' => $req->id,
            ], $this->freshToken($a, $this->dosen))->assertOk();
        }

        // B pending: belum ada penilaian → perlu konfirmasi.
        $b = $this->scenarioSubmittedRevision()['r1'];

        // C diblokir: ada poin Perlu perbaikan.
        $sC = $this->scenarioSubmittedRevision();
        $c = $sC['r1'];
        $privateNote = 'Teks privat blokir tidak boleh tampil.';
        $this->assess($c, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => $privateNote,
            'point_id' => $sC['requests'][0]->point_id,
        ], $this->freshToken($c, $this->dosen))->assertOk();

        // D sudah diproses lebih dulu.
        $d = $this->makeSubmittedLogbook('Sudah Diproses');
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $d->id), [])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $d->fresh()->status);

        $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
        $tokens = [];
        foreach ([$a, $b, $c] as $entry) {
            $tokens[$entry->id] = $this->hiddenValue($html, 'versions', $entry->id);
            $this->assertSame(app(ReviewRoundService::class)->token($entry->fresh()), $tokens[$entry->id]);
        }
        $this->assertStringNotContainsString('name="versions['.$d->id.']"', $html);

        // Payload form apa adanya dari UI: hidden feedback kosong, versions per entri.
        $this->actingAs($admin)->from($url)->post(route('admin.bulk'), [
            'action' => 'approve',
            'ids' => [$a->id, $b->id, $c->id, $d->id],
            'versions' => $tokens,
            'feedback_dosen' => '',
        ])->assertRedirect($url);

        $results = session('bulk_review_results');
        $this->assertIsArray($results);
        $this->assertSame('diproses', $results[$a->id]['status']);
        $this->assertSame('perlu_konfirmasi', $results[$b->id]['status']);
        $this->assertSame('diblokir', $results[$c->id]['status']);
        $this->assertSame('dilewati', $results[$d->id]['status']);
        $this->assertNotEmpty($results[$b->id]['pending_point_ids'] ?? []);
        $this->assertNotEmpty($results[$c->id]['blocking_point_ids'] ?? []);

        $this->assertSame(LogbookEntry::STATUS_APPROVED, $a->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $b->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $c->fresh()->status);

        // Halaman setelah redirect merender hasil, alasan, dan form konfirmasi per entri.
        $afterHtml = $this->actingAs($admin)->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('data-bulk-results', $afterHtml);

        $blockA = $this->resultBlock($afterHtml, $a->id);
        $this->assertStringContainsString('data-bulk-status="diproses"', $blockA);
        $this->assertStringNotContainsString('name="confirmations['.$a->id.']"', $blockA);

        $blockB = $this->resultBlock($afterHtml, $b->id);
        $this->assertStringContainsString('data-bulk-status="perlu_konfirmasi"', $blockB);
        $this->assertStringContainsString('Perlu konfirmasi', $blockB);
        $this->assertStringContainsString('name="confirmations['.$b->id.']" value="1"', $blockB);
        $this->assertStringContainsString('name="versions['.$b->id.']" value="'.$results[$b->id]['review_token'].'"', $blockB);
        $this->assertStringContainsString('name="ids[]" value="'.$b->id.'"', $blockB);

        $blockC = $this->resultBlock($afterHtml, $c->id);
        $this->assertStringContainsString('data-bulk-status="diblokir"', $blockC);
        $this->assertStringContainsString('Diblokir', $blockC);
        $this->assertStringContainsString('Perlu perbaikan', $blockC);
        $this->assertStringNotContainsString('name="confirmations['.$c->id.']"', $blockC);
        $this->assertStringNotContainsString($privateNote, $afterHtml);

        $blockD = $this->resultBlock($afterHtml, $d->id);
        $this->assertStringContainsString('data-bulk-status="dilewati"', $blockD);
        $this->assertStringContainsString('Dilewati', $blockD);
        $this->assertStringNotContainsString('name="confirmations['.$d->id.']"', $blockD);

        // Konfirmasi eksplisit hanya entri B: kirim confirmations[id]=1 + versions[id]=token.
        $confirmToken = $results[$b->id]['review_token'];
        $this->actingAs($admin)->from($url)->post(route('admin.bulk'), [
            'action' => 'approve',
            'ids' => [$b->id],
            'versions' => [$b->id => $confirmToken],
            'confirmations' => [$b->id => 1],
            'feedback_dosen' => '',
        ])->assertRedirect($url);

        $this->assertSame(LogbookEntry::STATUS_APPROVED, $b->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $c->fresh()->status);
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $b->id)
            ->where('decision', LogbookReviewAssessment::DECISION_TERIMA)->count(), 'Konfirmasi tidak menandai poin diterima.');
    }

    public function test_m2_admin_bulk_konflik_token_basi_dilaporkan_dilewati_bukan_diproses(): void
    {
        $admin = $this->makeAdmin();
        $s = $this->scenarioSubmittedRevision();
        $r = $s['r1'];
        $oldToken = app(ReviewRoundService::class)->token($r);
        // State berubah setelah token diambil → token basi.
        $this->assess($r, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TINJAU_NANTI,
            'note' => 'Tinjau nanti.',
            'point_id' => $s['requests'][0]->point_id,
        ], $this->freshToken($r, $this->dosen))->assertOk();

        $url = route('admin.entries', ['status' => 'submitted']);
        $this->actingAs($admin)->from($url)->post(route('admin.bulk'), [
            'action' => 'approve',
            'ids' => [$r->id],
            'versions' => [$r->id => $oldToken],
            'feedback_dosen' => '',
        ])->assertRedirect($url);

        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r->fresh()->status);
        $results = session('bulk_review_results');
        $this->assertNotSame('diproses', $results[$r->id]['status']);
        $this->assertSame('dilewati', $results[$r->id]['status']);
        $this->assertNotEmpty($results[$r->id]['alasan'] ?? null);

        $afterHtml = $this->actingAs($admin)->get($url)->assertOk()->getContent();
        $block = $this->resultBlock($afterHtml, $r->id);
        $this->assertStringNotContainsString('name="confirmations['.$r->id.']"', $block, 'Konflik tidak boleh menawarkan konfirmasi.');
    }
}
