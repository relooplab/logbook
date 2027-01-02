<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewPoint;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Services\Logbook\ReviewRoundService;
use App\Support\Logbook\FeedbackSourceCatalog;
use App\Support\Logbook\ReviewSummaryPresenter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TanggapanTanpaStatusTest extends TestCase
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

        $suffix = substr(md5(uniqid('', true)), 0, 8);
        $this->dosen = User::create([
            'name' => 'Dosen Tanggapan '.$suffix,
            'email' => 'tanggapan-dosen-'.$suffix.'@test.com',
            'password' => bcrypt('password'),
            'nidn' => 'DSN'.$suffix,
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->mhs = User::create([
            'name' => 'Mhs Tanggapan '.$suffix,
            'email' => 'tanggapan-mhs-'.$suffix.'@test.com',
            'password' => bcrypt('password'),
            'nim' => 'MHS'.$suffix,
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul Tanggapan '.$suffix,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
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

    private function annotate(LogbookEntry $entry, User $user, string $text, int $page = 2): array
    {
        return $this->actingAs($user)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => $page,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.4,
        ], $this->versions($entry)))->assertCreated()->json();
    }

    private function makeParent(?string $feedback = 'Perbaiki pembahasan hasil pengujian.', string $topik = 'Topik induk'): LogbookEntry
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

    private function addRequest(LogbookEntry $parent, string $kind = LogbookReviewRequest::KIND_PERBAIKAN, string $text = 'Perbaiki metode penelitian.'): LogbookReviewRequest
    {
        $point = LogbookReviewPoint::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'origin_entry_id' => $parent->id,
            'created_by' => $this->dosen->id,
        ]);

        return LogbookReviewRequest::create([
            'point_id' => $point->id,
            'mahasiswa_ta_id' => $this->ta->id,
            'logbook_entry_id' => $parent->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'author_id' => $this->dosen->id,
            'author_name' => $this->dosen->name,
            'round' => 0,
            'cycle' => max(1, (int) ($parent->review_cycle ?? 1)),
            'kind' => $kind,
            'status' => $kind === LogbookReviewRequest::KIND_INFORMATIF
                ? LogbookReviewRequest::STATUS_INFORMATIONAL
                : LogbookReviewRequest::STATUS_ACTIVE,
            'text_snapshot' => $text,
            'published_at' => now(),
        ]);
    }

    private function makeRevisionDraft(LogbookEntry $parent): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi.pdf'),
        ])->assertCreated();

        return LogbookEntry::findOrFail($res->json('entry_id'));
    }

    private function saveRow(LogbookEntry $draft, array $row): void
    {
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [$row],
        ], $this->versions($draft)))->assertOk();
    }

    public function test_store_revisi_dengan_submit_menerima_tanpa_status(): void
    {
        $parent = $this->makeParent();
        $draft = $this->makeRevisionDraft($parent);
        $ann = $this->annotate($draft, $this->mhs, 'Pembahasan sudah diperbaiki.');
        $this->assertArrayNotHasKey('status', $draft->fresh()->riwayat_perbaikan[0]);

        $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi'), array_merge([
            'draft_id' => $draft->id,
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'anotasi_comment_id' => $ann['id'],
                'perbaikan' => 'Pembahasan sudah diperbaiki.',
                'halaman' => 'Hal. 2',
            ]],
            'submit' => 1,
        ], $this->versions($draft)))->assertOk();

        $fresh = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->status);
        $row = $fresh->riwayat_perbaikan[0];
        $this->assertArrayHasKey('status', $row);
        $this->assertNull($row['status']);
    }

    public function test_update_dan_submit_menerima_tanpa_status(): void
    {
        $parent = $this->makeParent();
        $draft = $this->makeRevisionDraft($parent);
        $ann = $this->annotate($draft, $this->mhs, 'Metode sudah diperbaiki.');

        $this->saveRow($draft, [
            'anotasi_comment_id' => $ann['id'],
            'perbaikan' => 'Metode sudah diperbaiki.',
            'halaman' => 'Hal. 2',
        ]);

        $draft = $draft->fresh();
        $this->assertArrayNotHasKey('status', $draft->riwayat_perbaikan[0]);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versions($draft))->assertOk();

        $fresh = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->status);
        $this->assertArrayHasKey('status', $fresh->riwayat_perbaikan[0]);
        $this->assertNull($fresh->riwayat_perbaikan[0]['status']);
    }

    public function test_submit_dari_draf_tanpa_status_berhasil(): void
    {
        $parent = $this->makeParent();
        $draft = $this->makeRevisionDraft($parent);
        $this->annotate($draft, $this->mhs, 'Kesimpulan sudah diperbaiki.');

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versions($draft))->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $draft->fresh()->status);
    }

    public function test_teks_kosong_tetap_ditolak_tanpa_menyebut_status(): void
    {
        $parent = $this->makeParent();
        $draft = $this->makeRevisionDraft($parent);
        $ann = $this->annotate($draft, $this->mhs, 'Metode sudah diperbaiki.');

        $this->saveRow($draft, [
            'anotasi_comment_id' => $ann['id'],
            'perbaikan' => '   ',
            'status' => 'Sebagian',
        ]);

        $res = $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versions($draft));
        $res->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');
        $this->assertSame(
            LogbookEntry::REVISI_REASON_REQUIRED_MESSAGE,
            $res->json('errors.riwayat_perbaikan.0')
        );
        $this->assertStringNotContainsString('status', strtolower(LogbookEntry::REVISI_REASON_REQUIRED_MESSAGE));
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $draft->fresh()->status);
    }

    public function test_anotasi_hilang_tetap_ditolak(): void
    {
        $parent = $this->makeParent();
        $draft = $this->makeRevisionDraft($parent);
        $ann = $this->annotate($draft, $this->mhs, 'Metode sudah diperbaiki.');

        $this->saveRow($draft, [
            'anotasi_comment_id' => $ann['id'],
            'perbaikan' => 'Metode sudah diperbaiki.',
        ]);

        PdfComment::whereKey($ann['id'])->delete();

        $res = $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versions($draft));
        $res->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $draft->fresh()->status);
    }

    public function test_permintaan_terstruktur_belum_dijawab_tetap_ditolak(): void
    {
        $parent = $this->makeParent();
        $this->addRequest($parent);
        $draft = $this->makeRevisionDraft($parent);
        $ann = $this->annotate($draft, $this->mhs, 'Jawaban lepas tanpa permintaan.');

        $this->saveRow($draft, [
            'anotasi_comment_id' => $ann['id'],
            'perbaikan' => 'Jawaban lepas tanpa permintaan.',
        ]);

        $res = $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versions($draft));
        $res->assertStatus(422)->assertJsonValidationErrors('riwayat_perbaikan');
        $this->assertSame(
            ReviewRoundService::COVERAGE_REQUIRED_MESSAGE,
            $res->json('errors.riwayat_perbaikan.0')
        );
        $this->assertSame(LogbookEntry::STATUS_REVISION_IN_PROGRESS, $draft->fresh()->status);
    }

    public function test_status_sisa_di_draf_dihapus_saat_kirim(): void
    {
        $parent = $this->makeParent();
        $draft = $this->makeRevisionDraft($parent);
        $ann = $this->annotate($draft, $this->mhs, 'Tabel sudah diperbaiki.');

        $this->saveRow($draft, [
            'anotasi_comment_id' => $ann['id'],
            'perbaikan' => 'Tabel sudah diperbaiki.',
            'status' => 'Sudah',
        ]);
        $this->assertSame('Sudah', $draft->fresh()->riwayat_perbaikan[0]['status']);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versions($draft))->assertOk();

        $fresh = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->status);
        $row = $fresh->riwayat_perbaikan[0];
        $this->assertArrayHasKey('status', $row);
        $this->assertNull($row['status']);
    }

    public function test_replay_kirim_dengan_operation_id_yang_sama_tetap_idempoten(): void
    {
        $parent = $this->makeParent();
        $draft = $this->makeRevisionDraft($parent);
        $ann = $this->annotate($draft, $this->mhs, 'Sudah diperbaiki.');

        $this->saveRow($draft, [
            'anotasi_comment_id' => $ann['id'],
            'perbaikan' => 'Sudah diperbaiki.',
            'status' => 'Sudah',
        ]);

        $draft = $draft->fresh();
        $payload = array_merge([
            'operation_id' => 'op-tanggapan-submit-'.uniqid(),
        ], $this->versions($draft));

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $payload)->assertOk();
        $first = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $first->status);
        $version = (int) $first->content_version;
        $submittedAt = $first->submitted_at?->toDateTimeString();
        $notifCount = count(Notification::sentNotifications());
        $this->assertNull($first->riwayat_perbaikan[0]['status']);

        $replay = $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $payload);
        $replay->assertOk()->assertJsonPath('ok', true)->assertJsonPath('reused', true);

        $second = $draft->fresh();
        $this->assertSame($version, (int) $second->content_version);
        $this->assertSame($submittedAt, $second->submitted_at?->toDateTimeString());
        $this->assertSame($notifCount, count(Notification::sentNotifications()));
        $this->assertNull($second->riwayat_perbaikan[0]['status']);
    }

    public function test_submit_membuat_ulang_pdf_catatan_tanpa_status_dan_replay_tidak_mengulang(): void
    {
        $parent = $this->makeParent();
        $draft = $this->makeRevisionDraft($parent);
        $ann = $this->annotate($draft, $this->mhs, 'Metode sudah diperbaiki.');

        $this->saveRow($draft, [
            'anotasi_comment_id' => $ann['id'],
            'perbaikan' => 'Metode sudah diperbaiki.',
            'halaman' => 'Hal. 2',
            'status' => 'Sudah',
        ]);
        $draft = $draft->fresh();
        $oldPath = $draft->catatan_perbaikan_path;
        $this->assertNotNull($oldPath);
        $this->assertSame('Sudah', $draft->riwayat_perbaikan[0]['status']);

        $captured = [];
        View::composer('exports.catatan-perbaikan', function ($view) use (&$captured) {
            $captured[] = $view->getData();
        });

        $payload = array_merge([
            'operation_id' => 'op-pdf-submit-'.uniqid(),
        ], $this->versions($draft));

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $payload)->assertOk();
        $fresh = $draft->fresh();
        $newPath = $fresh->catatan_perbaikan_path;
        $this->assertNotSame($oldPath, $newPath);
        $this->assertTrue(Storage::disk('local')->exists($newPath));
        $this->assertCount(1, $captured);
        $viewData = $captured[0];
        $this->assertNull($viewData['riwayat'][0]['status']);
        $rendered = view('exports.catatan-perbaikan', $viewData)->render();
        $this->assertStringNotContainsString('Status</th>', $rendered);
        $this->assertStringNotContainsString('>Sudah<', $rendered);

        $captureCount = count($captured);
        $version = (int) $fresh->content_version;
        $notifCount = count(Notification::sentNotifications());

        $replay = $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $payload);
        $replay->assertOk()->assertJsonPath('reused', true);

        $second = $draft->fresh();
        $this->assertSame($newPath, $second->catatan_perbaikan_path);
        $this->assertSame($captureCount, count($captured));
        $this->assertSame($version, (int) $second->content_version);
        $this->assertSame($notifCount, count(Notification::sentNotifications()));
    }

    public function test_kiriman_lama_berstatus_pada_permintaan_lama_menghitung_klaim_dan_kiriman_baru_tidak(): void
    {
        $parent = $this->makeParent('Perbaiki seluruh pembahasan hasil pengujian.');
        $draft = $this->makeRevisionDraft($parent);
        $ann = $this->annotate($draft, $this->mhs, 'Pembahasan sudah diperbaiki seluruhnya.');
        $this->saveRow($draft, [
            'anotasi_comment_id' => $ann['id'],
            'perbaikan' => 'Pembahasan sudah diperbaiki seluruhnya.',
            'halaman' => 'Hal. 2',
            'status' => 'Sudah',
        ]);
        $draft = $draft->fresh();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versions($draft))->assertOk();

        // Kiriman baru: status draf dibersihkan sehingga belum ada klaim.
        $fresh = $draft->fresh();
        $baru = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $fresh))->assertOk()->json();
        $this->assertTrue($baru['summary']['legacy_request']);
        $this->assertSame(0, $baru['summary']['claims_sudah']);
        $this->assertSame('1 dari 1 ditanggapi', ReviewSummaryPresenter::text($baru['summary'], null, false));

        // Simulasikan kiriman lama berstatus pada permintaan lama.
        $rows = $fresh->riwayat_perbaikan;
        $rows[0]['komentar_dosen'] = 'Perbaiki seluruh pembahasan.';
        $rows[0]['halaman'] = 'Hal. 2';
        $rows[0]['status'] = 'Sudah';
        $rows[] = [
            'row_id' => 'legacy-draf-'.uniqid(),
            'halaman' => 'Hal. 3',
            'komentar_dosen' => 'Catatan lama.',
            'perbaikan' => 'Status draf tidak dihitung.',
            'status' => 'Draf',
        ];
        $rows[] = [
            'row_id' => 'legacy-kosong-'.uniqid(),
            'halaman' => 'Hal. 4',
            'komentar_dosen' => 'Catatan lama 2.',
            'perbaikan' => 'Status kosong tidak dihitung.',
        ];
        $rows[] = [
            'row_id' => 'legacy-belum-'.uniqid(),
            'halaman' => 'Hal. 5',
            'komentar_dosen' => '',
            'perbaikan' => 'Baris belum lengkap tidak dihitung.',
            'status' => 'Belum',
        ];
        $fresh->update(['riwayat_perbaikan' => $rows]);

        $lama = $this->actingAs($this->dosen)->getJson(route('logbook.review-data', $fresh))->assertOk()->json();
        $this->assertTrue($lama['summary']['legacy_request']);
        $this->assertSame(1, $lama['summary']['required']);
        $this->assertSame(1, $lama['summary']['answered']);
        $this->assertSame(1, $lama['summary']['claims_sudah']);
        $this->assertSame(0, $lama['summary']['claims_sebagian']);
        $this->assertSame(0, $lama['summary']['claims_belum']);
        $this->assertSame(
            '1 dari 1 ditanggapi · 1 Sudah · 0 Sebagian · 0 Belum',
            ReviewSummaryPresenter::text($lama['summary'], null, false)
        );

        // Kiriman baru logbook: status tidak dihitung sebagai klaim.
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Logbook baru klaim',
            'progres_kendala' => 'Ringkasan awal.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf('baru.pdf'),
        ])->assertCreated();
        $logbookBaru = LogbookEntry::findOrFail($res->json('entry_id'));
        $annBaru = $this->annotate($logbookBaru, $this->mhs, 'Catatan progres baru.');
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $logbookBaru), $this->versions($logbookBaru))->assertOk();
        $logbookBaru = $logbookBaru->fresh();
        $baruRows = $logbookBaru->riwayat_perbaikan;
        $baruRows[0]['halaman'] = 'Hal. 2';
        $baruRows[0]['komentar_dosen'] = 'Catatan baru.';
        $baruRows[0]['perbaikan'] = 'Catatan progres baru.';
        $baruRows[0]['status'] = 'Sudah';
        $logbookBaru->update(['riwayat_perbaikan' => $baruRows]);
        $logbookJson = $this->actingAs($this->dosen)->getJson(route('logbook.review-data', $logbookBaru))->assertOk()->json();
        $this->assertNotNull($annBaru);
        $this->assertFalse($logbookJson['summary']['legacy_request']);
        $this->assertSame(0, $logbookJson['summary']['claims_sudah']);
        $this->assertSame('1 catatan', ReviewSummaryPresenter::text($logbookJson['summary'], null, false));
    }

    public function test_kiriman_lama_berstatus_tetap_tampil_di_detail_dosen_dan_ekspor(): void
    {
        $parent = $this->makeParent();
        $req1 = $this->addRequest($parent, LogbookReviewRequest::KIND_PERBAIKAN, 'Perbaiki satuan tabel.');
        $req2 = $this->addRequest($parent, LogbookReviewRequest::KIND_PERBAIKAN, 'Cantumkan sumber tabel.');
        $draft = $this->makeRevisionDraft($parent);
        $a1 = $this->annotate($draft, $this->mhs, 'Satuan sudah diperbaiki.');
        $a2 = $this->annotate($draft, $this->mhs, 'Sumber sudah dicantumkan.');

        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [
                [
                    'anotasi_comment_id' => $a1['id'],
                    'perbaikan' => 'Satuan sudah diperbaiki.',
                    'point_id' => $req1->point_id,
                    'review_request_id' => $req1->id,
                ],
                [
                    'anotasi_comment_id' => $a2['id'],
                    'perbaikan' => 'Sumber sudah dicantumkan.',
                    'point_id' => $req2->point_id,
                    'review_request_id' => $req2->id,
                ],
            ],
        ], $this->versions($draft)))->assertOk();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versions($draft->fresh()))->assertOk();

        // Simulasikan kiriman lama: status ditanam di DB setelah terkirim.
        $fresh = $draft->fresh();
        $rows = $fresh->riwayat_perbaikan;
        $rows[0]['status'] = 'Sudah';
        $rows[1]['status'] = 'Sebagian';
        $fresh->update(['riwayat_perbaikan' => $rows]);

        $html = $this->actingAs($this->dosen)->get(route('logbook.show', $fresh))
            ->assertOk()->getContent();
        $this->assertStringContainsString('Ditandai: Sudah', $html);
        $this->assertStringContainsString('Ditandai: Sebagian', $html);

        $json = $this->actingAs($this->dosen)->getJson(route('logbook.review-data', $fresh))
            ->assertOk()->json();
        $this->assertSame(1, $json['summary']['claims_sudah']);
        $this->assertSame(1, $json['summary']['claims_sebagian']);
        $statuses = collect($json['points'])->flatMap(fn ($p) => collect($p['responses'])->pluck('status'))->filter()->values()->all();
        $this->assertContains('Sudah', $statuses);
        $this->assertContains('Sebagian', $statuses);

        $export = view('exports.catatan-perbaikan', [
            'logbook' => $fresh,
            'riwayat' => $rows,
            'pesan' => null,
        ])->render();
        $this->assertStringContainsString('Status</th>', $export);
        $this->assertStringContainsString('status-sudah', $export);
        $this->assertStringContainsString('status-sebagian', $export);
        $this->assertStringContainsString('>Sudah</span>', $export);
        $this->assertStringContainsString('>Sebagian</span>', $export);

        // Entri yang sudah terkirim tidak diubah saat dibaca/diekspor.
        $persisted = $fresh->fresh()->riwayat_perbaikan;
        $this->assertSame('Sudah', $persisted[0]['status']);
        $this->assertSame('Sebagian', $persisted[1]['status']);
    }

    public function test_draf_tidak_ditulis_dan_tidak_tampil_di_dosen_katalog_maupun_ekspor(): void
    {
        $parent = $this->makeParent();
        $draft = $this->makeRevisionDraft($parent);
        $ann = $this->annotate($draft, $this->mhs, 'Perbaikan tanpa status.');

        $row = $draft->fresh()->riwayat_perbaikan[0];
        $this->assertArrayNotHasKey('status', $row);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versions($draft))->assertOk();
        $fresh = $draft->fresh();

        // Data lama berstatus Draf: diperlakukan sebagai tanpa status.
        $rows = $fresh->riwayat_perbaikan;
        $rows[0]['status'] = 'Draf';
        $rows[0]['dosen_reply'] = 'Terima kasih.';
        $fresh->update(['riwayat_perbaikan' => $rows]);

        $html = $this->actingAs($this->dosen)->get(route('logbook.show', $fresh))->assertOk()->getContent();
        $this->assertStringNotContainsString('>Draf</span>', $html);
        $this->assertStringNotContainsString('Draf (dari anotasi, perlu dilengkapi)', $html);

        $json = $this->actingAs($this->dosen)->getJson(route('logbook.review-data', $fresh))->assertOk()->json();
        $statuses = collect($json['points'])->flatMap(fn ($p) => collect($p['responses'])->pluck('status'))->all();
        $this->assertNotContains('Draf', $statuses);
        $this->assertNotContains('Draf', collect($json['points'])->flatMap(fn ($p) => collect($p['responses'])->pluck('status'))->filter()->all());

        $catalog = app(FeedbackSourceCatalog::class)->catalog($fresh, $this->dosen);
        $rowSource = collect($catalog['sources'])->firstWhere('kind', 'row_reply');
        $this->assertNotNull($rowSource);
        $this->assertNull($rowSource['status']);
        $this->assertSame('Jawaban mahasiswa', $rowSource['status_label']);
        $this->assertStringNotContainsString('Draf', json_encode($catalog));

        $export = view('exports.catatan-perbaikan', [
            'logbook' => $fresh,
            'riwayat' => $fresh->riwayat_perbaikan,
            'pesan' => null,
        ])->render();
        $this->assertStringNotContainsString('Status</th>', $export);
        $this->assertStringNotContainsString('status-draf', $export);
        $this->assertStringNotContainsString('>Draf<', $export);

        $emptyExport = view('exports.catatan-perbaikan', [
            'logbook' => $fresh,
            'riwayat' => [],
            'pesan' => null,
        ])->render();
        $this->assertStringContainsString('colspan="5"', $emptyExport);
        $this->assertStringNotContainsString('colspan="6"', $emptyExport);
        $this->assertNotNull($ann);
    }

    public function test_permintaan_lama_dihitung_0_lalu_1_dan_tidak_membuat_record(): void
    {
        $parent = $this->makeParent('Perbaiki seluruh pembahasan hasil pengujian.');
        $requestsBefore = LogbookReviewRequest::count();
        $pointsBefore = LogbookReviewPoint::count();

        $draft = $this->makeRevisionDraft($parent);
        $zero = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draft))->assertOk()->json();
        $this->assertSame(1, $zero['summary']['required']);
        $this->assertSame(0, $zero['summary']['answered']);
        $this->assertTrue($zero['summary']['legacy_request']);
        $this->assertNotNull($zero['legacyRequest']);
        $this->assertSame('0 dari 1 ditanggapi', ReviewSummaryPresenter::text($zero['summary'], null, false));

        $this->annotate($draft, $this->mhs, 'Pembahasan sudah diperbaiki seluruhnya.');
        $one = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draft))->assertOk()->json();
        $this->assertSame(1, $one['summary']['required']);
        $this->assertSame(1, $one['summary']['answered']);
        $this->assertTrue($one['summary']['legacy_request']);
        $this->assertSame('1 dari 1 ditanggapi', ReviewSummaryPresenter::text($one['summary'], null, false));

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $this->versions($draft))->assertOk();
        $done = $this->actingAs($this->dosen)->getJson(route('logbook.review-data', $draft->fresh()))->assertOk()->json();
        $this->assertSame(1, $done['summary']['required']);
        $this->assertSame(1, $done['summary']['answered']);
        $this->assertTrue($done['summary']['legacy_request']);
        $this->assertSame('1 dari 1 ditanggapi · 0 diterima dosen', ReviewSummaryPresenter::text($done['summary'], ['accepted' => 0], true));

        $this->assertSame($requestsBefore, LogbookReviewRequest::count());
        $this->assertSame($pointsBefore, LogbookReviewPoint::count());
    }

    public function test_revisi_tanpa_permintaan_dan_informatif_saja_bukan_permintaan_lama(): void
    {
        // Tanpa permintaan apa pun.
        $parent = $this->makeParent(null, 'Topik tanpa permintaan');
        $draft = $this->makeRevisionDraft($parent);
        $draft = $draft->fresh();
        $this->annotate($draft, $this->mhs, 'Satu tanggapan.');
        $json = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draft))->assertOk()->json();
        $this->assertSame(0, $json['summary']['required']);
        $this->assertSame(0, $json['summary']['answered']);
        $this->assertFalse($json['summary']['legacy_request']);
        $this->assertSame(1, $json['summary']['notes_count']);
        $this->assertNull($json['legacyRequest']);
        $this->assertSame('1 tanggapan', ReviewSummaryPresenter::text($json['summary'], null, false));
        $this->assertSame('1 tanggapan · 0 diterima dosen', ReviewSummaryPresenter::text($json['summary'], ['accepted' => 0], true));

        $html = $this->actingAs($this->mhs)->get(route('logbook.show', $draft))->assertOk()->getContent();
        $this->assertStringContainsString('Satu tanggapan.', $html);
        $this->assertStringNotContainsString('data-unanswered-request', $html);

        // Hanya permintaan informatif: terstruktur, bukan permintaan lama.
        $parentInfo = $this->makeParent('Feedback lama yang tidak dipakai sebagai permintaan lama.', 'Topik informatif');
        $this->addRequest($parentInfo, LogbookReviewRequest::KIND_INFORMATIF, 'Catatan informatif saja.');
        $draftInfo = $this->makeRevisionDraft($parentInfo);
        $this->annotate($draftInfo, $this->mhs, 'Satu tanggapan informatif.');
        $info = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draftInfo))->assertOk()->json();
        $this->assertSame(0, $info['summary']['required']);
        $this->assertSame(0, $info['summary']['answered']);
        $this->assertFalse($info['summary']['legacy_request']);
        $this->assertSame(1, $info['summary']['notes_count']);
        $this->assertNull($info['legacyRequest']);
        $this->assertSame('1 tanggapan', ReviewSummaryPresenter::text($info['summary'], null, false));
    }

    public function test_logbook_baru_tidak_berubah(): void
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Logbook baru',
            'progres_kendala' => 'Ringkasan awal.',
            'lampiran' => $this->pdf(),
        ])->assertCreated();
        $entry = LogbookEntry::findOrFail($res->json('entry_id'));
        $this->annotate($entry, $this->mhs, 'Catatan progres.');
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry), $this->versions($entry))->assertOk();
        $entry = $entry->fresh();

        $json = $this->actingAs($this->dosen)->getJson(route('logbook.review-data', $entry))->assertOk()->json();
        $this->assertSame('logbook', $json['summary']['mode']);
        $this->assertSame(0, $json['summary']['required']);
        $this->assertSame(0, $json['summary']['answered']);
        $this->assertFalse($json['summary']['legacy_request']);
        $this->assertSame(0, $json['summary']['claims_sudah']);
        $this->assertSame(1, $json['summary']['notes_count']);
        $this->assertSame('1 catatan', ReviewSummaryPresenter::text($json['summary'], null, false));
        $this->assertArrayNotHasKey('status', $entry->riwayat_perbaikan[0]);
    }
}
