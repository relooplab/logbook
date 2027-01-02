<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewAssessment;
use App\Models\LogbookReviewPoint;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Support\Logbook\ReviewWorkspacePresenter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Layar review dosen (Prompt 1 server): menilai jawaban/catatan mahasiswa,
 * mengurungkan penilaian, dan daftar kartu/utas untuk dosen.
 */
class ReviewUtasDosenTest extends TestCase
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

        foreach (['admin', 'system_admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = $this->makeUser('Dosen Utas', 'dosen', ['nidn' => 'UTS'.substr(md5(uniqid()), 0, 8)]);
        $this->dosen2 = $this->makeUser('Dosen Dua Utas', 'dosen', ['nidn' => 'UTS'.substr(md5(uniqid()), 0, 8)]);
        $this->dosenLuar = $this->makeUser('Dosen Luar Utas', 'dosen', ['nidn' => 'UTS'.substr(md5(uniqid()), 0, 8)]);
        $this->mhs = $this->makeUser('Mhs Utas', 'mahasiswa', ['nim' => 'UTS'.substr(md5(uniqid()), 0, 8)]);
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'judul_ta' => 'Judul Utas Dosen',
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

    private function annotate(LogbookEntry $entry, User $user, string $text, int $page = 4, array $coords = [0.1, 0.2, 0.3, 0.4]): array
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

    private function destroyAssessment(LogbookEntry $entry, User $user, array $payload): TestResponse
    {
        return $this->actingAs($user)->deleteJson(route('logbook.review-assessments.destroy', $entry->id), $payload);
    }

    /**
     * Buat logbook terkirim berisi catatan mahasiswa (satu/lebih anotasi).
     *
     * @param  array<int,array{text:string,page?:int,coords?:array<int,float>}>  $notes
     */
    private function makeSubmittedLogbook(string $topik = 'Topik Utas', array $notes = [['text' => 'Catatan mahasiswa awal.', 'page' => 4]]): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Ringkasan awal.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf(),
        ])->assertCreated();
        $entry = LogbookEntry::findOrFail($res->json('entry_id'));

        foreach ($notes as $note) {
            $this->annotate(
                $entry,
                $this->mhs,
                $note['text'],
                $note['page'] ?? 4,
                $note['coords'] ?? [0.1, 0.2, 0.3, 0.4]
            );
            $entry->refresh();
        }

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry->id), array_merge([
            'confirm_new_despite_revision' => 1,
        ], $this->versions($entry)))->assertOk();

        $fresh = $entry->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->status);

        return $fresh;
    }

    private function makeLegacyParent(string $feedback = 'Perbaiki pembahasan hasil pengujian.', string $topik = 'Topik induk'): LogbookEntry
    {
        $path = 'lampiran/induk-'.uniqid().'.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n% uji\n");
        $sesi = (int) LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)
            ->where('jenis', LogbookEntry::JENIS_LOGBOOK)->max('sesi_ke') + 1;

        return LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $sesi,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Ringkasan awal.',
            'status' => LogbookEntry::STATUS_REVISI,
            'feedback_dosen' => $feedback,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subHour(),
            'lampiran_path' => $path,
            'lampiran_original_name' => 'induk.pdf',
        ]);
    }

    /**
     * Buat revisi terkirim dengan baris jawaban.
     *
     * @param  array<int,array{text:string,page?:int,coords?:array<int,float>}>  $answers
     * @param  callable|null  $extra  fn(array $row, array $annotation, int $i): array
     * @return array{0:LogbookEntry,1:array<int,array>,2:array<int,array>}
     */
    private function makeRevision(LogbookEntry $parent, array $answers, ?callable $extra = null): array
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi.pdf'),
        ])->assertCreated();
        $entry = LogbookEntry::findOrFail($res->json('entry_id'));

        $annotations = [];
        $rows = [];
        foreach ($answers as $i => $answer) {
            $ann = $this->annotate(
                $entry,
                $this->mhs,
                $answer['text'],
                $answer['page'] ?? 2,
                $answer['coords'] ?? [0.2, 0.3, 0.4, 0.5]
            );
            $annotations[] = $ann;
            $row = [
                'anotasi_comment_id' => $ann['id'],
                'perbaikan' => $answer['text'],
                'halaman' => 'Hal. '.($answer['page'] ?? 2),
            ];
            if ($extra) {
                $row = $extra($row, $ann, $i);
            }
            $rows[] = $row;
        }

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $entry->id), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $rows,
        ], $this->versions($entry)))->assertOk();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry->id), $this->versions($entry))->assertOk();

        return [$entry->fresh(), $annotations, $rows];
    }

    private function requestRevisi(LogbookEntry $entry, User $actor, string $feedback, ?string $token = null): TestResponse
    {
        return $this->actingAs($actor)->postJson(route('logbook.request-revisi', $entry->id), [
            'feedback_dosen' => $feedback,
            'review_token' => $token ?? $this->freshToken($entry, $actor),
        ]);
    }

    private function cardByKind(array $payload, string $kind): array
    {
        $cards = collect($payload['review']['threads'])->where('kind', $kind)->values();
        $this->assertCount(1, $cards, 'Harus ada tepat satu kartu '.$kind);

        return $cards->first();
    }

    // ------------------------------------------------------------ K1 & K2: permintaan lama

    public function test_permintaan_lama_dua_jawaban_satu_poin_satu_kartu_satu_permintaan(): void
    {
        $parent = $this->makeLegacyParent('  Perbaiki pembahasan hasil pengujian.  ');
        [$r1, $anns] = $this->makeRevision($parent, [
            ['text' => 'Pembahasan sudah diperbaiki seluruhnya.', 'page' => 2, 'coords' => [0.1, 0.2, 0.3, 0.4]],
            ['text' => 'Ditambahkan juga tabel pendukung.', 'page' => 5, 'coords' => [0.5, 0.6, 0.7, 0.8]],
        ]);

        $proj = $this->project($r1, $this->dosen);
        $card = $this->cardByKind($proj, 'permintaan_lama');
        $this->assertSame('legacy-'.$parent->id, $card['key']);
        $this->assertCount(2, $card['answers']);
        $this->assertTrue($card['assessable']);
        $this->assertNull($card['point_id']);
        $this->assertSame((int) $anns[0]['id'], $card['target']['source_comment_id']);
        $this->assertSame('  Perbaiki pembahasan hasil pengujian.  ', $card['request']['text']);
        $this->assertSame(1, $proj['review']['thread_counts']['total']);
        $this->assertSame(1, $proj['review']['thread_counts']['perlu_ditinjau']);

        $pointsBefore = LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->count();
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $anns[1]['id'],
        ], $this->freshToken($r1, $this->dosen))->assertOk();

        $pointsAfterSecond = LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->where('origin_entry_id', $r1->id)->get();
        $this->assertCount(1, $pointsAfterSecond);
        $this->assertSame($pointsBefore + 1, LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->count());
        $point = $pointsAfterSecond->first();
        $this->assertSame((int) $anns[0]['id'], (int) $point->source_comment_id);
        $this->assertSame((int) $r1->id, (int) $point->origin_entry_id);
        $this->assertSame((int) $this->dosen->id, (int) $point->created_by);

        // Menilai lewat jawaban pertama tetap poin dan penilaian yang sama.
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Lengkapi pembahasan.',
            'source_comment_id' => $anns[0]['id'],
        ], $this->freshToken($r1, $this->dosen))->assertOk();

        $this->assertSame(1, LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->where('origin_entry_id', $r1->id)->count());
        $assessments = LogbookReviewAssessment::where('logbook_entry_id', $r1->id)->get();
        $this->assertCount(1, $assessments);
        $this->assertSame((int) $point->id, (int) $assessments[0]->point_id);
        $this->assertNull($assessments[0]->source_comment_id);
        $this->assertSame(LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN, $assessments[0]->decision);

        $after = $this->project($r1, $this->dosen);
        $cardAfter = $this->cardByKind($after, 'permintaan_lama');
        $this->assertSame('masuk_revisi', $cardAfter['status']);
        $this->assertSame((int) $point->id, $cardAfter['point_id']);
        $this->assertSame('Lengkapi pembahasan.', $cardAfter['own_assessment']['note']);

        $this->requestRevisi($r1, $this->dosen, 'Silakan lengkapi pembahasan sesuai catatan.')->assertOk();

        $requests = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->orderBy('id')->get();
        $this->assertCount(1, $requests);
        $req = $requests->first();
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $req->kind);
        $this->assertSame(LogbookReviewRequest::STATUS_ACTIVE, $req->status);
        $this->assertSame((int) $point->id, (int) $req->point_id);
        $this->assertSame('Perbaiki pembahasan hasil pengujian.', $req->text_snapshot);
        $this->assertSame('Lengkapi pembahasan.', $req->instruction);
        $this->assertSame(2, (int) $req->page_number);
        $this->assertEqualsWithDelta(0.1, (float) $req->location['x1'], 0.0001);
        $this->assertEqualsWithDelta(0.2, (float) $req->location['y1'], 0.0001);
        $this->assertSame((int) $r1->id, (int) $req->source_entry_id);
        $this->assertSame((int) $r1->file_version, (int) $req->source_file_version);
        $this->assertSame($r1->lampiran_path, $req->source_file_path);
        $this->assertNull($req->source_comment_id);
        $this->assertSame($this->dosen->name, $req->source_author_name);

        $projected = $this->project($r1, $this->dosen);
        $requestPayload = collect($projected['points'])->flatMap(fn ($p) => $p['requests'])->firstWhere('id', (int) $req->id);
        $this->assertNotNull($requestPayload);
        $this->assertTrue($requestPayload['source_link_valid']);
        $this->assertFalse($requestPayload['is_general']);
    }

    public function test_permintaan_lama_tanpa_anotasi_sah_tetap_tampil_dan_pesan_umum_jalan(): void
    {
        $parent = $this->makeLegacyParent('Perbaiki seluruh pembahasan hasil pengujian.');
        [$r1, $anns] = $this->makeRevision($parent, [
            ['text' => 'Pembahasan sudah diperbaiki.', 'page' => 2],
        ]);

        $fresh = $r1->fresh();
        $fresh->update(['riwayat_perbaikan' => [[
            'row_id' => 'legacy-tanpa-tanda',
            'perbaikan' => 'Jawaban lama tanpa tanda PDF.',
            'halaman' => 'Hal. 2',
        ]]]);

        $proj = $this->project($fresh, $this->dosen);
        $card = $this->cardByKind($proj, 'permintaan_lama');
        $this->assertCount(1, $card['answers']);
        $this->assertSame('Jawaban lama tanpa tanda PDF.', $card['answers'][0]['text']);
        $this->assertFalse($card['assessable']);
        $this->assertNull($card['target']);
        $this->assertNull($card['point_id']);
        $this->assertSame('perlu_ditinjau', $card['status']);
        $this->assertSame(1, $proj['review']['thread_counts']['total']);
        $this->assertSame(0, $proj['review']['thread_counts']['perlu_ditinjau']);

        $pointsBefore = LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->count();
        $assessmentsBefore = LogbookReviewAssessment::count();
        $res = $this->assess($fresh, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Coba nilai.',
            'source_comment_id' => $anns[0]['id'],
        ], $this->freshToken($fresh, $this->dosen));
        $res->assertStatus(422)->assertJsonValidationErrors('source_comment_id');
        $this->assertSame(LogbookEntry::INVALID_SOURCE_MESSAGE, $res->json('errors.source_comment_id.0'));
        $this->assertSame($pointsBefore, LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->count());
        $this->assertSame($assessmentsBefore, LogbookReviewAssessment::count());

        $this->requestRevisi($fresh, $this->dosen, 'Silakan perbaiki pembahasan secara umum.')->assertOk();
        $requests = LogbookReviewRequest::where('logbook_entry_id', $fresh->id)->get();
        $this->assertCount(1, $requests);
        $this->assertSame(LogbookReviewRequest::KIND_PERBAIKAN, $requests[0]->kind);
        $this->assertNull($requests[0]->source_comment_id);
        $this->assertSame('Silakan perbaiki pembahasan secara umum.', $requests[0]->text_snapshot);
    }

    // ------------------------------------------------------------ K1/K3/K4: catatan mahasiswa

    public function test_catatan_mahasiswa_selesai_urungkan_balas(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Catatan', [
            ['text' => 'Catatan mahasiswa untuk dinilai.', 'page' => 4, 'coords' => [0.11, 0.22, 0.33, 0.44]],
        ]);
        $row = $entry->riwayat_perbaikan[0];
        $annId = (int) $row['anotasi_comment_id'];
        $rowId = (string) ($row['row_id'] ?? '');

        $before = $this->project($entry, $this->dosen);
        $this->assertArrayHasKey('threads', $before['review']);
        $this->assertArrayHasKey('thread_counts', $before['review']);
        $card = $this->cardByKind($before, 'catatan_mahasiswa');
        $this->assertSame('note-'.$rowId, $card['key']);
        $this->assertNull($card['request']);
        $this->assertTrue($card['assessable']);
        $this->assertSame(['source_comment_id' => $annId], $card['target']);
        $this->assertNull($card['point_id']);
        $this->assertSame('perlu_ditinjau', $card['status']);
        $this->assertNull($card['own_assessment']);
        $this->assertNull($card['other_decision']);
        $answer = $card['answers'][0];
        $this->assertSame('Catatan mahasiswa untuk dinilai.', $answer['text']);
        $this->assertSame($this->mhs->name, $answer['author_name']);
        $this->assertSame($annId, $answer['annotation_id']);
        $this->assertSame(4, $answer['page_number']);
        $this->assertEqualsWithDelta(0.11, $answer['location']['x1'], 0.0001);
        $this->assertNull($answer['claim']);
        $this->assertNull($answer['dosen_text']);
        $this->assertSame([], $card['history']);

        $token = $before['entry']['review_token'];
        $versionBefore = (int) $before['entry']['review_state_version'];
        $res = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $annId,
        ], $token)->assertOk()->json();
        $this->assertTrue($res['ok']);
        $this->assertNull($res['assessment']['source_comment_id']);
        $this->assertGreaterThan($versionBefore, (int) $res['review_state_version']);

        $point = LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->where('source_comment_id', $annId)->firstOrFail();
        $this->assertSame((int) $entry->id, (int) $point->origin_entry_id);
        $this->assertSame((int) $this->dosen->id, (int) $point->created_by);
        $assessment = LogbookReviewAssessment::where('logbook_entry_id', $entry->id)->firstOrFail();
        $this->assertSame((int) $point->id, (int) $assessment->point_id);
        $this->assertNull($assessment->source_comment_id);

        $assessed = $this->project($entry, $this->dosen);
        $cardAfter = $this->cardByKind($assessed, 'catatan_mahasiswa');
        $this->assertSame('selesai', $cardAfter['status']);
        $this->assertSame((int) $point->id, $cardAfter['point_id']);
        $this->assertSame('terima', $cardAfter['own_assessment']['decision']);
        $this->assertSame(1, $assessed['review']['thread_counts']['selesai']);
        $this->assertSame(0, $assessed['review']['thread_counts']['perlu_ditinjau']);

        // Poin berjangkar mahasiswa tanpa permintaan tidak muncul sebagai item terpisah.
        $this->assertCount(1, $assessed['points']);
        $item = $assessed['points'][0];
        $this->assertSame('catatan', $item['origin']);
        $this->assertFalse($item['legacy']);
        $this->assertSame((int) $point->id, $item['point_id']);
        $this->assertSame('accepted', $item['verification']);
        $this->assertSame('terima', $item['own_assessment']['decision']);
        $this->assertNull($item['source_comment_id']);

        // Urungkan: penilaian hilang, item kembali seperti semula.
        $undo = $this->destroyAssessment($entry, $this->dosen, [
            'point_id' => (int) $point->id,
            'review_token' => $res['review_token'],
        ])->assertOk()->json();
        $this->assertTrue($undo['ok']);
        $this->assertNull($undo['assessment']);
        $this->assertSame((int) $point->id, $undo['point_id']);
        $this->assertNull(LogbookReviewAssessment::find($assessment->id));
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $entry->id)->count());

        $undone = $this->project($entry, $this->dosen);
        $cardUndone = $this->cardByKind($undone, 'catatan_mahasiswa');
        $this->assertSame('perlu_ditinjau', $cardUndone['status']);
        $this->assertNull($cardUndone['own_assessment']);
        $this->assertSame(1, $undone['review']['thread_counts']['perlu_ditinjau']);
        $this->assertSame('pending', $undone['points'][0]['verification']);
        $this->assertTrue($undone['points'][0]['legacy']);
        $this->assertNull($undone['points'][0]['point_id']);

        // Setelah poin ada, menilai lagi lewat point_id saja bekerja.
        $balas = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Mohon lengkapi catatan.',
            'point_id' => (int) $point->id,
        ], $undo['review_token'])->assertOk()->json();
        $this->assertSame((int) $point->id, (int) $balas['assessment']['point_id']);
        $this->assertSame('perlu_perbaikan', $balas['assessment']['decision']);
        $afterBalas = $this->project($entry, $this->dosen);
        $this->assertSame('masuk_revisi', $this->cardByKind($afterBalas, 'catatan_mahasiswa')['status']);
        $this->assertSame('blocked', $afterBalas['points'][0]['verification']);
        $this->assertFalse($afterBalas['points'][0]['legacy']);
    }

    public function test_sumber_anotasi_tidak_sah_ditolak_422_tanpa_record(): void
    {
        $target = $this->makeSubmittedLogbook('Topik Target', [
            ['text' => 'Catatan target.', 'page' => 4],
        ]);
        $targetAnn = (int) $target->riwayat_perbaikan[0]['anotasi_comment_id'];
        $pointCount = fn () => LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->count();
        $assessmentCount = fn () => LogbookReviewAssessment::where('logbook_entry_id', $target->id)->count();
        $pointsBefore = $pointCount();
        $assessmentsBefore = $assessmentCount();

        // 1. Anotasi dari entri lain.
        $otherEntry = $this->makeSubmittedLogbook('Topik Lain', [
            ['text' => 'Catatan entri lain.', 'page' => 4],
        ]);
        $otherAnn = (int) $otherEntry->riwayat_perbaikan[0]['anotasi_comment_id'];
        $res = $this->assess($target, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $otherAnn,
        ], $this->freshToken($target, $this->dosen));
        $res->assertStatus(422)->assertJsonValidationErrors('source_comment_id');
        $this->assertSame(LogbookEntry::INVALID_SOURCE_MESSAGE, $res->json('errors.source_comment_id.0'));
        $this->assertSame($pointsBefore, $pointCount());
        $this->assertSame($assessmentsBefore, $assessmentCount());

        // 2. Anotasi dari program lain.
        $mhs2 = $this->makeUser('Mhs Program Lain', 'mahasiswa', ['nim' => 'LAIN'.substr(md5(uniqid()), 0, 8)]);
        $ta2 = MahasiswaTa::create([
            'user_id' => $mhs2->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul Program Lain',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
        $res2 = $this->actingAs($mhs2)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik Program Lain',
            'progres_kendala' => 'Ringkasan.',
            'lampiran' => $this->pdf(),
        ])->assertCreated();
        $entry2 = LogbookEntry::findOrFail($res2->json('entry_id'));
        $ann2 = $this->annotate($entry2, $mhs2, 'Catatan program lain.', 2);
        $res = $this->assess($target, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $ann2['id'],
        ], $this->freshToken($target, $this->dosen));
        $res->assertStatus(422)->assertJsonValidationErrors('source_comment_id');
        $this->assertSame(LogbookEntry::INVALID_SOURCE_MESSAGE, $res->json('errors.source_comment_id.0'));
        $this->assertSame($pointsBefore, $pointCount());
        $this->assertSame($assessmentsBefore, $assessmentCount());

        // 3. Anotasi versi berkas lama.
        $oldVersionEntry = $this->makeSubmittedLogbook('Topik Versi Lama', [
            ['text' => 'Catatan versi lama.', 'page' => 4],
        ]);
        $oldAnn = (int) $oldVersionEntry->riwayat_perbaikan[0]['anotasi_comment_id'];
        $oldVersionEntry->update(['file_version' => 2]);
        $res = $this->assess($oldVersionEntry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $oldAnn,
        ], $this->freshToken($oldVersionEntry, $this->dosen));
        $res->assertStatus(422)->assertJsonValidationErrors('source_comment_id');
        $this->assertSame(LogbookEntry::INVALID_SOURCE_MESSAGE, $res->json('errors.source_comment_id.0'));
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $oldVersionEntry->id)->count());

        // 4. Baris yang sudah terikat permintaan.
        $parent = $this->makeSubmittedLogbook('Topik Induk Terikat', [
            ['text' => 'Catatan induk.', 'page' => 4],
        ]);
        $this->requestRevisi($parent, $this->dosen, 'Silakan lakukan perbaikan pada bagian metode.')->assertOk();
        $request = LogbookReviewRequest::where('logbook_entry_id', $parent->id)->firstOrFail();
        [$revision, $revAnns] = $this->makeRevision($parent, [
            ['text' => 'Jawaban terikat permintaan.', 'page' => 2],
        ], function (array $row) use ($request) {
            $row['point_id'] = (int) $request->point_id;
            $row['review_request_id'] = (int) $request->id;

            return $row;
        });
        $res = $this->assess($revision, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $revAnns[0]['id'],
        ], $this->freshToken($revision, $this->dosen));
        $res->assertStatus(422)->assertJsonValidationErrors('source_comment_id');
        $this->assertSame(LogbookEntry::INVALID_SOURCE_MESSAGE, $res->json('errors.source_comment_id.0'));
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $revision->id)->count());
        $this->assertSame(0, LogbookReviewPoint::where('source_comment_id', $revAnns[0]['id'])->count());
        $this->assertNotNull($targetAnn);

        // Sumber dosen tetap jalan seperti sebelumnya.
        $dosenComment = $this->annotate($target, $this->dosen, 'Perbaiki bagian ini.', 5);
        $this->assess($target, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $dosenComment['id'],
        ], $this->freshToken($target, $this->dosen))->assertOk();
    }

    public function test_point_id_atau_review_request_id_bukan_jangkar_ditolak_poin_invalid(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Mismatch Jangkar', [
            ['text' => 'Catatan satu mismatch.', 'page' => 2],
            ['text' => 'Catatan dua mismatch.', 'page' => 5],
        ]);
        $annIds = collect($entry->riwayat_perbaikan)->pluck('anotasi_comment_id')->map(fn ($v) => (int) $v)->values();
        $this->assertCount(2, $annIds);

        $created = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $annIds[1],
        ], $this->freshToken($entry, $this->dosen))->assertOk()->json();
        $pointOther = (int) $created['assessment']['point_id'];

        $pointsBefore = LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->count();
        $assessmentsBefore = LogbookReviewAssessment::where('logbook_entry_id', $entry->id)->count();
        $res = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $annIds[0],
            'point_id' => $pointOther,
        ], $this->freshToken($entry, $this->dosen));
        $res->assertStatus(422)->assertJsonValidationErrors('point_id');
        $this->assertSame(\App\Services\Logbook\ReviewRoundService::POINT_INVALID_MESSAGE, $res->json('errors.point_id.0'));
        $this->assertSame($pointsBefore, LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->count());
        $this->assertSame($assessmentsBefore, LogbookReviewAssessment::where('logbook_entry_id', $entry->id)->count());
        $this->assertSame(0, LogbookReviewPoint::where('source_comment_id', $annIds[0])->count());

        $parent = $this->makeSubmittedLogbook('Topik Mismatch Request', [
            ['text' => 'Catatan induk mismatch.', 'page' => 2],
        ]);
        $this->requestRevisi($parent, $this->dosen, 'Silakan perbaiki bagian metode penelitian.')->assertOk();
        $request = LogbookReviewRequest::where('logbook_entry_id', $parent->id)->firstOrFail();
        [$revision, $revAnns] = $this->makeRevision($parent, [
            ['text' => 'Jawaban terikat request.', 'page' => 2],
            ['text' => 'Catatan lepas revisi.', 'page' => 4],
        ], function (array $row, array $ann, int $i) use ($request) {
            if ($i === 0) {
                $row['point_id'] = (int) $request->point_id;
                $row['review_request_id'] = (int) $request->id;
            }

            return $row;
        });

        $res2 = $this->assess($revision, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $revAnns[1]['id'],
            'review_request_id' => $request->id,
        ], $this->freshToken($revision, $this->dosen));
        $res2->assertStatus(422)->assertJsonValidationErrors('review_request_id');
        $this->assertSame(\App\Services\Logbook\ReviewRoundService::POINT_INVALID_MESSAGE, $res2->json('errors.review_request_id.0'));
        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $revision->id)->count());
        $this->assertSame(0, LogbookReviewPoint::where('source_comment_id', $revAnns[1]['id'])->count());
    }

    // ------------------------------------------------------------ K3: urungkan & keamanan

    public function test_dua_reviewer_urungkan_milik_sendiri_dan_teks_tidak_bocor(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Dua Reviewer', [
            ['text' => 'Catatan untuk dua reviewer.', 'page' => 4],
        ]);
        $annId = (int) $entry->riwayat_perbaikan[0]['anotasi_comment_id'];

        $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Catatan rahasia dosen satu.',
            'source_comment_id' => $annId,
        ], $this->freshToken($entry, $this->dosen))->assertOk();
        $this->assess($entry, $this->dosen2, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'note' => 'Catatan rahasia dosen dua.',
            'source_comment_id' => $annId,
        ], $this->freshToken($entry, $this->dosen2))->assertOk();

        $point = LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->where('source_comment_id', $annId)->firstOrFail();
        $p1 = $this->project($entry, $this->dosen);
        $p2 = $this->project($entry, $this->dosen2);
        $c1 = $this->cardByKind($p1, 'catatan_mahasiswa');
        $c2 = $this->cardByKind($p2, 'catatan_mahasiswa');
        $this->assertSame('masuk_revisi', $c1['status']);
        $this->assertSame('perlu_perbaikan', $c1['own_assessment']['decision']);
        $this->assertSame('Catatan rahasia dosen satu.', $c1['own_assessment']['note']);
        $this->assertSame('terima', $c1['other_decision']);
        $this->assertSame('selesai', $c2['status']);
        $this->assertSame('terima', $c2['own_assessment']['decision']);
        $this->assertSame('Catatan rahasia dosen dua.', $c2['own_assessment']['note']);
        $this->assertSame('perlu_perbaikan', $c2['other_decision']);
        $this->assertStringNotContainsString('Catatan rahasia dosen dua.', json_encode($p1));
        $this->assertStringNotContainsString('Catatan rahasia dosen satu.', json_encode($p2));

        $undo = $this->destroyAssessment($entry, $this->dosen, [
            'point_id' => (int) $point->id,
            'review_token' => $p1['entry']['review_token'],
        ])->assertOk()->json();
        $this->assertTrue($undo['ok']);
        $this->assertNull(LogbookReviewAssessment::where('logbook_entry_id', $entry->id)
            ->where('reviewer_id', $this->dosen->id)->first());
        $this->assertNotNull(LogbookReviewAssessment::where('logbook_entry_id', $entry->id)
            ->where('reviewer_id', $this->dosen2->id)->first());

        $after1 = $this->project($entry, $this->dosen);
        $cAfter = $this->cardByKind($after1, 'catatan_mahasiswa');
        $this->assertSame('perlu_ditinjau', $cAfter['status']);
        $this->assertNull($cAfter['own_assessment']);
        $this->assertSame('terima', $cAfter['other_decision']);
        $this->assertStringNotContainsString('Catatan rahasia dosen dua.', json_encode($after1));

        $after2 = $this->project($entry, $this->dosen2);
        $this->assertSame('selesai', $this->cardByKind($after2, 'catatan_mahasiswa')['status']);
    }

    public function test_perlu_perbaikan_catatan_memblokir_setujui_sampai_diurungkan(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Blokir Catatan', [
            ['text' => 'Catatan yang akan memblokir.', 'page' => 4],
        ]);
        $annId = (int) $entry->riwayat_perbaikan[0]['anotasi_comment_id'];

        $assessed = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Masih perlu diperbaiki.',
            'source_comment_id' => $annId,
        ], $this->freshToken($entry, $this->dosen))->assertOk()->json();
        $pointId = (int) $assessed['assessment']['point_id'];

        $blocked = $this->project($entry, $this->dosen);
        $this->assertTrue($blocked['review']['approval_blocked']);
        $this->assertFalse($blocked['review']['can_approve']);
        $this->assertSame(1, $blocked['review']['blocked']);
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $entry->id), [
            'feedback_dosen' => 'Coba setujui.',
            'review_token' => $blocked['entry']['review_token'],
        ])->assertStatus(409)->assertJsonPath('blocked', true);
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $entry->fresh()->status);

        $undo = $this->destroyAssessment($entry, $this->dosen, [
            'point_id' => $pointId,
            'review_token' => $assessed['review_token'],
        ])->assertOk()->json();

        $after = $this->project($entry, $this->dosen);
        $this->assertSame(0, $after['review']['blocked']);
        $this->assertTrue($after['review']['can_approve']);
        $this->assertFalse($after['review']['approval_blocked']);
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $entry->id), [
            'feedback_dosen' => 'Disetujui setelah diurungkan.',
            'review_token' => $after['entry']['review_token'],
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $entry->fresh()->status);
        $this->assertNotNull($undo);
    }

    public function test_selesai_semua_kartu_setujui_tanpa_konfirmasi(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Semua Selesai', [
            ['text' => 'Catatan pertama.', 'page' => 3],
            ['text' => 'Catatan kedua.', 'page' => 5],
        ]);
        $annIds = collect($entry->riwayat_perbaikan)->pluck('anotasi_comment_id')->map(fn ($v) => (int) $v)->all();
        $this->assertCount(2, $annIds);

        foreach ($annIds as $annId) {
            $this->assess($entry, $this->dosen, [
                'decision' => LogbookReviewAssessment::DECISION_TERIMA,
                'source_comment_id' => $annId,
            ], $this->freshToken($entry, $this->dosen))->assertOk();
        }

        $proj = $this->project($entry, $this->dosen);
        $this->assertSame(2, $proj['review']['thread_counts']['selesai']);
        $this->assertSame(2, $proj['review']['accepted']);
        $this->assertSame(0, $proj['review']['pending']);
        $this->assertSame(0, $proj['review']['blocked']);
        $this->assertTrue($proj['review']['can_approve']);
        $this->assertFalse($proj['review']['requires_confirmation']);

        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $entry->id), [
            'feedback_dosen' => 'Disetujui.',
            'review_token' => $proj['entry']['review_token'],
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $entry->fresh()->status);
    }

    public function test_token_basi_post_dan_delete_409_tanpa_perubahan(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Token Basi', [
            ['text' => 'Catatan token basi.', 'page' => 4],
        ]);
        $annId = (int) $entry->riwayat_perbaikan[0]['anotasi_comment_id'];
        $tokenAwal = $this->freshToken($entry, $this->dosen);

        $first = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $annId,
        ], $tokenAwal)->assertOk()->json();
        $pointId = (int) $first['assessment']['point_id'];
        $version = (int) $first['review_state_version'];

        // Token lama (sebelum penilaian) ditolak untuk POST berikutnya.
        $conflictPost = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Tidak boleh tersimpan.',
            'point_id' => $pointId,
        ], $tokenAwal);
        $conflictPost->assertStatus(409)->assertJsonPath('conflict', true);
        $this->assertSame(LogbookReviewAssessment::DECISION_TERIMA, LogbookReviewAssessment::where('logbook_entry_id', $entry->id)->firstOrFail()->decision);

        // Token lama juga ditolak untuk DELETE.
        $conflictDelete = $this->destroyAssessment($entry, $this->dosen, [
            'point_id' => $pointId,
            'review_token' => $tokenAwal,
        ]);
        $conflictDelete->assertStatus(409)->assertJsonPath('conflict', true);
        $this->assertSame(1, LogbookReviewAssessment::where('logbook_entry_id', $entry->id)->count());
        $this->assertSame($version, (int) $entry->fresh()->review_state_version);
        $this->assertSame($first['review_token'], $conflictDelete->json('review_token'));
    }

    public function test_mahasiswa_dan_dosen_luar_delete_403_walau_body_tidak_valid(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Forbidden Delete', [
            ['text' => 'Catatan delete terlarang.', 'page' => 4],
        ]);
        $annId = (int) $entry->riwayat_perbaikan[0]['anotasi_comment_id'];
        $assessed = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $annId,
        ], $this->freshToken($entry, $this->dosen))->assertOk()->json();
        $pointId = (int) $assessed['assessment']['point_id'];

        $this->destroyAssessment($entry, $this->mhs, [])->assertForbidden();
        $this->destroyAssessment($entry, $this->mhs, ['point_id' => 0])->assertForbidden();
        $this->destroyAssessment($entry, $this->dosenLuar, [])->assertForbidden();
        $this->destroyAssessment($entry, $this->dosenLuar, [
            'point_id' => $pointId,
            'review_token' => $assessed['review_token'],
        ])->assertForbidden();

        $this->assertSame(1, LogbookReviewAssessment::where('logbook_entry_id', $entry->id)->count());
    }

    public function test_destroy_hanya_milik_reviewer_pada_entri_siklus_poin_dan_url_config(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Scope Destroy', [
            ['text' => 'Catatan pertama scope.', 'page' => 2],
            ['text' => 'Catatan kedua scope.', 'page' => 5],
        ]);
        $anns = collect($entry->riwayat_perbaikan)->pluck('anotasi_comment_id')->map(fn ($v) => (int) $v)->values();
        $this->assertCount(2, $anns);

        $res1 = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $anns[0],
        ], $this->freshToken($entry, $this->dosen))->assertOk()->json();
        $point1 = (int) $res1['assessment']['point_id'];
        $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $anns[1],
        ], $this->freshToken($entry, $this->dosen))->assertOk();
        $point2 = (int) LogbookReviewPoint::where('source_comment_id', $anns[1])->value('id');
        $this->assess($entry, $this->dosen2, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $anns[0],
        ], $this->freshToken($entry, $this->dosen2))->assertOk();
        // Penilaian putaran lain reviewer yang sama tidak boleh ikut terhapus.
        $otherCycle = LogbookReviewAssessment::create([
            'logbook_entry_id' => $entry->id,
            'cycle' => 2,
            'point_id' => $point1,
            'reviewer_id' => $this->dosen->id,
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Putaran lain.',
        ]);

        $before = $this->project($entry, $this->dosen);
        $versionBefore = (int) $before['entry']['review_state_version'];
        $undo = $this->destroyAssessment($entry, $this->dosen, [
            'point_id' => $point1,
            'review_token' => $before['entry']['review_token'],
        ])->assertOk()->json();
        $this->assertSame([
            'ok', 'entry_id', 'assessment', 'point_id', 'review_token', 'review_state_version',
        ], array_keys($undo));
        $this->assertTrue($undo['ok']);
        $this->assertSame((int) $entry->id, (int) $undo['entry_id']);
        $this->assertNull($undo['assessment']);
        $this->assertSame($point1, (int) $undo['point_id']);
        $this->assertSame($versionBefore + 1, (int) $undo['review_state_version']);
        $this->assertSame($this->freshToken($entry, $this->dosen), $undo['review_token']);

        $this->assertSame(0, LogbookReviewAssessment::where('logbook_entry_id', $entry->id)
            ->where('cycle', 1)->where('point_id', $point1)->where('reviewer_id', $this->dosen->id)->count());
        $this->assertSame(1, LogbookReviewAssessment::where('logbook_entry_id', $entry->id)
            ->where('cycle', 1)->where('point_id', $point1)->where('reviewer_id', $this->dosen2->id)->count());
        $this->assertSame(1, LogbookReviewAssessment::where('logbook_entry_id', $entry->id)
            ->where('cycle', 1)->where('point_id', $point2)->where('reviewer_id', $this->dosen->id)->count());
        $this->assertSame(1, LogbookReviewAssessment::whereKey($otherCycle->id)->count());
        $this->assertNotNull(LogbookReviewPoint::find($point1));

        // Tidak ada yang dihapus: 200, versi tetap.
        $versionNow = (int) $entry->fresh()->review_state_version;
        $tokenNow = $undo['review_token'];
        $again = $this->destroyAssessment($entry, $this->dosen, [
            'point_id' => $point1,
            'review_token' => $tokenNow,
        ])->assertOk()->json();
        $this->assertTrue($again['ok']);
        $this->assertNull($again['assessment']);
        $this->assertSame($versionNow, (int) $again['review_state_version']);
        $this->assertSame($tokenNow, $again['review_token']);

        // URL baru tersedia di config ruang kerja dosen.
        $config = app(ReviewWorkspacePresenter::class)->config($entry->fresh(), $this->dosen);
        $this->assertSame(route('logbook.review-assessments.destroy', $entry->id), $config['urls']['assessmentsDestroy']);
    }

    // ------------------------------------------------------------ K2: siklus penuh & history

    public function test_siklus_penuh_catatan_mahasiswa_k2_history_dan_lokasi(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Siklus Catatan', [
            ['text' => 'Catatan mahasiswa asli.', 'page' => 4, 'coords' => [0.12, 0.23, 0.34, 0.45]],
        ]);
        $annId = (int) $entry->riwayat_perbaikan[0]['anotasi_comment_id'];

        $assessed = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => '  Tambahkan penjelasan metode.  ',
            'source_comment_id' => $annId,
        ], $this->freshToken($entry, $this->dosen))->assertOk()->json();
        $pointId = (int) $assessed['assessment']['point_id'];

        $this->requestRevisi($entry, $this->dosen, 'Silakan lengkapi sesuai catatan pada dokumen.')->assertOk();
        $request = LogbookReviewRequest::where('logbook_entry_id', $entry->id)->firstOrFail();
        $this->assertSame('Tambahkan penjelasan metode.', $request->text_snapshot);
        $this->assertNull($request->instruction);
        $this->assertSame(4, (int) $request->page_number);
        $this->assertEqualsWithDelta(0.12, (float) $request->location['x1'], 0.0001);
        $this->assertSame((int) $entry->id, (int) $request->source_entry_id);
        $this->assertSame((int) $entry->file_version, (int) $request->source_file_version);
        $this->assertSame($entry->lampiran_path, $request->source_file_path);
        $this->assertNull($request->source_comment_id);
        $this->assertSame($this->dosen->name, $request->source_author_name);

        [$r1, $anns] = $this->makeRevision($entry, [
            ['text' => 'Metode sudah dijelaskan.', 'page' => 6],
        ], function (array $row) use ($request) {
            $row['point_id'] = (int) $request->point_id;
            $row['review_request_id'] = (int) $request->id;

            return $row;
        });

        $student = $this->project($r1, $this->mhs);
        $studentReq = collect($student['points'])->flatMap(fn ($p) => $p['requests'])->firstWhere('id', (int) $request->id);
        $this->assertNotNull($studentReq);
        $this->assertNull($studentReq['source_comment_id']);
        $this->assertTrue($studentReq['source_link_valid']);
        $this->assertTrue($studentReq['location_available']);
        $this->assertSame(4, (int) $studentReq['page_number']);
        $this->assertEqualsWithDelta(0.12, (float) $studentReq['location']['x1'], 0.0001);
        $studentPoint = collect($student['points'])->firstWhere('point_id', $pointId);
        $this->assertNotNull($studentPoint);
        $this->assertNull($studentPoint['source_comment_id']);

        $proj = $this->project($r1, $this->dosen);
        $card = $this->cardByKind($proj, 'permintaan');
        $this->assertSame('request-'.$request->id, $card['key']);
        $this->assertSame(['review_request_id' => (int) $request->id], $card['target']);
        $this->assertFalse($card['is_general']);
        $this->assertCount(1, $card['answers']);
        $this->assertSame('Metode sudah dijelaskan.', $card['answers'][0]['text']);
        $this->assertNotEmpty($card['history']);
        $this->assertSame('mahasiswa', $card['history'][0]['role']);
        $this->assertSame('Catatan mahasiswa asli.', $card['history'][0]['text']);
        $this->assertSame((int) $entry->id, (int) $card['history'][0]['entry_id']);

        $next = $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'review_request_id' => $request->id,
        ], $this->freshToken($r1, $this->dosen))->assertOk()->json();
        $this->assertSame($pointId, (int) $next['assessment']['point_id'] ?? $pointId);
        $after = $this->project($r1, $this->dosen);
        $cardAfter = $this->cardByKind($after, 'permintaan');
        $this->assertSame('selesai', $cardAfter['status']);
        $this->assertSame('terima', $cardAfter['own_assessment']['decision']);
        $this->assertSame(1, LogbookReviewRequest::where('logbook_entry_id', $entry->id)->count());
    }

    public function test_siklus_penuh_permintaan_lama_k2_history_dan_lokasi(): void
    {
        $parent = $this->makeLegacyParent('  Perbaiki pembahasan hasil pengujian.  ');
        [$r1, $anns] = $this->makeRevision($parent, [
            ['text' => 'Pembahasan sudah diperbaiki.', 'page' => 2, 'coords' => [0.21, 0.32, 0.43, 0.54]],
        ]);

        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => '  Tambahkan kesimpulan.  ',
            'source_comment_id' => $anns[0]['id'],
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        $point = LogbookReviewPoint::where('mahasiswa_ta_id', $this->ta->id)->where('source_comment_id', $anns[0]['id'])->firstOrFail();

        $this->requestRevisi($r1, $this->dosen, 'Silakan perbaiki sesuai catatan pada dokumen.')->assertOk();
        $request = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->firstOrFail();
        $this->assertSame('Perbaiki pembahasan hasil pengujian.', $request->text_snapshot);
        $this->assertSame('Tambahkan kesimpulan.', $request->instruction);
        $this->assertSame(2, (int) $request->page_number);
        $this->assertEqualsWithDelta(0.21, (float) $request->location['x1'], 0.0001);
        $this->assertSame((int) $r1->id, (int) $request->source_entry_id);
        $this->assertSame((int) $r1->file_version, (int) $request->source_file_version);
        $this->assertSame($r1->lampiran_path, $request->source_file_path);
        $this->assertNull($request->source_comment_id);
        $this->assertSame($this->dosen->name, $request->source_author_name);
        $this->assertSame((int) $point->id, (int) $request->point_id);

        [$r2] = $this->makeRevision($r1, [
            ['text' => 'Kesimpulan sudah ditambahkan.', 'page' => 5],
        ], function (array $row) use ($request) {
            $row['point_id'] = (int) $request->point_id;
            $row['review_request_id'] = (int) $request->id;

            return $row;
        });

        $student = $this->project($r2, $this->mhs);
        $studentReq = collect($student['points'])->flatMap(fn ($p) => $p['requests'])->firstWhere('id', (int) $request->id);
        $this->assertNotNull($studentReq);
        $this->assertNull($studentReq['source_comment_id']);
        $this->assertTrue($studentReq['source_link_valid']);
        $this->assertTrue($studentReq['location_available']);
        $this->assertSame(2, (int) $studentReq['page_number']);
        $this->assertEqualsWithDelta(0.21, (float) $studentReq['location']['x1'], 0.0001);
        $studentPoint = collect($student['points'])->firstWhere('point_id', (int) $point->id);
        $this->assertNotNull($studentPoint);
        $this->assertNull($studentPoint['source_comment_id']);

        $proj = $this->project($r2, $this->dosen);
        $card = $this->cardByKind($proj, 'permintaan');
        $this->assertSame(['review_request_id' => (int) $request->id], $card['target']);
        $this->assertFalse($card['is_general']);
        $this->assertCount(1, $card['answers']);
        $this->assertSame('Kesimpulan sudah ditambahkan.', $card['answers'][0]['text']);
        $this->assertNotEmpty($card['history']);
        $this->assertSame('mahasiswa', $card['history'][0]['role']);
        $this->assertSame('Pembahasan sudah diperbaiki.', $card['history'][0]['text']);
        $this->assertSame((int) $r1->id, (int) $card['history'][0]['entry_id']);

        $this->assess($r2, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'review_request_id' => $request->id,
        ], $this->freshToken($r2, $this->dosen))->assertOk();
        $after = $this->project($r2, $this->dosen);
        $this->assertSame('selesai', $this->cardByKind($after, 'permintaan')['status']);
        $this->assertSame(1, LogbookReviewRequest::where('logbook_entry_id', $r1->id)->count());
        $this->assertSame(0, LogbookReviewRequest::where('logbook_entry_id', $r2->id)->count());
    }

    // ------------------------------------------------------------ K4: privasi proyeksi mahasiswa

    public function test_proyeksi_mahasiswa_identik_sebelum_sesudah_penilaian(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Privasi Mahasiswa', [
            ['text' => 'Catatan mahasiswa privat.', 'page' => 4],
        ]);
        $annId = (int) $entry->riwayat_perbaikan[0]['anotasi_comment_id'];
        $baseline = $this->project($entry, $this->mhs);
        $this->assertArrayNotHasKey('review', $baseline);

        $first = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Catatan privat dosen.',
            'source_comment_id' => $annId,
        ], $this->freshToken($entry, $this->dosen))->assertOk()->json();
        $pointId = (int) $first['assessment']['point_id'];
        $afterAssess = $this->project($entry, $this->mhs);
        $this->assertSame($baseline['points'], $afterAssess['points']);
        $this->assertSame($baseline['summary'], $afterAssess['summary']);
        $this->assertStringNotContainsString('Catatan privat dosen.', json_encode($afterAssess));
        $this->assertStringNotContainsString('catatan_mahasiswa', json_encode($afterAssess));

        $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_CATATAN,
            'note' => 'Diubah menjadi catatan.',
            'point_id' => $pointId,
        ], $first['review_token'])->assertOk();
        $afterChange = $this->project($entry, $this->mhs);
        $this->assertSame($baseline['points'], $afterChange['points']);
        $this->assertSame($baseline['summary'], $afterChange['summary']);

        $tokenNow = $this->freshToken($entry, $this->dosen);
        $this->destroyAssessment($entry, $this->dosen, [
            'point_id' => $pointId,
            'review_token' => $tokenNow,
        ])->assertOk();
        $afterUndo = $this->project($entry, $this->mhs);
        $this->assertSame($baseline['points'], $afterUndo['points']);
        $this->assertSame($baseline['summary'], $afterUndo['summary']);

        // Permintaan lama: titik proyeksi mahasiswa tetap identik juga.
        $parent = $this->makeLegacyParent('Perbaiki pembahasan lama.');
        [$r1, $anns] = $this->makeRevision($parent, [
            ['text' => 'Jawaban pertama lama.', 'page' => 2],
            ['text' => 'Jawaban kedua lama.', 'page' => 3],
        ]);
        $legacyBaseline = $this->project($r1, $this->mhs);
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Catatan privat permintaan lama.',
            'source_comment_id' => $anns[1]['id'],
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        $legacyAfter = $this->project($r1, $this->mhs);
        $this->assertSame($legacyBaseline['points'], $legacyAfter['points']);
        $this->assertSame($legacyBaseline['summary'], $legacyAfter['summary']);
        $this->assertStringNotContainsString('Catatan privat permintaan lama.', json_encode($legacyAfter));
    }

    // ------------------------------------------------------------ K5: daftar kartu & hitungan

    public function test_logbook_tanpa_baris_threads_kosong_dan_hitungan_nol(): void
    {
        $sesi = (int) LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->max('sesi_ke') + 1;
        $entry = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $sesi,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Tanpa baris',
            'progres_kendala' => 'Progres.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now()->subMinutes(5),
            'lampiran_path' => 'lampiran/kosong.pdf',
        ]);

        $proj = $this->project($entry, $this->dosen);
        $this->assertSame([], $proj['review']['threads']);
        $this->assertSame([
            'total' => 0,
            'perlu_ditinjau' => 0,
            'masuk_revisi' => 0,
            'selesai' => 0,
            'catatan' => 0,
        ], $proj['review']['thread_counts']);
        $this->assertArrayNotHasKey('threads', $this->project($entry, $this->mhs));
    }

    public function test_urutan_kartu_dan_hitungan_thread(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Urutan', [
            ['text' => 'Catatan halaman lima.', 'page' => 5],
            ['text' => 'Catatan halaman dua.', 'page' => 2],
            ['text' => 'Catatan halaman tiga.', 'page' => 3],
        ]);
        $rows = $entry->riwayat_perbaikan;
        $rows[] = [
            'row_id' => 'tanpa-tanda',
            'perbaikan' => 'Catatan tanpa anotasi.',
            'halaman' => 'Hal. 9',
        ];
        $entry->update(['riwayat_perbaikan' => $rows]);
        $entry = $entry->fresh();

        $proj = $this->project($entry, $this->dosen);
        $cards = $proj['review']['threads'];
        $this->assertCount(4, $cards);
        $pages = array_map(fn ($c) => $c['answers'][0]['page_number'], $cards);
        $this->assertSame([2, 3, 5, null], $pages);
        $this->assertSame('catatan_mahasiswa', $cards[3]['kind']);
        $this->assertFalse($cards[3]['assessable']);
        $this->assertNull($cards[3]['target']);
        $this->assertSame('note-tanpa-tanda', $cards[3]['key']);
        $this->assertSame('perlu_ditinjau', $cards[3]['status']);
        $this->assertSame([
            'total' => 4,
            'perlu_ditinjau' => 3,
            'masuk_revisi' => 0,
            'selesai' => 0,
            'catatan' => 0,
        ], $proj['review']['thread_counts']);
    }

    // ------------------------------------------------------------ Revisi 1: F1 riwayat permintaan lama

    public function test_riwayat_permintaan_lama_memuat_semua_jawaban_dan_putaran_ketiga(): void
    {
        $parent = $this->makeLegacyParent('  Perbaiki pembahasan hasil pengujian.  ');
        [$r1, $anns] = $this->makeRevision($parent, [
            ['text' => 'Jawaban pertama A1.', 'page' => 2, 'coords' => [0.1, 0.2, 0.3, 0.4]],
            ['text' => 'Jawaban kedua A2.', 'page' => 5, 'coords' => [0.5, 0.6, 0.7, 0.8]],
        ]);
        $rows = $r1->fresh()->riwayat_perbaikan;
        $rows[] = [
            'row_id' => 'tanpa-tanda',
            'perbaikan' => 'Jawaban tanpa anotasi sah.',
            'halaman' => 'Hal. 3',
        ];
        $rows[] = [
            'row_id' => 'poin-lain',
            'perbaikan' => 'Baris poin lain tidak boleh masuk.',
            'point_id' => 999999,
        ];
        $rows[] = [
            'row_id' => 'req-lain',
            'perbaikan' => 'Baris permintaan lain tidak boleh masuk.',
            'review_request_id' => 888888,
        ];
        $r1->fresh()->update(['riwayat_perbaikan' => $rows]);
        $r1 = $r1->fresh();

        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Lengkapi kesimpulan.',
            'source_comment_id' => $anns[1]['id'],
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        $this->requestRevisi($r1, $this->dosen, 'Silakan perbaiki pembahasan sesuai catatan.')->assertOk();
        $request = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->firstOrFail();

        [$r2] = $this->makeRevision($r1, [
            ['text' => 'Jawaban putaran kedua.', 'page' => 4],
        ], function (array $row) use ($request) {
            $row['point_id'] = (int) $request->point_id;
            $row['review_request_id'] = (int) $request->id;

            return $row;
        });

        $cardR2 = $this->cardByKind($this->project($r2, $this->dosen), 'permintaan');
        $historyR2 = $cardR2['history'];
        $textsR2 = array_column($historyR2, 'text');
        $this->assertSame(1, count(array_keys($textsR2, 'Jawaban pertama A1.')));
        $this->assertSame(1, count(array_keys($textsR2, 'Jawaban kedua A2.')));
        $this->assertSame(1, count(array_keys($textsR2, 'Jawaban tanpa anotasi sah.')));
        $this->assertLessThan(
            array_search('Jawaban kedua A2.', $textsR2, true),
            array_search('Jawaban pertama A1.', $textsR2, true)
        );
        $this->assertNotContains('Baris poin lain tidak boleh masuk.', $textsR2);
        $this->assertNotContains('Baris permintaan lain tidak boleh masuk.', $textsR2);
        $this->assertSame('Perbaiki pembahasan hasil pengujian.', $cardR2['request']['text']);
        $feedbackOccurrences = count(array_filter(
            $historyR2,
            fn ($h) => $h['text'] === 'Perbaiki pembahasan hasil pengujian.'
        )) + ($cardR2['request']['text'] === 'Perbaiki pembahasan hasil pengujian.' ? 1 : 0);
        $this->assertSame(1, $feedbackOccurrences);

        // Putaran ketiga: r2 dinilai Balas lalu Minta Revisi, r3 menjawab.
        $this->assess($r2, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Tambahkan detail pembahasan.',
            'review_request_id' => $request->id,
        ], $this->freshToken($r2, $this->dosen))->assertOk();
        $this->requestRevisi($r2, $this->dosen, 'Silakan lengkapi pembahasan putaran kedua.')->assertOk();
        $request2 = LogbookReviewRequest::where('logbook_entry_id', $r2->id)->firstOrFail();

        [$r3] = $this->makeRevision($r2, [
            ['text' => 'Jawaban putaran ketiga.', 'page' => 6],
        ], function (array $row) use ($request2) {
            $row['point_id'] = (int) $request2->point_id;
            $row['review_request_id'] = (int) $request2->id;

            return $row;
        });

        $cardR3 = $this->cardByKind($this->project($r3, $this->dosen), 'permintaan');
        $historyR3 = $cardR3['history'];
        $textsR3 = array_column($historyR3, 'text');
        $this->assertSame([
            'Jawaban pertama A1.',
            'Jawaban kedua A2.',
            'Jawaban tanpa anotasi sah.',
            'Perbaiki pembahasan hasil pengujian.',
            'Jawaban putaran kedua.',
        ], $textsR3);
        $this->assertSame(1, count(array_keys($textsR3, 'Perbaiki pembahasan hasil pengujian.')));
        $this->assertSame(1, count(array_keys($textsR3, 'Jawaban putaran kedua.')));
    }

    public function test_riwayat_catatan_mahasiswa_hanya_jangkar_dan_entri_tersembunyi_tidak_muncul(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Riwayat Catatan', [
            ['text' => 'Catatan jangkar.', 'page' => 4],
            ['text' => 'Catatan lain tidak ikut.', 'page' => 5],
        ]);
        $rows = $entry->fresh()->riwayat_perbaikan;
        $anchorAnnId = (int) $rows[0]['anotasi_comment_id'];

        $created = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Tolong jelaskan.',
            'source_comment_id' => $anchorAnnId,
        ], $this->freshToken($entry, $this->dosen))->assertOk()->json();
        $pointId = (int) $created['assessment']['point_id'];
        $this->requestRevisi($entry, $this->dosen, 'Silakan lengkapi catatan.')->assertOk();
        $request = LogbookReviewRequest::where('logbook_entry_id', $entry->id)->firstOrFail();

        [$r1] = $this->makeRevision($entry, [
            ['text' => 'Jawaban revisi pertama.', 'page' => 6],
        ], function (array $row) use ($request) {
            $row['point_id'] = (int) $request->point_id;
            $row['review_request_id'] = (int) $request->id;

            return $row;
        });

        $sesi = (int) LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->max('sesi_ke') + 1;
        LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'parent_entry_id' => $r1->id,
            'revision_round' => 1,
            'sesi_ke' => $sesi,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Draf tersembunyi',
            'progres_kendala' => 'Draf.',
            'status' => LogbookEntry::STATUS_DRAFT,
            'riwayat_perbaikan' => [[
                'row_id' => 'rahasia-draft',
                'perbaikan' => 'Rahasia draft tidak boleh muncul.',
                'point_id' => $pointId,
            ]],
        ]);

        $card = $this->cardByKind($this->project($r1, $this->dosen), 'permintaan');
        $this->assertSame(['Catatan jangkar.'], array_column($card['history'], 'text'));
        $this->assertNotContains('Catatan lain tidak ikut.', array_column($card['history'], 'text'));
        $this->assertNotContains('Rahasia draft tidak boleh muncul.', array_column($card['history'], 'text'));
    }

    // ------------------------------------------------------------ Revisi 1: F2 kartu format lama

    public function test_kartu_format_lama_permintaan_lama_seperti_baru_dan_data_tidak_berubah(): void
    {
        $parent = $this->makeLegacyParent('Perbaiki pembahasan format lama.');
        [$r1, $anns] = $this->makeRevision($parent, [
            ['text' => 'Jawaban lama satu.', 'page' => 2, 'coords' => [0.1, 0.2, 0.3, 0.4]],
            ['text' => 'Jawaban lama dua.', 'page' => 5, 'coords' => [0.5, 0.6, 0.7, 0.8]],
        ]);
        $rows = $r1->fresh()->riwayat_perbaikan;
        foreach ($rows as &$row) {
            $row['komentar_comment_id'] = (int) $row['anotasi_comment_id'];
            unset($row['anotasi_comment_id']);
        }
        unset($row);
        $r1->fresh()->update(['riwayat_perbaikan' => $rows]);
        $r1 = $r1->fresh();
        $storedBefore = $r1->riwayat_perbaikan;

        $proj = $this->project($r1, $this->dosen);
        $card = $this->cardByKind($proj, 'permintaan_lama');
        $this->assertTrue($card['assessable']);
        $this->assertSame((int) $anns[0]['id'], $card['target']['source_comment_id']);
        $this->assertCount(2, $card['answers']);
        $this->assertSame((int) $anns[0]['id'], $card['answers'][0]['annotation_id']);
        $this->assertSame((int) $anns[1]['id'], $card['answers'][1]['annotation_id']);
        $this->assertSame(2, $card['answers'][0]['page_number']);
        $this->assertSame(5, $card['answers'][1]['page_number']);
        $this->assertEqualsWithDelta(0.1, $card['answers'][0]['location']['x1'], 0.0001);
        $this->assertEqualsWithDelta(0.5, $card['answers'][1]['location']['x1'], 0.0001);
        $this->assertSame($this->mhs->name, $card['answers'][0]['author_name']);
        $this->assertSame($storedBefore, $r1->fresh()->riwayat_perbaikan);

        // Selesai lalu urungkan memakai anotasi jawaban kedua.
        $done = $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $anns[1]['id'],
        ], $this->freshToken($r1, $this->dosen))->assertOk()->json();
        $pointId = (int) $done['assessment']['point_id'];
        $this->assertSame('selesai', $this->cardByKind($this->project($r1, $this->dosen), 'permintaan_lama')['status']);
        $this->destroyAssessment($r1, $this->dosen, [
            'point_id' => $pointId,
            'review_token' => $done['review_token'],
        ])->assertOk();
        $this->assertSame('perlu_ditinjau', $this->cardByKind($this->project($r1, $this->dosen), 'permintaan_lama')['status']);

        // Balas lalu Minta Revisi membawa halaman dan lokasi jangkar.
        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Lengkapi format lama.',
            'source_comment_id' => $anns[0]['id'],
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        $this->requestRevisi($r1, $this->dosen, 'Silakan perbaiki pembahasan format lama.')->assertOk();
        $request = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->firstOrFail();
        $this->assertSame('Perbaiki pembahasan format lama.', $request->text_snapshot);
        $this->assertSame('Lengkapi format lama.', $request->instruction);
        $this->assertSame(2, (int) $request->page_number);
        $this->assertEqualsWithDelta(0.1, (float) $request->location['x1'], 0.0001);
        $this->assertSame((int) $pointId, (int) $request->point_id);
        $this->assertSame($storedBefore, $r1->fresh()->riwayat_perbaikan);

        [$r2] = $this->makeRevision($r1, [
            ['text' => 'Jawaban putaran baru.', 'page' => 4],
        ], function (array $row) use ($request) {
            $row['point_id'] = (int) $request->point_id;
            $row['review_request_id'] = (int) $request->id;

            return $row;
        });

        $cardR2 = $this->cardByKind($this->project($r2, $this->dosen), 'permintaan');
        $this->assertSame([
            'Jawaban lama satu.',
            'Jawaban lama dua.',
        ], array_column($cardR2['history'], 'text'));
        $this->assertSame($storedBefore, $r1->fresh()->riwayat_perbaikan);
    }

    public function test_kartu_format_lama_catatan_mahasiswa_seperti_baru_dan_data_tidak_berubah(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Format Lama Catatan', [
            ['text' => 'Catatan format lama.', 'page' => 4, 'coords' => [0.11, 0.22, 0.33, 0.44]],
        ]);
        $rows = $entry->fresh()->riwayat_perbaikan;
        $annId = (int) $rows[0]['anotasi_comment_id'];
        $rows[0]['komentar_comment_id'] = $annId;
        unset($rows[0]['anotasi_comment_id']);
        $entry->fresh()->update(['riwayat_perbaikan' => $rows]);
        $entry = $entry->fresh();
        $storedBefore = $entry->riwayat_perbaikan;

        $proj = $this->project($entry, $this->dosen);
        $card = $this->cardByKind($proj, 'catatan_mahasiswa');
        $this->assertTrue($card['assessable']);
        $this->assertSame(['source_comment_id' => $annId], $card['target']);
        $answer = $card['answers'][0];
        $this->assertSame($annId, $answer['annotation_id']);
        $this->assertSame(4, $answer['page_number']);
        $this->assertEqualsWithDelta(0.11, $answer['location']['x1'], 0.0001);
        $this->assertSame($this->mhs->name, $answer['author_name']);
        $this->assertSame($storedBefore, $entry->fresh()->riwayat_perbaikan);

        // Selesai lalu urungkan.
        $done = $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_TERIMA,
            'source_comment_id' => $annId,
        ], $this->freshToken($entry, $this->dosen))->assertOk()->json();
        $pointId = (int) $done['assessment']['point_id'];
        $this->assertSame('selesai', $this->cardByKind($this->project($entry, $this->dosen), 'catatan_mahasiswa')['status']);
        $this->destroyAssessment($entry, $this->dosen, [
            'point_id' => $pointId,
            'review_token' => $done['review_token'],
        ])->assertOk();
        $this->assertSame('perlu_ditinjau', $this->cardByKind($this->project($entry, $this->dosen), 'catatan_mahasiswa')['status']);

        // Balas lalu Minta Revisi membawa halaman dan lokasi catatan.
        $this->assess($entry, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => '  Tambahkan penjelasan format lama.  ',
            'source_comment_id' => $annId,
        ], $this->freshToken($entry, $this->dosen))->assertOk();
        $this->requestRevisi($entry, $this->dosen, 'Silakan lengkapi catatan.')->assertOk();
        $request = LogbookReviewRequest::where('logbook_entry_id', $entry->id)->firstOrFail();
        $this->assertSame('Tambahkan penjelasan format lama.', $request->text_snapshot);
        $this->assertNull($request->instruction);
        $this->assertSame(4, (int) $request->page_number);
        $this->assertEqualsWithDelta(0.11, (float) $request->location['x1'], 0.0001);
        $this->assertSame((int) $pointId, (int) $request->point_id);
        $this->assertSame($storedBefore, $entry->fresh()->riwayat_perbaikan);

        [$r1] = $this->makeRevision($entry, [
            ['text' => 'Jawaban catatan format lama.', 'page' => 6],
        ], function (array $row) use ($request) {
            $row['point_id'] = (int) $request->point_id;
            $row['review_request_id'] = (int) $request->id;

            return $row;
        });

        $cardR1 = $this->cardByKind($this->project($r1, $this->dosen), 'permintaan');
        $this->assertSame(['Catatan format lama.'], array_column($cardR1['history'], 'text'));
        $this->assertSame($storedBefore, $entry->fresh()->riwayat_perbaikan);
    }

    public function test_kartu_format_lama_menunjuk_komentar_dosen_tetap_bukan_anotasi_mahasiswa(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Format Lama Dosen', [
            ['text' => 'Catatan awal.', 'page' => 4],
        ]);
        $dosenComment = $this->annotate($entry, $this->dosen, 'Komentar dosen.', 5);
        $entry->fresh()->update(['riwayat_perbaikan' => [[
            'row_id' => 'old-dosen',
            'perbaikan' => 'Teks baris lama.',
            'halaman' => 'Hal. 5',
            'komentar_comment_id' => (int) $dosenComment['id'],
        ]]]);
        $entry = $entry->fresh();
        $storedBefore = $entry->riwayat_perbaikan;

        $proj = $this->project($entry, $this->dosen);
        $card = $this->cardByKind($proj, 'catatan_mahasiswa');
        $this->assertFalse($card['assessable']);
        $this->assertNull($card['target']);
        $answer = $card['answers'][0];
        $this->assertSame('Teks baris lama.', $answer['text']);
        $this->assertNull($answer['annotation_id']);
        $this->assertNull($answer['page_number']);
        $this->assertNull($answer['location']);

        $item = collect($proj['points'])->firstWhere('text', 'Teks baris lama.');
        $this->assertNotNull($item);
        $this->assertSame('legacy', $item['origin']);
        $this->assertFalse($item['responses'][0]['valid']);
        $this->assertNull($item['responses'][0]['annotation_id']);
        $this->assertSame($storedBefore, $entry->fresh()->riwayat_perbaikan);
    }

    // ------------------------------------------------------------ Revisi 2: F1/F2 identitas riwayat

    public function test_riwayat_dua_jawaban_berteks_sama_halaman_berbeda_dan_putaran_ketiga(): void
    {
        $parent = $this->makeLegacyParent('  Perbaiki pembahasan hasil pengujian.  ');
        [$r1, $anns] = $this->makeRevision($parent, [
            ['text' => 'Sudah diperbaiki.', 'page' => 2],
            ['text' => 'Sudah diperbaiki.', 'page' => 5],
        ]);

        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Lengkapi pembahasan.',
            'source_comment_id' => $anns[0]['id'],
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        $this->requestRevisi($r1, $this->dosen, 'Silakan lengkapi pembahasan.')->assertOk();
        $request1 = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->firstOrFail();

        [$r2] = $this->makeRevision($r1, [
            ['text' => 'Jawaban putaran kedua.', 'page' => 4],
        ], function (array $row) use ($request1) {
            $row['point_id'] = (int) $request1->point_id;
            $row['review_request_id'] = (int) $request1->id;

            return $row;
        });

        $cardR2 = $this->cardByKind($this->project($r2, $this->dosen), 'permintaan');
        $historyR2 = $cardR2['history'];
        $textsR2 = array_column($historyR2, 'text');
        $this->assertSame(['Sudah diperbaiki.', 'Sudah diperbaiki.'], $textsR2);
        $this->assertSame(['role', 'text', 'at', 'entry_id'], array_keys($historyR2[0]));
        $this->assertSame(['role', 'text', 'at', 'entry_id'], array_keys($historyR2[1]));
        $this->assertSame((int) $r1->id, (int) $historyR2[0]['entry_id']);
        $this->assertSame((int) $r1->id, (int) $historyR2[1]['entry_id']);

        $this->assess($r2, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Tambahkan detail pembahasan.',
            'review_request_id' => $request1->id,
        ], $this->freshToken($r2, $this->dosen))->assertOk();
        $this->requestRevisi($r2, $this->dosen, 'Silakan lengkapi pembahasan putaran kedua.')->assertOk();
        $request2 = LogbookReviewRequest::where('logbook_entry_id', $r2->id)->firstOrFail();

        [$r3] = $this->makeRevision($r2, [
            ['text' => 'Jawaban putaran ketiga.', 'page' => 6],
        ], function (array $row) use ($request2) {
            $row['point_id'] = (int) $request2->point_id;
            $row['review_request_id'] = (int) $request2->id;

            return $row;
        });

        $cardR3 = $this->cardByKind($this->project($r3, $this->dosen), 'permintaan');
        $this->assertSame([
            'Sudah diperbaiki.',
            'Sudah diperbaiki.',
            'Perbaiki pembahasan hasil pengujian.',
            'Jawaban putaran kedua.',
        ], array_column($cardR3['history'], 'text'));
        foreach ($cardR3['history'] as $item) {
            $this->assertSame(['role', 'text', 'at', 'entry_id'], array_keys($item));
        }
    }

    public function test_riwayat_dua_permintaan_berteks_sama_pada_satu_poin_tetap_dua(): void
    {
        $parent = $this->makeLegacyParent('Perbaiki pembahasan hasil pengujian.');
        [$r1, $anns] = $this->makeRevision($parent, [
            ['text' => 'Jawaban pertama.', 'page' => 2],
        ]);

        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Lengkapi pembahasan.',
            'source_comment_id' => $anns[0]['id'],
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        $this->requestRevisi($r1, $this->dosen, 'Silakan lengkapi pembahasan.')->assertOk();
        $request1 = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->firstOrFail();

        $attrs = $request1->getAttributes();
        unset($attrs['id'], $attrs['created_at'], $attrs['updated_at']);
        $attrs['status'] = LogbookReviewRequest::STATUS_ACCEPTED;
        $attrs['cycle'] = (int) $request1->cycle + 1;
        $request1b = LogbookReviewRequest::create($attrs);
        $this->assertNotSame((int) $request1->id, (int) $request1b->id);
        $this->assertSame((int) $request1->point_id, (int) $request1b->point_id);
        $this->assertSame((int) $request1->logbook_entry_id, (int) $request1b->logbook_entry_id);
        $this->assertSame((string) $request1->text_snapshot, (string) $request1b->text_snapshot);
        $this->assertEquals($request1->published_at, $request1b->published_at);

        [$r2] = $this->makeRevision($r1, [
            ['text' => 'Jawaban putaran kedua.', 'page' => 4],
        ], function (array $row) use ($request1) {
            $row['point_id'] = (int) $request1->point_id;
            $row['review_request_id'] = (int) $request1->id;

            return $row;
        });

        $this->assess($r2, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Tambahkan detail pembahasan.',
            'review_request_id' => $request1->id,
        ], $this->freshToken($r2, $this->dosen))->assertOk();
        $this->requestRevisi($r2, $this->dosen, 'Silakan lengkapi pembahasan putaran kedua.')->assertOk();
        $request2 = LogbookReviewRequest::where('logbook_entry_id', $r2->id)->firstOrFail();

        [$r3] = $this->makeRevision($r2, [
            ['text' => 'Jawaban putaran ketiga.', 'page' => 6],
        ], function (array $row) use ($request2) {
            $row['point_id'] = (int) $request2->point_id;
            $row['review_request_id'] = (int) $request2->id;

            return $row;
        });

        $card = $this->cardByKind($this->project($r3, $this->dosen), 'permintaan');
        $this->assertSame([
            'Jawaban pertama.',
            'Perbaiki pembahasan hasil pengujian.',
            'Perbaiki pembahasan hasil pengujian.',
            'Jawaban putaran kedua.',
        ], array_column($card['history'], 'text'));
    }

    public function test_riwayat_menolak_baris_bertentangan_point_dan_permintaan(): void
    {
        $parent = $this->makeLegacyParent('Perbaiki pembahasan hasil pengujian.');
        [$r1, $anns] = $this->makeRevision($parent, [
            ['text' => 'Jawaban sah pertama.', 'page' => 2],
        ]);

        $this->assess($r1, $this->dosen, [
            'decision' => LogbookReviewAssessment::DECISION_PERLU_PERBAIKAN,
            'note' => 'Lengkapi pembahasan.',
            'source_comment_id' => $anns[0]['id'],
        ], $this->freshToken($r1, $this->dosen))->assertOk();
        $point = LogbookReviewPoint::where('source_comment_id', $anns[0]['id'])->firstOrFail();
        $this->requestRevisi($r1, $this->dosen, 'Silakan lengkapi pembahasan.')->assertOk();
        $request = LogbookReviewRequest::where('logbook_entry_id', $r1->id)->firstOrFail();

        $rows = $r1->fresh()->riwayat_perbaikan;
        $rows[] = [
            'row_id' => 'konflik-poin-cocok',
            'perbaikan' => 'Konflik poin cocok permintaan lain.',
            'point_id' => (int) $point->id,
            'review_request_id' => 888888,
        ];
        $rows[] = [
            'row_id' => 'konflik-permintaan-cocok',
            'perbaikan' => 'Konflik permintaan cocok poin lain.',
            'point_id' => 999999,
            'review_request_id' => (int) $request->id,
        ];
        $rows[] = [
            'row_id' => 'hanya-poin-cocok',
            'perbaikan' => 'Hanya poin yang cocok.',
            'point_id' => (int) $point->id,
        ];
        $rows[] = [
            'row_id' => 'hanya-permintaan-cocok',
            'perbaikan' => 'Hanya permintaan yang cocok.',
            'review_request_id' => (int) $request->id,
        ];
        $r1->fresh()->update(['riwayat_perbaikan' => $rows]);
        $r1 = $r1->fresh();

        [$r2] = $this->makeRevision($r1, [
            ['text' => 'Jawaban putaran kedua.', 'page' => 4],
        ], function (array $row) use ($request) {
            $row['point_id'] = (int) $request->point_id;
            $row['review_request_id'] = (int) $request->id;

            return $row;
        });

        $card = $this->cardByKind($this->project($r2, $this->dosen), 'permintaan');
        $texts = array_column($card['history'], 'text');
        $this->assertContains('Jawaban sah pertama.', $texts);
        $this->assertContains('Hanya poin yang cocok.', $texts);
        $this->assertContains('Hanya permintaan yang cocok.', $texts);
        $this->assertSame(1, count(array_keys($texts, 'Hanya poin yang cocok.')));
        $this->assertSame(1, count(array_keys($texts, 'Hanya permintaan yang cocok.')));
        $this->assertNotContains('Konflik poin cocok permintaan lain.', $texts);
        $this->assertNotContains('Konflik permintaan cocok poin lain.', $texts);
        foreach ($card['history'] as $item) {
            $this->assertSame(['role', 'text', 'at', 'entry_id'], array_keys($item));
        }
    }
}
