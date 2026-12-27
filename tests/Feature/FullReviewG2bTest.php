<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewPoint;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\ReviewDraft;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * G2b — ruang kerja review dosen (detail + Quick Review), Bandingkan,
 * penilaian per poin, bilah keputusan, antrean cepat, massal /review-bahan
 * (pratinjau klasifikasi + setujui berkonfirmasi per entri + minta revisi),
 * serta konsistensi angka dan privasi.
 */
class FullReviewG2bTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $dosen2;

    private User $dosenLuar;

    private User $penguji;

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

        $this->dosen = $this->makeUser('Dosen G2b', 'dosen', ['nidn' => 'G2B'.substr(md5(uniqid()), 0, 8)]);
        $this->dosen2 = $this->makeUser('Dosen Dua G2b', 'dosen', ['nidn' => 'G2B'.substr(md5(uniqid()), 0, 8)]);
        $this->dosenLuar = $this->makeUser('Dosen Luar G2b', 'dosen', ['nidn' => 'G2B'.substr(md5(uniqid()), 0, 8)]);
        $this->penguji = $this->makeUser('Penguji G2b', 'dosen', ['nidn' => 'G2B'.substr(md5(uniqid()), 0, 8)]);
        $this->mhs = $this->makeUser('Mhs G2b', 'mahasiswa', ['nim' => 'G2B'.substr(md5(uniqid()), 0, 8)]);
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'penguji_1_id' => $this->penguji->id,
            'judul_ta' => 'Judul G2b',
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

    private function configFromHtml(string $html, string $id = 'review-workspace-config'): array
    {
        $this->assertMatchesRegularExpression('/<script type="application\/json" id="'.$id.'">(.+?)<\/script>/s', $html);
        preg_match('/<script type="application\/json" id="'.$id.'">(.+?)<\/script>/s', $html, $m);

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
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

    /** Skenario permintaan dosen + revisi R1 terkirim (2 poin aktif). */
    private function scenarioSubmittedRevision(): array
    {
        $e0 = $this->makeSubmittedLogbook();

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

        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $e0->id), [
            'feedback_dosen' => 'Perbaiki satuan dan sumber data tabel pada halaman 12.',
            'review_token' => $this->freshToken($e0, $this->dosen),
        ])->assertOk();

        $e0 = $e0->fresh();
        $requests = LogbookReviewRequest::where('logbook_entry_id', $e0->id)->orderBy('id')->get();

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
        $r1->refresh();
        $rows = collect($r1->riwayat_perbaikan ?? [])->keyBy('anotasi_comment_id');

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
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r1->id), $this->versions($r1))->assertOk();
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

    /** Entri submitted polos (tanpa state terstruktur) pada program yang sama. */
    private function plainSubmitted(string $topik = 'Polos', $submittedAt = null, array $extra = []): LogbookEntry
    {
        $n = (int) LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->max('sesi_ke') + 1;

        return LogbookEntry::create(array_merge([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $n,
            'topik' => $topik,
            'progres_kendala' => 'Progres.',
            'tanggal_bimbingan' => now()->toDateString(),
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => $submittedAt ?? now()->subMinutes(10),
            'lampiran_path' => 'lampiran/polos-'.$n.'.pdf',
        ], $extra));
    }

    /** Entri submitted dengan satu poin terstruktur + penilaian reviewer tertentu. */
    private function structuredEntry(User $assessor, string $decision = LogbookReviewAssessment::DECISION_TINJAU_NANTI, string $note = null, array $extra = []): array
    {
        $entry = $this->plainSubmitted('Terstruktur '.uniqid(), null, $extra);
        $point = LogbookReviewPoint::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'origin_entry_id' => $entry->id,
            'created_by' => $assessor->id,
        ]);
        $assessment = LogbookReviewAssessment::create([
            'logbook_entry_id' => $entry->id,
            'cycle' => max(1, (int) ($entry->review_cycle ?? 1)),
            'point_id' => $point->id,
            'reviewer_id' => $assessor->id,
            'decision' => $decision,
            'note' => $note,
        ]);

        return [$entry->fresh(), $point, $assessment];
    }

    // ------------------------------------------------------------------ R1: config & akses

    public function test_detail_menanam_config_reviewer_dengan_proyeksi_url_dan_token(): void
    {
        ['r1' => $r1] = $this->scenarioSubmittedRevision();

        $html = $this->actingAs($this->dosen)->get(route('logbook.show', $r1))->assertOk()->getContent();
        $this->assertStringContainsString('id="review-workspace-root"', $html);
        $this->assertStringContainsString('data-review-filters', $html);
        $this->assertStringContainsString('id="review-workspace-config"', $html);

        $config = $this->configFromHtml($html);
        $this->assertSame('detail', $config['mode']);
        $this->assertSame($r1->id, $config['entryId']);
        $this->assertSame('dosen', $config['projection']['role']);
        $this->assertSame($this->freshToken($r1, $this->dosen), $config['projection']['entry']['review_token']);
        $this->assertArrayHasKey('review', $config['projection']);
        $this->assertSame(2, $config['projection']['review']['points']);
        $this->assertSame(2, $config['projection']['review']['pending']);
        $this->assertTrue($config['projection']['review']['requires_confirmation']);
        $this->assertCount(4, $config['projection']['points']);
        $nonLegacy = array_values(array_filter($config['projection']['points'], fn ($p) => ($p['legacy'] ?? false) === false));
        $this->assertCount(3, $nonLegacy);
        $this->assertNotEmpty($config['projection']['documents']);

        foreach (['reviewData', 'assessments', 'approve', 'revisi', 'archive', 'storeComment', 'buildFeedback', 'draftStore', 'draftDestroy', 'templateStore', 'show'] as $key) {
            $this->assertNotEmpty($config['urls'][$key] ?? null, 'urls.'.$key.' wajib ada.');
        }
        $this->assertSame(route('logbook.review-assessments.store', $r1->id), $config['urls']['assessments']);
        $this->assertSame(route('logbook.approve', $r1->id), $config['urls']['approve']);
        $this->assertSame(route('logbook.request-revisi', $r1->id), $config['urls']['revisi']);
        $this->assertSame(route('logbook.archive', $r1->id), $config['urls']['archive']);
        $this->assertSame(route('logbook.review-data', $r1->id), $config['urls']['reviewData']);
        // Ringkasan server ditampilkan juga sebagai teks statis (fallback tanpa JS).
        $this->assertStringContainsString('2 dari 2 ditanggapi', $html);
        $this->assertStringContainsString('1 Sudah', $html);
        $this->assertStringContainsString('1 Sebagian', $html);
        $this->assertStringContainsString('0 diterima dosen', $html);
        foreach (['semua', 'perlu ditinjau', 'diterima', 'perlu perbaikan', 'tinjau nanti', 'legacy'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
    }

    public function test_quick_review_menanam_config_mode_quick_dengan_antrean(): void
    {
        ['r1' => $r1] = $this->scenarioSubmittedRevision();
        $next = $this->plainSubmitted('Berikutnya', now()->addMinute());

        $html = $this->actingAs($this->dosen)->get(route('quick-review.index', ['item' => $r1->id]))
            ->assertOk()->getContent();
        $this->assertStringContainsString('id="review-workspace-root"', $html);
        $config = $this->configFromHtml($html);

        $this->assertSame('quick', $config['mode']);
        $this->assertSame($r1->id, $config['entryId']);
        $this->assertNotEmpty($config['quick']);
        $this->assertSame(0, $config['quick']['queueIndex']);
        $this->assertSame(2, $config['quick']['queueCount']);
        $this->assertSame($next->id, $config['quick']['nextId']);
        $this->assertSame(route('quick-review.index', ['item' => $next->id]), $config['quick']['nextUrl']);
        $this->assertNull($config['quick']['previousUrl']);
        $this->assertStringContainsString('/quick-review/'.$r1->id.'/approve-next', $config['urls']['approve']);
        $this->assertStringContainsString('/quick-review/'.$r1->id.'/revisi-next', $config['urls']['revisi']);
        $this->assertStringContainsString('/quick-review/'.$r1->id.'/archive-next', $config['urls']['archive']);
        // Markup lama tetap ada (kompatibilitas form dosen lama).
        $this->assertStringContainsString('id="review-decision-form"', $html);
        $this->assertStringContainsString('Simpan &amp; Berikutnya', $html);
    }

    public function test_non_reviewer_tidak_mendapat_config_review_matriks_atau_catatan_dosen(): void
    {
        ['r1' => $r1] = $this->scenarioSubmittedRevision();
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'point_id' => LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->orderBy('id')->value('id'),
        ], $this->freshToken($r1, $this->dosen))->assertOk();

        // Mahasiswa pemilik: halaman lama, tanpa config review.
        $htmlMhs = $this->actingAs($this->mhs)->get(route('logbook.show', $r1))->assertOk()->getContent();
        $this->assertStringNotContainsString('review-workspace-root', $htmlMhs);
        $this->assertStringNotContainsString('review-workspace-config', $htmlMhs);

        // Penguji yang bisa melihat tetapi bukan reviewer (bukan pembimbing/dosen_id).
        $htmlPenguji = $this->actingAs($this->penguji)->get(route('logbook.show', $r1))->assertOk()->getContent();
        $this->assertStringNotContainsString('review-workspace-root', $htmlPenguji);
        $this->assertStringNotContainsString('review-workspace-config', $htmlPenguji);

        $projPenguji = $this->project($r1, $this->penguji);
        $this->assertSame('viewer', $projPenguji['role']);
        $this->assertArrayNotHasKey('review', $projPenguji);
        foreach ($projPenguji['points'] as $p) {
            $this->assertArrayNotHasKey('own_assessment', $p);
            $this->assertSame('pending', $p['verification']);
        }

        // Dosen luar (bukan reviewer): tidak pernah menerima data reviewer.
        $htmlLuar = $this->actingAs($this->dosenLuar)->get(route('logbook.show', $r1))->assertOk()->getContent();
        $this->assertStringNotContainsString('review-workspace-root', $htmlLuar);
        $this->assertStringNotContainsString('review-workspace-config', $htmlLuar);
        $projLuar = $this->actingAs($this->dosenLuar)->getJson(route('logbook.review-data', $r1->id))->assertOk()->json();
        $this->assertNotSame('dosen', $projLuar['role']);
        $this->assertArrayNotHasKey('review', $projLuar);
        $this->assertStringNotContainsString('Catatan pribadi dosen', json_encode($projLuar));
        $tokenR1 = $this->freshToken($r1, $this->dosen);
        $pointR1 = (int) LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->orderBy('id')->value('id');
        $this->actingAs($this->dosenLuar)->postJson(route('logbook.review-assessments.store', $r1->id), [
            'decision' => 'terima',
            'review_token' => $tokenR1,
            'point_id' => $pointR1,
        ])->assertForbidden();
        $this->actingAs($this->mhs)->postJson(route('logbook.review-assessments.store', $r1->id), [
            'decision' => 'terima',
            'review_token' => $tokenR1,
            'point_id' => $pointR1,
        ])->assertForbidden();
    }

    public function test_dua_reviewer_hanya_melihat_catatan_miliknya_matriks_agregat(): void
    {
        ['r1' => $r1, 'requests' => $requests] = $this->scenarioSubmittedRevision();
        $pointId = (int) $requests[0]->point_id;

        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Catatan pribadi dosen satu: satuan masih salah.',
            'point_id' => $pointId,
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        $this->assess($r1, $this->dosen2, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'note' => 'Catatan pribadi dosen dua: sudah benar.',
            'point_id' => $pointId,
        ], $this->freshToken($r1, $this->dosen2))->assertOk();

        $proj1 = $this->project($r1, $this->dosen);
        $proj2 = $this->project($r1, $this->dosen2);
        $raw1 = json_encode($proj1);
        $raw2 = json_encode($proj2);

        $this->assertStringNotContainsString('Catatan pribadi dosen dua', $raw1);
        $this->assertStringNotContainsString('Catatan pribadi dosen satu', $raw2);
        $p1 = collect($proj1['points'])->firstWhere('point_id', $pointId);
        $p2 = collect($proj2['points'])->firstWhere('point_id', $pointId);
        $this->assertSame('perlu_perbaikan', $p1['own_assessment']['decision']);
        $this->assertSame('terima', $p2['own_assessment']['decision']);
        // Blokir menang atas terima lintas reviewer (matriks agregat, tanpa membuka catatan).
        $this->assertSame('blocked', $p1['verification']);
        $this->assertSame('blocked', $p2['verification']);
        $this->assertSame(1, $proj1['review']['blocked']);
        $this->assertTrue($proj1['review']['approval_blocked']);
        // threads/thread_counts memuat status & penilaian milik reviewer yang melihat.
        $perViewerKeys = ['note_requests', 'request_count', 'threads', 'thread_counts'];
        $this->assertSame(
            array_diff_key($proj2['review'], array_flip($perViewerKeys)),
            array_diff_key($proj1['review'], array_flip($perViewerKeys))
        );
        $this->assertSame([], $proj1['review']['note_requests']);
        $this->assertSame([], $proj2['review']['note_requests']);
        $this->assertSame(1, $proj1['review']['request_count'], 'Hitungan milik dosen 1: satu perlu_perbaikan.');
        $this->assertSame(0, $proj2['review']['request_count'], 'Hitungan milik dosen 2: tidak ada perlu_perbaikan.');
    }

    // ------------------------------------------------------------------ R1: penilaian & decision

    public function test_simpan_penilaian_empat_jenis_rotasi_token_409_dan_matrix(): void
    {
        ['r1' => $r1, 'requests' => $requests] = $this->scenarioSubmittedRevision();
        $pointA = (int) $requests[0]->point_id;
        $pointB = (int) $requests[1]->point_id;

        $token = $this->freshToken($r1, $this->dosen);
        $res = $this->assess($r1, $this->dosen, ['decision' => 'terima', 'point_id' => $pointA], $token)->assertOk()->json();
        $this->assertTrue($res['ok']);
        $this->assertSame('terima', $res['assessment']['decision']);
        $this->assertSame($pointA, $res['assessment']['point_id']);
        $this->assertNotSame($token, $res['review_token'], 'Token harus berotasi setelah penilaian.');
        $this->assertSame($this->freshToken($r1, $this->dosen), $res['review_token']);
        $this->assertGreaterThan(0, $res['review_state_version']);

        // Token lama ditolak 409 dengan token terkini di badan respons.
        $conflict = $this->assess($r1, $this->dosen, ['decision' => 'tinjau_nanti', 'point_id' => $pointB], $token)
            ->assertStatus(409)->json();
        $this->assertFalse($conflict['ok']);
        $this->assertTrue($conflict['conflict']);
        $this->assertSame($res['review_token'], $conflict['review_token']);

        // Catatan wajib untuk perlu_perbaikan & catatan (422).
        $this->assess($r1, $this->dosen, ['decision' => 'perlu_perbaikan', 'point_id' => $pointB], $res['review_token'])
            ->assertStatus(422)->assertJsonValidationErrors('note');
        $this->assess($r1, $this->dosen, ['decision' => 'catatan', 'point_id' => $pointB], $res['review_token'])
            ->assertStatus(422)->assertJsonValidationErrors('note');

        $r2 = $this->assess($r1, $this->dosen, ['decision' => 'tinjau_nanti', 'point_id' => $pointB], $res['review_token'])->assertOk()->json();
        $this->assertSame('tinjau_nanti', $r2['assessment']['decision']);

        $r3 = $this->assess($r1, $this->dosen, [
            'decision' => 'perlu_perbaikan',
            'note' => 'Perbaiki sumber.',
            'point_id' => $pointB,
        ], $r2['review_token'])->assertOk()->json();
        $this->assertSame('perlu_perbaikan', $r3['assessment']['decision']);
        $this->assertSame('Perbaiki sumber.', $r3['assessment']['note']);

        $r4 = $this->assess($r1, $this->dosen, [
            'decision' => 'catatan',
            'note' => 'Informatif saja.',
            'point_id' => $pointA,
        ], $r3['review_token'])->assertOk()->json();
        $this->assertSame('catatan', $r4['assessment']['decision']);

        $proj = $this->project($r1, $this->dosen);
        // Penilaian terakhir poin A = catatan (informatif, bukan diterima) → pending;
        // poin B = perlu_perbaikan → blocked.
        $this->assertSame(0, $proj['review']['accepted']);
        $this->assertSame(1, $proj['review']['blocked']);
        $this->assertSame(1, $proj['review']['pending']);
        $this->assertTrue($proj['review']['approval_blocked']);
        $this->assertFalse($proj['review']['requires_confirmation']);
        $this->assertContains($pointB, $proj['review']['blocking_point_ids']);
        $this->assertNotContains($pointA, $proj['review']['accepted_point_ids']);
        $this->assertSame('catatan', collect($proj['points'])->firstWhere('point_id', $pointA)['own_assessment']['decision']);
        // Penilaian tidak mengubah status entri.
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);
        // Terima satu poin tidak mengubah poin lain.
        $pB = collect($proj['points'])->firstWhere('point_id', $pointB);
        $this->assertSame('perlu_perbaikan', $pB['own_assessment']['decision']);
    }

    public function test_ringkasan_konsisten_detail_quick_filter_edit_hapus_dan_muat_ulang(): void
    {
        // 1) Hapus anotasi draft sebelum kirim → notes_count mengikuti data server.
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Hitungan',
            'progres_kendala' => 'Ringkasan.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf(),
        ])->assertCreated();
        $draft = LogbookEntry::findOrFail($res->json('entry_id'));
        $a1 = $this->annotate($draft, $this->mhs, 'Catatan pertama.', 3);
        $a2 = $this->annotate($draft, $this->mhs, 'Catatan kedua.', 4);
        $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $a1['id']), $this->versions($draft))->assertOk();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft->id), $this->versions($draft))->assertOk();
        $entry = $draft->fresh();

        $proj = $this->project($entry, $this->dosen);
        $this->assertSame('logbook', $proj['summary']['mode']);
        $this->assertSame(1, $proj['summary']['notes_count']);
        $this->assertSame(1, $proj['all_points_count']);

        // Filter apa pun tidak mengubah summary/review.
        foreach (['semua', 'legacy', 'pending', 'accepted', 'blocked', 'required'] as $filter) {
            $filtered = $this->project($entry, $this->dosen, $filter === 'semua' ? [] : ['filter' => $filter]);
            $this->assertSame($proj['summary'], $filtered['summary'], 'Summary berubah untuk filter '.$filter);
            $this->assertSame($proj['review'], $filtered['review'], 'Review berubah untuk filter '.$filter);
        }
        $legacyFiltered = $this->project($entry, $this->dosen, ['filter' => 'legacy']);
        $this->assertCount(1, $legacyFiltered['points']);
        $this->assertTrue($legacyFiltered['points'][0]['legacy']);

        // Detail & Quick memakai angka yang sama (config HTML).
        $htmlDetail = $this->actingAs($this->dosen)->get(route('logbook.show', $entry))->assertOk()->getContent();
        $cfgDetail = $this->configFromHtml($htmlDetail);
        $htmlQuick = $this->actingAs($this->dosen)->get(route('quick-review.index', ['item' => $entry->id]))->assertOk()->getContent();
        $cfgQuick = $this->configFromHtml($htmlQuick);
        $this->assertSame($proj['summary'], $cfgDetail['projection']['summary']);
        $this->assertSame($proj['summary'], $cfgQuick['projection']['summary']);
        $this->assertSame($proj['review'], $cfgDetail['projection']['review']);
        $this->assertSame($proj['review'], $cfgQuick['projection']['review']);
        $this->assertStringContainsString('1 catatan', $htmlDetail);

        // 2) Revisi: ringkasan klaim & diterima konsisten sebelum/sesudah penilaian + filter.
        ['r1' => $r1, 'requests' => $requests] = $this->scenarioSubmittedRevision();
        $before = $this->project($r1, $this->dosen);
        $this->assertSame('revision', $before['summary']['mode']);
        $this->assertSame(2, $before['summary']['required']);
        $this->assertSame(2, $before['summary']['answered']);
        $this->assertSame(1, $before['summary']['claims_sudah']);
        $this->assertSame(1, $before['summary']['claims_sebagian']);
        $this->assertSame(0, $before['summary']['verified_accepted']);
        $this->assertSame(0, $before['review']['accepted']);

        $pointA = (int) $requests[0]->point_id;
        $this->assess($r1, $this->dosen, ['decision' => 'terima', 'point_id' => $pointA], $this->freshToken($r1, $this->dosen))->assertOk();

        $after = $this->project($r1, $this->dosen);
        $this->assertSame(1, $after['summary']['verified_accepted']);
        $this->assertSame($after['review']['accepted'], $after['summary']['verified_accepted']);
        $this->assertSame(1, $after['review']['pending']);
        $this->assertTrue($after['review']['requires_confirmation']);
        $htmlDetail = $this->actingAs($this->dosen)->get(route('logbook.show', $r1))->assertOk()->getContent();
        $cfgDetail = $this->configFromHtml($htmlDetail);
        $this->assertSame($after['summary'], $cfgDetail['projection']['summary']);
        $this->assertStringContainsString('1 diterima dosen', $htmlDetail);
        foreach (['semua', 'pending', 'accepted'] as $filter) {
            $f = $this->project($r1, $this->dosen, $filter === 'semua' ? [] : ['filter' => $filter]);
            $this->assertSame($after['summary'], $f['summary']);
            $this->assertSame($after['review'], $f['review']);
        }
    }

    public function test_poin_baru_dari_anotasi_lanjut_poin_dan_publish_hanya_yang_ditandai(): void
    {
        ['r1' => $r1, 'requests' => $requests] = $this->scenarioSubmittedRevision();
        $token = $this->freshToken($r1, $this->dosen);

        // Anotasi baru dosen pada PDF entri revisi (bukan dari mahasiswa).
        $newNote = $this->annotate($r1, $this->dosen, 'Tambahkan pembahasan keterbatasan.', 17, [0.15, 0.20, 0.35, 0.24]);
        $res = $this->assess($r1, $this->dosen, [
            'decision' => 'perlu_perbaikan',
            'note' => 'Jelaskan keterbatasan penelitian.',
            'source_comment_id' => $newNote['id'],
        ], $token)->assertOk()->json();
        $newPointId = (int) $res['assessment']['point_id'];
        $this->assertNotNull($res['assessment']['source_comment_id']);
        $this->assertNotContains($newPointId, $requests->pluck('point_id')->all());

        // Ulangi pada anotasi yang sama → tidak menggandakan poin.
        $again = $this->assess($r1, $this->dosen, [
            'decision' => 'perlu_perbaikan',
            'note' => 'Jelaskan keterbatasan penelitian.',
            'source_comment_id' => $newNote['id'],
        ], $res['review_token'])->assertOk()->json();
        $this->assertSame($newPointId, $again['assessment']['point_id']);
        $this->assertSame(1, LogbookReviewPoint::where('source_comment_id', $newNote['id'])->count());
        $this->assertSame(1, LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->where('point_id', $newPointId)->count());

        // Catatan informatif pada poin tersendiri (anotasi lain).
        $infoNote = $this->annotate($r1, $this->dosen, 'Format tabel sudah konsisten.', 18, [0.15, 0.30, 0.35, 0.34]);
        $info = $this->assess($r1, $this->dosen, [
            'decision' => 'catatan',
            'note' => 'Pertahankan konsistensi format.',
            'source_comment_id' => $infoNote['id'],
        ], $again['review_token'])->assertOk()->json();

        // Tinjau nanti pada poin lama A (tidak menerbitkan tugas) + lanjut poin lama B via point_id.
        $pointA = (int) $requests[0]->point_id;
        $pointB = (int) $requests[1]->point_id;
        $tn = $this->assess($r1, $this->dosen, ['decision' => 'tinjau_nanti', 'point_id' => $pointA], $info['review_token'])->assertOk()->json();
        $continue = $this->assess($r1, $this->dosen, [
            'decision' => 'perlu_perbaikan',
            'note' => 'Lanjut: lengkapi sumber untuk seluruh kolom.',
            'review_request_id' => $requests[1]->id,
        ], $tn['review_token'])->assertOk()->json();
        $this->assertSame($pointB, $continue['assessment']['point_id']);

        // Request revisi → hanya perlu_perbaikan/catatan milik reviewer yang terbit.
        $tokenLatest = $this->freshToken($r1, $this->dosen);
        $out = $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $r1->id), [
            'feedback_dosen' => 'Silakan lengkapi keterbatasan dan sumber data pada revisi berikutnya.',
            'review_token' => $tokenLatest,
        ])->assertOk()->json();
        $this->assertTrue($out['ok']);
        $this->assertSame(LogbookEntry::STATUS_REVISI, $r1->fresh()->status);

        $published = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->orderBy('id')->get();
        $this->assertCount(3, $published);
        $byPoint = $published->keyBy('point_id');
        $this->assertTrue($byPoint->has($newPointId));
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $byPoint[$newPointId]->kind);
        $this->assertSame(LogbookReviewRequest::STATUS_ACTIVE, $byPoint[$newPointId]->status);
        $this->assertTrue($byPoint->has((int) $info['assessment']['point_id']));
        $this->assertSame(LogbookReviewRequest::KIND_INFORMATIF, $byPoint[(int) $info['assessment']['point_id']]->kind);
        $this->assertSame(LogbookReviewRequest::STATUS_INFORMATIONAL, $byPoint[(int) $info['assessment']['point_id']]->status);
        $this->assertFalse($byPoint->has($pointA), 'Tinjau nanti tidak boleh menerbitkan tugas.');
        $this->assertTrue($byPoint->has($pointB));
        $this->assertSame($pointB, (int) $byPoint[$pointB]->point_id, 'Poin lama dilanjutkan, bukan dibuat ulang.');
        $this->assertSame(1, LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->whereKey($pointB)->count());
        $this->assertSame($this->dosen->id, $byPoint[$pointB]->author_id, 'Permintaan lanjutan dibuat pada putaran/entri aktif.');
    }

    public function test_approve_blocked_konfirmasi_dan_siap_di_detail_dan_quick(): void
    {
        // (a) Siap: semua poin diterima → approve biasa berhasil.
        ['r1' => $r1, 'requests' => $requests] = $this->scenarioSubmittedRevision();
        foreach ($requests as $req) {
            $this->assess($r1, $this->dosen, ['decision' => 'terima', 'point_id' => (int) $req->point_id], $this->freshToken($r1, $this->dosen))->assertOk();
        }
        $proj = $this->project($r1, $this->dosen);
        $this->assertTrue($proj['review']['can_approve']);
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $r1->id), [
            'review_token' => $proj['entry']['review_token'],
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $r1->fresh()->status);

        // (b) Blokir: rekan menandai perlu_perbaikan → approve 409 blocked (konfirmasi pun tidak menembus).
        [$blocked, $point, ] = $this->structuredEntry($this->dosen2, LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN, 'Perbaiki dulu.', [
            'submitted_at' => now()->subMinutes(8),
        ]);
        $tokenB = $this->freshToken($blocked, $this->dosen);
        $resB = $this->actingAs($this->dosen)->postJson(route('logbook.approve', $blocked->id), [
            'review_token' => $tokenB,
            'confirm_unreviewed' => 1,
        ])->assertStatus(409)->json();
        $this->assertSame('blocked', $resB['error']);
        $this->assertTrue($resB['blocked']);
        $this->assertSame(1, $resB['blocking_count']);
        $this->assertSame([$point->id], $resB['blocking_point_ids']);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $blocked->fresh()->status);

        // (c) Perlu konfirmasi (detail): 409 confirmation_required → confirm + token → 200.
        [$confirm, $pointC] = $this->structuredEntry($this->dosen, LogbookReviewAssessment::DECISION_TINJAU_NANTI, null, [
            'submitted_at' => now()->subMinutes(7),
        ]);
        $tokenC = $this->freshToken($confirm, $this->dosen);
        $resC = $this->actingAs($this->dosen)->postJson(route('logbook.approve', $confirm->id), [
            'review_token' => $tokenC,
        ])->assertStatus(409)->json();
        $this->assertSame('confirmation_required', $resC['error']);
        $this->assertTrue($resC['confirmation_required']);
        $this->assertSame(1, $resC['pending_count']);
        $this->assertSame([$pointC->id], $resC['pending_point_ids']);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $confirm->fresh()->status);

        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $confirm->id), [
            'review_token' => $resC['review_token'],
            'confirm_unreviewed' => 1,
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $confirm->fresh()->status);

        // (d) Quick JSON: 409 tetap di item, sukses mengembalikan next {id,url}; redirect lama utuh.
        $q1 = $this->plainSubmitted('Cepat satu', now()->subMinutes(60));
        $q2 = $this->plainSubmitted('Cepat dua', now()->subMinutes(50));
        $q3 = $this->plainSubmitted('Cepat tiga', now()->subMinutes(40));

        $html = $this->actingAs($this->dosen)->get(route('quick-review.index', ['item' => $q1->id]))->assertOk()->getContent();
        $cfg = $this->configFromHtml($html);
        $this->assertSame($q2->id, $cfg['quick']['nextId']);
        $this->assertSame(route('quick-review.index', ['item' => $q2->id]), $cfg['quick']['nextUrl']);
        $this->assertStringContainsString('/quick-review/'.$q1->id.'/approve-next', $cfg['urls']['approve']);

        // Quick dengan poin pending: 409 dulu, lalu sukses + next.
        $qConfirm = $this->plainSubmitted('Cepat konfirmasi', now()->subMinutes(30));
        LogbookReviewPoint::create(['mahasiswa_ta_id' => $this->ta->id, 'origin_entry_id' => $qConfirm->id, 'created_by' => $this->dosen->id]);
        $qp = LogbookReviewPoint::where('origin_entry_id', $qConfirm->id)->firstOrFail();
        LogbookReviewAssessment::create([
            'logbook_entry_id' => $qConfirm->id, 'cycle' => 1, 'point_id' => $qp->id,
            'reviewer_id' => $this->dosen->id, 'decision' => LogbookReviewAssessment::DECISION_TINJAU_NANTI,
        ]);
        $tokenQ = $this->freshToken($qConfirm, $this->dosen);
        $first = $this->actingAs($this->dosen)->postJson(route('quick-review.approve-next', $qConfirm->id), ['review_token' => $tokenQ])
            ->assertStatus(409)->json();
        $this->assertSame('confirmation_required', $first['error']);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $qConfirm->fresh()->status);
        $this->actingAs($this->dosen)->postJson(route('quick-review.approve-next', $qConfirm->id), [
            'review_token' => $first['review_token'],
            'confirm_unreviewed' => 1,
        ])->assertOk()->assertJsonPath('ok', true)
            ->assertJsonPath('next.id', $blocked->id)
            ->assertJsonPath('next.url', route('quick-review.index', ['item' => $blocked->id]));

        // JSON siap: next menunjuk penerus antrean; entri sudah keluar antrean.
        $this->actingAs($this->dosen)->postJson(route('quick-review.approve-next', $q2->id), [])
            ->assertOk()->assertJsonPath('next.id', $q3->id);

        // Non-JSON: redirect ke item berikutnya (perilaku lama dipertahankan).
        $this->actingAs($this->dosen)->post(route('quick-review.approve-next', $q1->id), [])
            ->assertRedirect(route('quick-review.index', ['item' => $q3->id]));
    }

    public function test_revisi_min_20_dan_arsip_bukan_approval(): void
    {
        $entry = $this->plainSubmitted('Revisi dan arsip');
        $token = $this->freshToken($entry, $this->dosen);

        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $entry->id), [
            'feedback_dosen' => 'Terlalu pendek.',
            'review_token' => $token,
        ])->assertStatus(422)->assertJsonValidationErrors('feedback_dosen');
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $entry->fresh()->status);

        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $entry->id), [
            'feedback_dosen' => 'Perbaiki metodologi dan lengkapi data hasil pengujian.',
            'review_token' => $token,
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(LogbookEntry::STATUS_REVISI, $entry->fresh()->status);

        $archiveTarget = $this->plainSubmitted('Target arsip');
        $tokenA = $this->freshToken($archiveTarget, $this->dosen);
        $this->actingAs($this->dosen)->postJson(route('logbook.archive', $archiveTarget->id), [
            'archive_reason' => 'Sudah dibahas saat bimbingan.',
            'review_token' => $tokenA,
        ])->assertOk()->assertJsonPath('ok', true);
        $fresh = $archiveTarget->fresh();
        $this->assertSame(LogbookEntry::STATUS_ARCHIVED, $fresh->status);
        $this->assertNotSame(LogbookEntry::STATUS_APPROVED, $fresh->status);
        $this->assertSame('Sudah dibahas saat bimbingan.', $fresh->archive_reason);
    }

    public function test_revisi_tanpa_pesan_boleh_bila_sudah_ada_permintaan(): void
    {
        $entry = $this->plainSubmitted('Revisi tanpa pesan');
        PdfComment::create([
            'logbook_entry_id' => $entry->id, 'user_id' => $this->dosen->id,
            'page_number' => 1, 'comment' => 'Perbaiki tabel.', 'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'file_version' => 1,
        ]);

        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $entry->id), [
            'feedback_dosen' => '',
            'review_token' => $this->freshToken($entry, $this->dosen),
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(LogbookEntry::STATUS_REVISI, $entry->fresh()->status);
        $this->assertSame(1, LogbookReviewRequest::where('logbook_entry_id', $entry->id)->count());
    }

    public function test_legacy_tanpa_poin_tetap_direview_lewat_config_dan_approve(): void
    {
        $entry = $this->makeSubmittedLogbook('Legacy', 5, 'Catatan mahasiswa lama.');
        $proj = $this->project($entry, $this->dosen);
        $this->assertSame('logbook', $proj['summary']['mode']);
        $this->assertSame(0, $proj['review']['points']);
        $this->assertTrue($proj['review']['can_approve']);
        $this->assertSame(0, $proj['review']['blocked']);
        $this->assertGreaterThanOrEqual(1, $proj['summary']['notes_count']);

        $html = $this->actingAs($this->dosen)->get(route('logbook.show', $entry))->assertOk()->getContent();
        $cfg = $this->configFromHtml($html);
        $this->assertSame('detail', $cfg['mode']);
        $this->assertSame($proj['review'], $cfg['projection']['review']);
        $legacyPoints = array_filter($cfg['projection']['points'], fn ($p) => ($p['legacy'] ?? false) === true);
        $this->assertNotEmpty($legacyPoints);

        // Entri lama tanpa state terstruktur tetap dapat disetujui (token dikirim tetap dicek).
        $token = $proj['entry']['review_token'];
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $entry->id), [
            'review_token' => $token,
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $entry->fresh()->status);
    }

    // ------------------------------------------------------------------ R2: bulk

    public function test_bulk_preview_klasifikasi_siap_konfirmasi_terblokir_dilewati(): void
    {
        $siap = $this->plainSubmitted('Siap', now()->subMinutes(40));
        [$confirm, $pointC] = $this->structuredEntry($this->dosen, LogbookReviewAssessment::DECISION_TINJAU_NANTI);
        [$blocked, $pointB] = $this->structuredEntry($this->dosen2, LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN, 'Perbaiki.');
        $sudah = $this->plainSubmitted('Sudah diproses', now()->subMinutes(50), ['status' => LogbookEntry::STATUS_APPROVED, 'reviewed_at' => now()]);

        // Program lain (bukan kewenangan dosen ini).
        $taLain = MahasiswaTa::create([
            'user_id' => $this->makeUser('Mhs Lain G2b', 'mahasiswa', ['nim' => 'G2B'.substr(md5(uniqid()), 0, 8)])->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosenLuar->id,
            'judul_ta' => 'Lain',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
        $milikOrang = LogbookEntry::create([
            'mahasiswa_ta_id' => $taLain->id,
            'dosen_id' => $this->dosenLuar->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'topik' => 'Bukan kewenangan',
            'tanggal_bimbingan' => now()->toDateString(),
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now()->subMinutes(30),
        ]);

        $ids = [$siap->id, $confirm->id, $blocked->id, $sudah->id, $milikOrang->id, 999999];
        $res = $this->actingAs($this->dosen)->postJson(route('materials-review.bulk-preview'), ['ids' => $ids])
            ->assertOk()->json();

        $this->assertTrue($res['ok']);
        $this->assertSame(1, $res['summary']['siap']);
        $this->assertSame(1, $res['summary']['perlu_konfirmasi']);
        $this->assertSame(1, $res['summary']['terblokir']);
        $this->assertSame(3, $res['summary']['dilewati']);
        $byId = collect($res['entries'])->keyBy('id');
        $this->assertSame('siap', $byId[$siap->id]['status']);
        $this->assertSame('perlu_konfirmasi', $byId[$confirm->id]['status']);
        $this->assertSame([$pointC->id], $byId[$confirm->id]['pending_point_ids']);
        $this->assertSame($this->freshToken($confirm, $this->dosen), $byId[$confirm->id]['review_token']);
        $this->assertSame('terblokir', $byId[$blocked->id]['status']);
        $this->assertSame([$pointB->id], $byId[$blocked->id]['blocking_point_ids']);
        $this->assertNotEmpty($byId[$blocked->id]['alasan']);
        $this->assertSame('dilewati', $byId[$sudah->id]['status']);
        $this->assertSame('dilewati', $byId[$milikOrang->id]['status']);
        $this->assertNotEmpty($byId[$milikOrang->id]['alasan']);
        // R1 H3: id tidak ditemukan tetap punya baris dilewati tanpa token.
        $this->assertTrue($byId->has(999999));
        $this->assertSame('dilewati', $byId[999999]['status']);
        $this->assertSame('entri tidak ditemukan', $byId[999999]['alasan']);
        foreach ([$sudah->id, $milikOrang->id, 999999] as $dilewatiId) {
            $this->assertArrayNotHasKey('review_token', $byId[$dilewatiId]);
        }

        // Fallback non-JSON: redirect + session preview.
        $this->actingAs($this->dosen)->post(route('materials-review.bulk-preview'), ['ids' => [$siap->id]])
            ->assertRedirect()->assertSessionHas('bulk_preview');
        // Validasi & otorisasi.
        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk-preview'), ['ids' => []])
            ->assertStatus(422)->assertJsonValidationErrors('ids');
        $this->actingAs($this->mhs)->postJson(route('materials-review.bulk-preview'), ['ids' => [$siap->id]])
            ->assertForbidden();
    }

    public function test_bulk_approve_konfirmasi_per_entri_tidak_bocor_dan_notifikasi_sekali(): void
    {
        $siapA = $this->plainSubmitted('Siap A', now()->subMinutes(40));
        $siapB = $this->plainSubmitted('Siap B', now()->subMinutes(35));
        [$confirm, ] = $this->structuredEntry($this->dosen, LogbookReviewAssessment::DECISION_TINJAU_NANTI);
        [$blocked, ] = $this->structuredEntry($this->dosen2, LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN, 'Perbaiki.');
        $stale = $this->plainSubmitted('Stale', now()->subMinutes(20), ['status' => LogbookEntry::STATUS_APPROVED, 'reviewed_at' => now()]);
        $sudah = $this->plainSubmitted('Sudah', now()->subMinutes(45), ['status' => LogbookEntry::STATUS_APPROVED, 'reviewed_at' => now()]);

        $preview = $this->actingAs($this->dosen)->postJson(route('materials-review.bulk-preview'), [
            'ids' => [$siapA->id, $siapB->id, $confirm->id, $blocked->id, $stale->id, $sudah->id],
        ])->assertOk()->json();
        $byId = collect($preview['entries'])->keyBy('id');

        // Tanpa confirmations: hanya siap yang diproses; yang perlu konfirmasi tetap menunggu.
        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$siapA->id, $confirm->id, $blocked->id, $sudah->id],
            'versions' => [
                $siapA->id => $byId[$siapA->id]['review_token'],
                $confirm->id => $byId[$confirm->id]['review_token'],
                $blocked->id => $byId[$blocked->id]['review_token'],
            ],
        ])->assertRedirect();
        $results = session('bulk_review_results');
        $this->assertSame('diproses', $results[$siapA->id]['status']);
        $this->assertSame('perlu_konfirmasi', $results[$confirm->id]['status']);
        $this->assertSame('diblokir', $results[$blocked->id]['status']);
        $this->assertSame('dilewati', $results[$sudah->id]['status']);

        $this->assertSame(LogbookEntry::STATUS_APPROVED, $siapA->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $confirm->fresh()->status, 'Tanpa konfirmasi tidak boleh menyetujui entri pending.');
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $blocked->fresh()->status);
        Notification::assertSentToTimes($this->mhs, ActivityNotification::class, 1);

        // Confirmations hanya untuk entri yang dikonfirmasi (per-entri, tidak bocor).
        $preview2 = $this->actingAs($this->dosen)->postJson(route('materials-review.bulk-preview'), [
            'ids' => [$confirm->id, $siapB->id],
        ])->assertOk()->json();
        $byId2 = collect($preview2['entries'])->keyBy('id');

        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$confirm->id, $siapB->id],
            'confirmations' => [$confirm->id => true],
            'versions' => [
                $confirm->id => $byId2[$confirm->id]['review_token'],
                $siapB->id => $byId2[$siapB->id]['review_token'],
            ],
        ])->assertRedirect();
        $results2 = session('bulk_review_results');
        $this->assertSame('diproses', $results2[$confirm->id]['status']);
        $this->assertSame('diproses', $results2[$siapB->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $confirm->fresh()->status);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $siapB->fresh()->status);
        Notification::assertSentToTimes($this->mhs, ActivityNotification::class, 3);

        // Versi basi (token sebelum penilaian) → tidak diproses dan tidak menyetujui.
        $pending2 = $this->plainSubmitted('Versi basi', now()->subMinutes(15));
        LogbookReviewPoint::create(['mahasiswa_ta_id' => $this->ta->id, 'origin_entry_id' => $pending2->id, 'created_by' => $this->dosen->id]);
        $p2 = LogbookReviewPoint::where('origin_entry_id', $pending2->id)->firstOrFail();
        LogbookReviewAssessment::create([
            'logbook_entry_id' => $pending2->id, 'cycle' => 1, 'point_id' => $p2->id,
            'reviewer_id' => $this->dosen->id, 'decision' => LogbookReviewAssessment::DECISION_TINJAU_NANTI,
        ]);
        $oldToken = $this->freshToken($pending2, $this->dosen);
        LogbookEntry::whereKey($pending2->id)->update(['review_state_version' => ((int) $pending2->fresh()->review_state_version) + 1]);
        $this->assertNotSame($oldToken, $this->freshToken($pending2, $this->dosen), 'Token berubah setelah versi state naik.');

        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'approve',
            'ids' => [$pending2->id],
            'confirmations' => [$pending2->id => true],
            'versions' => [$pending2->id => $oldToken],
        ])->assertRedirect();
        $results3 = session('bulk_review_results');
        $this->assertNotSame('diproses', $results3[$pending2->id]['status']);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $pending2->fresh()->status, 'Versi basi tidak boleh disetujui.');
        $this->assertNotEmpty($results3[$pending2->id]['alasan']);

        // Batch tidak menandai entri yang sudah diproses; penolakan mahasiswa tetap 403.
        $this->actingAs($this->mhs)->post(route('materials-review.bulk'), ['aksi' => 'approve', 'ids' => [$stale->id]])->assertForbidden();
    }

    public function test_bulk_revisi_poin_ditandai_vs_pesan_umum_stale_dan_notifikasi_sekali(): void
    {
        // (a) Entri dengan poin yang ditandai perlu_perbaikan milik reviewer.
        $marked = $this->plainSubmitted('Ditandai', now()->subMinutes(40));
        $pMarked = LogbookReviewPoint::create(['mahasiswa_ta_id' => $this->ta->id, 'origin_entry_id' => $marked->id, 'created_by' => $this->dosen->id]);
        $pUnmarked = LogbookReviewPoint::create(['mahasiswa_ta_id' => $this->ta->id, 'origin_entry_id' => $marked->id, 'created_by' => $this->dosen->id]);
        LogbookReviewAssessment::create([
            'logbook_entry_id' => $marked->id, 'cycle' => 1, 'point_id' => $pMarked->id,
            'reviewer_id' => $this->dosen->id, 'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN, 'note' => 'Perbaiki bagian A.',
        ]);
        LogbookReviewAssessment::create([
            'logbook_entry_id' => $marked->id, 'cycle' => 1, 'point_id' => $pUnmarked->id,
            'reviewer_id' => $this->dosen->id, 'decision' => LogbookReviewAssessment::DECISION_TINJAU_NANTI,
        ]);

        // (b) Entri tanpa poin ditandai → pesan umum.
        $general = $this->plainSubmitted('Umum', now()->subMinutes(30));

        // (c) Entri sudah diproses (stale) → dilewati.
        $stale = $this->plainSubmitted('Stale revisi', now()->subMinutes(20), ['status' => LogbookEntry::STATUS_APPROVED, 'reviewed_at' => now()]);

        // Validasi pesan min 20 huruf (aturan sama dengan satuan).
        $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'revisi',
            'ids' => [$marked->id],
            'feedback_dosen' => 'Terlalu pendek.',
        ])->assertStatus(422)->assertJsonValidationErrors('feedback_dosen');

        $token = $this->actingAs($this->dosen)->postJson(route('materials-review.bulk-preview'), [
            'ids' => [$marked->id, $general->id, $stale->id],
        ])->assertOk()->json();
        $byId = collect($token['entries'])->keyBy('id');

        $res = $this->actingAs($this->dosen)->postJson(route('materials-review.bulk'), [
            'aksi' => 'revisi',
            'ids' => [$marked->id, $general->id, $stale->id],
            'feedback_dosen' => 'Silakan perbaiki bagian yang ditandai dan lengkapi data.',
            'versions' => [
                $marked->id => $byId[$marked->id]['review_token'],
                $general->id => $byId[$general->id]['review_token'],
                $stale->id => $byId[$stale->id]['review_token'] ?? 'apa-saja',
            ],
        ])->assertRedirect();
        $rincian = session('bulk_review_results');
        $this->assertSame('diproses', $rincian[$marked->id]['status']);
        $this->assertSame('diproses', $rincian[$general->id]['status']);
        $this->assertSame('dilewati', $rincian[$stale->id]['status']);

        $marked = $marked->fresh();
        $general = $general->fresh();
        $this->assertSame(LogbookEntry::STATUS_REVISI, $marked->status);
        $this->assertSame(LogbookEntry::STATUS_REVISI, $general->status);
        $this->assertSame('Silakan perbaiki bagian yang ditandai dan lengkapi data.', $general->feedback_dosen);
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $stale->fresh()->status);
        $this->assertNotEmpty($rincian[$stale->id]['alasan']);
        $this->assertStringContainsString('2 entri diminta revisi', (string) session('success'));

        // Hanya poin perlu_perbaikan milik reviewer yang diterbitkan.
        $published = LogbookReviewRequest::where('logbook_entry_id', $marked->id)->get();
        $this->assertCount(1, $published);
        $this->assertSame($pMarked->id, (int) $published[0]->point_id);
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $published[0]->kind);
        $generalPublished = LogbookReviewRequest::where('logbook_entry_id', $general->id)->get();
        $this->assertCount(1, $generalPublished, 'Pesan umum menjadi satu permintaan perbaikan umum.');
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $generalPublished[0]->kind);
        $this->assertSame(LogbookReviewRequest::STATUS_ACTIVE, $generalPublished[0]->status);
        $this->assertNull($generalPublished[0]->source_comment_id);
        $this->assertSame('Silakan perbaiki bagian yang ditandai dan lengkapi data.', $generalPublished[0]->text_snapshot);
        $this->assertSame(0, LogbookReviewRequest::where('logbook_entry_id', $stale->id)->count());

        // Notifikasi sekali per entri terproses (2 entri → 1 notif mahasiswa masing-masing).
        Notification::assertSentToTimes($this->mhs, ActivityNotification::class, 2);

        // Non-JSON tetap redirect + pesan (perilaku lama).
        $general2 = $this->plainSubmitted('Umum dua', now()->subMinutes(10));
        $this->actingAs($this->dosen)->post(route('materials-review.bulk'), [
            'aksi' => 'revisi',
            'ids' => [$general2->id],
            'feedback_dosen' => 'Tolong lengkapi pembahasan hasil dan simpulkan dengan jelas.',
        ])->assertRedirect()->assertSessionHas('bulk_review_results');
        $this->assertSame(LogbookEntry::STATUS_REVISI, $general2->fresh()->status);
        $general2Published = LogbookReviewRequest::where('logbook_entry_id', $general2->id)->get();
        $this->assertCount(1, $general2Published);
        $this->assertNull($general2Published[0]->source_comment_id);
        $this->assertSame('Tolong lengkapi pembahasan hasil dan simpulkan dengan jelas.', $general2Published[0]->text_snapshot);
    }

    public function test_halaman_review_bahan_menampilkan_pratinjau_dan_kontrol_batch(): void
    {
        $siap = $this->plainSubmitted('Siap halaman', now()->subMinutes(40));
        [$confirm, ] = $this->structuredEntry($this->dosen, LogbookReviewAssessment::DECISION_TINJAU_NANTI);
        [$blocked, ] = $this->structuredEntry($this->dosen2, LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN, 'Perbaiki.');

        $html = $this->actingAs($this->dosen)->get(route('materials-review.index'))->assertOk()->getContent();
        // Markup lama tetap (tes lama).
        foreach (['Pilih semua', 'Setujui', 'Arsipkan', 'Dikirim '] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringContainsString('Bahan Seminar / Sidang belum dibaca', $html);
        // Kontrol baru.
        $this->assertStringContainsString('id="review-batch-config"', $html);
        $this->assertStringContainsString('review-batch', $html);
        $this->assertStringContainsString('Minta Revisi', $html);
        $this->assertStringContainsString('id="batch-preview-summary"', $html);
        $this->assertStringContainsString('id="batch-confirm-hidden"', $html);
        $config = $this->configFromHtml($html, 'review-batch-config');
        $this->assertSame(route('materials-review.bulk'), $config['urls']['bulk']);
        $this->assertSame(route('materials-review.bulk-preview'), $config['urls']['preview']);
        $byId = collect($config['preview']['entries'])->keyBy('id');
        $this->assertSame('siap', $byId[$siap->id]['status']);
        $this->assertSame('perlu_konfirmasi', $byId[$confirm->id]['status']);
        $this->assertSame('terblokir', $byId[$blocked->id]['status']);
        $this->assertStringContainsString('1 siap · 1 perlu konfirmasi · 1 terblokir · 0 dilewati', $html);
    }
}
