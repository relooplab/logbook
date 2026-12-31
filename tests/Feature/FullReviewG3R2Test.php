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
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * G3-R2: perbaikan residual J2.
 * K1 — baris legacy tetap tampil per baris untuk mahasiswa (campuran modern+legacy,
 *      kartu legacy yang ditandai lewat "Tandai untuk baris ini").
 * K2 — chip sumber hanya untuk komentar dosen yang lolos aturan bukti server
 *      (versi, entri induk untuk revisi, hak lihat).
 */
class FullReviewG3R2Test extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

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

        $this->dosen = User::create([
            'name' => 'Dosen G3R2', 'email' => 'g3r2-dosen-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nidn' => 'G3R'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->mhs = User::create([
            'name' => 'Mhs G3R2', 'email' => 'g3r2-mhs-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'G3R'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul G3R2',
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

    private function makeDraft(string $topik = 'Topik G3R2'): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Ringkasan awal.',
            'lampiran' => $this->pdf(),
            'operation_id' => 'g3r2-draft-'.uniqid(),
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
        $e0 = $this->makeDraft('Topik revisi G3R2');
        $studentAnn = $this->annotate($e0, $this->mhs, 'Pertanyaan mahasiswa di tabel.', 12);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $e0), $this->versions($e0))->assertOk();
        $e0 = $e0->fresh();

        $c1 = $this->addDosenRequest($e0, 12, 'Perbaiki satuan konsentrasi pada tabel.', 'Perbaiki satuan konsentrasi menjadi mol/L.');
        $c2 = $this->addDosenRequest($e0, 12, 'Cantumkan sumber data pada tabel.', 'Cantumkan sumber untuk setiap kolom tabel.');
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

        return [$e0, $r1, $requests, $a1, $a2, $studentAnn, $c1, $c2];
    }

    // ------------------------------------------------------------------ K1

    public function test_k1_campuran_baris_modern_dan_legacy_tampil_per_baris(): void
    {
        $entry = $this->makeDraft('Logbook progres campuran G3R2');
        $this->annotate($entry, $this->mhs, 'TEKS_JAWABAN_MODERN_G3R2', 1);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry), $this->versions($entry))->assertOk();
        $entry = $entry->fresh();

        $rows = $entry->riwayat_perbaikan;
        $rows[] = [
            'halaman' => 'Hal. 2',
            'komentar_dosen' => 'MASUKAN_LAMA_LEGACY_MIXED_G3R2',
            'perbaikan' => 'PERBAIKAN_LAMA_LEGACY_MIXED_G3R2',
            'status' => 'Sudah',
            'dosen_reply' => 'BALASAN_DOSEN_LEGACY_MIXED_G3R2',
            'dosen_reply_at' => now()->toIso8601String(),
        ];
        $entry->update(['riwayat_perbaikan' => array_values($rows)]);

        // Mahasiswa: kartu legacy + balasan tampil; catatan modern miliknya masuk
        // bagian Catatan, bukan daftar jawaban atas komentar dosen.
        $mhsHtml = $this->actingAs($this->mhs)->get(route('logbook.show', $entry))
            ->assertOk()
            ->assertSee('MASUKAN_LAMA_LEGACY_MIXED_G3R2')
            ->assertSee('PERBAIKAN_LAMA_LEGACY_MIXED_G3R2')
            ->assertSee('BALASAN_DOSEN_LEGACY_MIXED_G3R2')
            ->getContent();
        $this->assertSame(1, preg_match('/<section[^>]*data-jawaban-table.*?<\/section>/s', $mhsHtml, $answers));
        $this->assertStringNotContainsString('TEKS_JAWABAN_MODERN_G3R2', $answers[0]);
        $this->assertSame(1, preg_match('/<section[^>]*data-student-note.*?<\/section>/s', $mhsHtml, $notes));
        $this->assertStringContainsString('TEKS_JAWABAN_MODERN_G3R2', $notes[0]);

        // Reviewer selalu melihat semua baris, termasuk jawaban modern.
        $this->actingAs($this->dosen)->get(route('logbook.show', $entry))
            ->assertOk()
            ->assertSee('MASUKAN_LAMA_LEGACY_MIXED_G3R2')
            ->assertSee('PERBAIKAN_LAMA_LEGACY_MIXED_G3R2')
            ->assertSee('BALASAN_DOSEN_LEGACY_MIXED_G3R2')
            ->assertSee('TEKS_JAWABAN_MODERN_G3R2');
    }

    public function test_k1_kartu_legacy_yang_ditandai_untuk_baris_ini_tetap_tampil(): void
    {
        $entry = $this->makeDraft('Logbook progres kartu legacy G3R2');
        $rowId = (string) Str::uuid();
        $entry->update(['riwayat_perbaikan' => [[
            'row_id' => $rowId,
            'halaman' => 'Hal. 2',
            'komentar_dosen' => 'KARTU_LAMA_LEGACY_LINK_G3R2',
            'perbaikan' => 'PERBAIKAN_LAMA_LEGACY_LINK_G3R2',
            'status' => 'Sebagian',
            'dosen_reply' => 'BALASAN_LEGACY_LINK_G3R2',
            'dosen_reply_at' => now()->toIso8601String(),
        ]]]);

        // Jalur "Tandai untuk baris ini": anotasi mahasiswa ditautkan ke baris lama.
        $ann = $this->annotate($entry, $this->mhs, 'PERBAIKAN_LAMA_LEGACY_LINK_G3R2', 2, ['row_id' => $rowId]);
        $entry = $entry->fresh();
        $rows = $entry->riwayat_perbaikan;
        $this->assertSame((int) $ann['id'], (int) ($rows[0]['anotasi_comment_id'] ?? 0));

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry), $this->versions($entry))->assertOk();
        $entry = $entry->fresh();

        $this->actingAs($this->mhs)->get(route('logbook.show', $entry))
            ->assertOk()
            ->assertSee('KARTU_LAMA_LEGACY_LINK_G3R2')
            ->assertSee('PERBAIKAN_LAMA_LEGACY_LINK_G3R2')
            ->assertSee('BALASAN_LEGACY_LINK_G3R2')
            ->assertSee('Sebagian');
    }

    // ------------------------------------------------------------------ K2

    public function test_k2_chip_sumber_hanya_untuk_komentar_dosen_sah(): void
    {
        [$e0, $r1, $requests, $a1, $a2] = $this->makeRevisionWithTwoResponses();
        $validId = (int) $requests[0]->source_comment_id;
        $this->assertGreaterThan(0, $validId);

        // Komentar dosen sah pada induk versi kini.
        $rows = $r1->riwayat_perbaikan;
        $rows[0]['komentar_comment_id'] = $validId;
        $r1->update(['riwayat_perbaikan' => $rows]);

        $this->actingAs($this->dosen)->get(route('logbook.show', $r1->fresh()))
            ->assertOk()
            ->assertSee('data-jawaban-source', false)
            ->assertSee('Anotasi: Baru');
    }

    public function test_k2_chip_sumber_ditolak_untuk_komentar_versi_beda_atau_entri_salah(): void
    {
        [$e0, $r1, $requests] = $this->makeRevisionWithTwoResponses();
        $validId = (int) $requests[0]->source_comment_id;
        $valid = PdfComment::findOrFail($validId);

        // 1) Dosen, entri induk benar, tetapi file_version beda dari versi kini.
        $stale = PdfComment::create([
            'logbook_entry_id' => $valid->logbook_entry_id,
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'file_version' => 2,
            'page_number' => 12,
            'comment' => 'Komentar versi basi.',
            'resolution_status' => PdfComment::STATUS_OPEN,
        ]);

        // 2) Dosen, versi cocok, tetapi komentar menempel pada entri revisi
        //    (aturan revisi: sumber harus komentar pada induk).
        $wrongEntry = PdfComment::create([
            'logbook_entry_id' => $r1->id,
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'file_version' => (int) $r1->file_version,
            'page_number' => 16,
            'comment' => 'Komentar dosen di entri yang salah.',
            'resolution_status' => PdfComment::STATUS_OPEN,
        ]);

        // 3) Anotasi mahasiswa dengan teks identik komentar dosen sah.
        $mhsSameText = PdfComment::create([
            'logbook_entry_id' => $r1->id,
            'user_id' => $this->mhs->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'file_version' => (int) $r1->file_version,
            'page_number' => 16,
            'comment' => $valid->comment,
            'resolution_status' => PdfComment::STATUS_OPEN,
        ]);

        foreach ([$stale->id, $wrongEntry->id, $mhsSameText->id] as $badId) {
            $rows = $r1->fresh()->riwayat_perbaikan;
            $rows[0]['komentar_comment_id'] = $badId;
            // Tanpa review_request_id agar aturan komentar sumber murni diuji.
            unset($rows[0]['review_request_id']);
            $r1->update(['riwayat_perbaikan' => $rows]);

            // Chip sumber hanya ada di halaman dosen.
            $html = $this->actingAs($this->dosen)->get(route('logbook.show', $r1->fresh()))
                ->assertOk()
                ->getContent();
            $this->assertStringNotContainsString('data-jawaban-source>', $html, 'Chip sumber muncul untuk komentar tidak sah #'.$badId);
            $this->assertStringNotContainsString('Anotasi: Baru', $html, 'Chip sumber muncul untuk komentar tidak sah #'.$badId);
        }
    }
}
