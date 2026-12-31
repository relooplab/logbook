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
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * G2a — ruang kerja mahasiswa pada halaman yang sama: proyeksi server ke
 * konfigurasi UI, anotasi-kartu otomatis, revisi per permintaan wajib,
 * draf lama/ganti PDF, kirim idempoten, dan ekspor catatan.
 */
class FullReviewG2aTest extends TestCase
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
            'name' => 'Dosen G2a', 'email' => 'g2a-dosen-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nidn' => 'G2A'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->mhs = User::create([
            'name' => 'Mhs G2a', 'email' => 'g2a-mhs-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'G2A'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul G2a',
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

    private function makeDraft(string $topik = 'Topik G2a', array $extra = []): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Ringkasan awal.',
            'lampiran' => $this->pdf(),
            'operation_id' => 'g2a-draft-'.uniqid(),
        ], $extra))->assertCreated();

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

    private function configFromHtml(string $html): array
    {
        $this->assertMatchesRegularExpression('/<script type="application\/json" id="student-workspace-config">(.+?)<\/script>/s', $html);
        preg_match('/<script type="application\/json" id="student-workspace-config">(.+?)<\/script>/s', $html, $m);

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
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

    public function test_g2a_workspace_shell_replaces_manual_card_form_on_same_page(): void
    {
        $html = $this->actingAs($this->mhs)->get(route('logbook.create'))->assertOk()->getContent();
        $this->assertStringContainsString('Tambah Entri Logbook', $html);
        $this->assertStringNotContainsString('Ringkasan Entri', $html);
        $this->assertStringContainsString('3. Jawaban', $html);
        $this->assertStringContainsString('id="student-workspace-root"', $html);
        $this->assertStringContainsString('Tambah Entri Logbook', $html);
        // Field manual kartu lama (komentar dosen/uraian manual/status manual) hilang.
        $this->assertStringNotContainsString('name="riwayat_perbaikan[0][komentar_dosen]"', $html);
        $this->assertStringNotContainsString('name="riwayat_perbaikan[0][perbaikan]"', $html);
        $this->assertStringNotContainsString('Salin ke Jawaban', $html);
        $this->assertStringNotContainsString('Komentar dosen (wajib)', $html);
        // Satu input file saja pada halaman (tidak ada tab/duplikat viewer terpisah).
        $this->assertSame(1, preg_match_all('/<input\s+type="file"(?=\s|>)/', $html));
        $this->assertStringContainsString('student-workspace', $html);

        // Revisi tanpa target tetap empty state.
        $this->actingAs($this->mhs)->get(route('logbook.create-revisi'))
            ->assertOk()
            ->assertSee('Tidak ada yang perlu direvisi')
            ->assertDontSee('id="revisi-form"', false);
    }

    public function test_g2a_draft_workspace_embeds_projection_and_autocard_contract(): void
    {
        $draft = $this->makeDraft('Topik workspace');
        $html = $this->actingAs($this->mhs)->get(route('logbook.create', ['draft_id' => $draft->id]))
            ->assertOk()
            ->assertSee('Melanjutkan draf #'.$draft->id, false)
            ->assertSee('name="draft_id" value="'.$draft->id.'"', false)
            ->getContent();

        $config = $this->configFromHtml($html);
        $this->assertSame('logbook', $config['mode']);
        $this->assertTrue($config['canEdit']);
        $this->assertTrue($config['hasFile']);
        $this->assertSame((int) $draft->fresh()->content_version, $config['entry']['content_version']);
        $this->assertSame((int) $draft->fresh()->file_version, $config['entry']['file_version']);
        $this->assertSame('logbook', $config['summary']['mode']);
        $this->assertArrayHasKey('review_token', $config['entry']);
        $this->assertStringContainsString('workspace-data', $config['viewer']['urls']['workspaceData']);
        $this->assertArrayNotHasKey('own_assessment', $config['points'][0] ?? []);
        $this->assertStringNotContainsString('source_file_path', json_encode($config));

        // Anotasi -> kartu otomatis; retry operation_id tidak menggandakan.
        $op = 'g2a-anno-op-'.uniqid();
        $first = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Satuan belum konsisten di tabel 2.',
            'page_number' => 3,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.4, 'y2' => 0.5,
            'kategori' => 'Pertanyaan',
            'operation_id' => $op,
        ], $this->versions($draft)))->assertCreated()->json();
        $this->assertNotEmpty($first['row']);
        $this->assertSame('Pertanyaan', $first['row']['kategori']);
        $this->assertSame($first['id'], $first['row']['anotasi_comment_id']);

        $retry = $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Satuan belum konsisten di tabel 2.',
            'page_number' => 3,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.4, 'y2' => 0.5,
            'kategori' => 'Pertanyaan',
            'operation_id' => $op,
            'content_version' => (int) $draft->fresh()->content_version - 1,
            'file_version' => (int) $draft->fresh()->file_version,
        ]));
        // Retry dengan versi asli (create memakai versi sebelum +1) tetap idempoten.
        $this->assertContains($retry->status(), [200, 201]);
        $this->assertSame(1, $draft->fresh()->comments()->count());
        $this->assertCount(1, $draft->fresh()->riwayat_perbaikan);

        $fresh = $draft->fresh();
        $this->assertSame($first['id'], (int) $fresh->riwayat_perbaikan[0]['anotasi_comment_id']);
        $this->assertSame('', (string) ($fresh->riwayat_perbaikan[0]['komentar_dosen'] ?? ''));

        // Halaman draft baru memuat anotasi dari server (bukan state klien).
        $html2 = $this->actingAs($this->mhs)->get(route('logbook.create', ['draft_id' => $draft->id]))->assertOk()->getContent();
        $config2 = $this->configFromHtml($html2);
        $this->assertCount(1, $config2['annotations']);
        $this->assertCount(1, $config2['rows']);
        $this->assertTrue($config2['rows'][0]['tautan_valid']);
        $this->assertStringContainsString('Satuan belum konsisten di tabel 2.', $html2);
        $this->assertStringContainsString('1 catatan', $html2);

        // Endpoint JSON workspace-data memakai proyeksi aman yang sama.
        $json = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draft))->assertOk()->json();
        $this->assertSame($draft->id, $json['entryId']);
        $this->assertSame($config2['summary'], $json['summary']);
        $this->assertArrayNotHasKey('review', $json);
        $outsider = User::create([
            'name' => 'Mhs Luar G2a', 'email' => 'g2a-luar-'.uniqid().'@test.com',
            'password' => bcrypt('password'), 'nim' => 'G2X'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $outsider->assignRole('mahasiswa');
        $this->actingAs($outsider)->getJson(route('logbook.workspace-data', $draft))->assertForbidden();
    }

    public function test_g2a_patch_syncs_card_text_without_changing_geometry_and_submit_replay_is_idempotent(): void
    {
        $draft = $this->makeDraft('Topik patch');
        $created = $this->annotate($draft, $this->mhs, 'Teks awal.', 4, ['pos_x' => 0.12, 'pos_y' => 0.22, 'x2' => 0.42, 'y2' => 0.52]);
        $comment = PdfComment::findOrFail($created['id']);
        $versionBefore = (int) $draft->fresh()->content_version;

        // PATCH teks (edit kartu) memperbarui baris dan tidak mengubah geometri/versi berkas.
        $patched = $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), array_merge([
            'comment' => 'Teks kartu diperbarui.',
        ], $this->versions($draft)))->assertOk()->json();
        $this->assertSame('Teks kartu diperbarui.', $patched['comment']);
        $this->assertSame('Teks kartu diperbarui.', $patched['row']['perbaikan']);
        $this->assertSame((int) $comment->fresh()->page_number, (int) $comment->page_number);
        $this->assertSame((float) $comment->fresh()->pos_x, (float) $comment->pos_x);
        $this->assertSame((float) $comment->fresh()->y2, (float) $comment->y2);
        $this->assertSame(1, (int) $draft->fresh()->file_version);
        $this->assertGreaterThan($versionBefore, (int) $draft->fresh()->content_version);

        // PATCH dengan versi basi -> 409 tanpa menimpa.
        $stale = $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), [
            'comment' => 'Stale.',
            'content_version' => $versionBefore,
            'file_version' => 1,
        ]);
        $stale->assertStatus(409)->assertJsonPath('conflict', true);
        $this->assertSame('Teks kartu diperbarui.', $comment->fresh()->comment);

        // Ekspor catatan ikut diperbarui setelah anotasi (sumber teks benar).
        $this->assertNotNull($draft->fresh()->catatan_perbaikan_path, 'Catatan PDF dibuat dari kartu/anotasi baru.');
        $this->actingAs($this->mhs)->get(route('logbook.catatan-pdf', $draft))->assertOk();

        // Submit memakai operation_id: replay tidak menggandakan notifikasi/versi.
        $op = 'g2a-submit-'.uniqid();
        $payload = array_merge(['operation_id' => $op], $this->versions($draft));
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $payload)->assertOk();
        $submitted = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $submitted->status);
        $this->assertNotNull($submitted->submitted_at);
        $versionAfter = (int) $submitted->content_version;
        $notifCount = count(Notification::sentNotifications());

        $replay = $this->actingAs($this->mhs)->postJson(route('logbook.submit', $draft), $payload);
        $replay->assertOk()->assertJsonPath('ok', true);
        $this->assertSame($versionAfter, (int) $draft->fresh()->content_version);
        $this->assertSame($notifCount, count(Notification::sentNotifications()));
        $this->assertSame($submitted->submitted_at->toDateTimeString(), $draft->fresh()->submitted_at->toDateTimeString());

        // Setelah terkirim, anotasi tidak bisa diubah/dihapus dari UI maupun server.
        $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $comment), array_merge([
            'comment' => 'Coba ubah setelah kirim.',
        ], $this->versions($draft)))->assertForbidden();
        $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $comment), $this->versions($draft))->assertForbidden();
        $this->assertSame('Teks kartu diperbarui.', $comment->fresh()->comment);
    }

    public function test_g2a_legacy_draft_and_pdf_replacement_keep_text_but_require_new_annotation(): void
    {
        $draft = $this->makeDraft('Topik legacy');
        $draft->update(['riwayat_perbaikan' => [[
            'row_id' => 'legacy-row-1',
            'halaman' => 'Hal. 1', 'komentar_dosen' => 'Perbaiki.', 'perbaikan' => 'Teks lama manual.',
            'status' => 'Sudah',
        ]]]);

        $html = $this->actingAs($this->mhs)->get(route('logbook.create', ['draft_id' => $draft->id]))->assertOk()->getContent();
        $config = $this->configFromHtml($html);
        $this->assertFalse($config['rows'][0]['tautan_valid']);
        $this->assertTrue($config['rows'][0]['perlu_anotasi']);
        $this->assertStringContainsString('Perlu anotasi', $html);
        $this->assertStringContainsString('Teks lama manual.', $html);
        $this->assertStringContainsString('"konflik_teks":false', $html);

        // Tambah anotasi sah dengan row_id eksplisit (relink baris lama), lalu
        // ganti PDF: teks bertahan, tautan/koordinat lama dibuang.
        $ann = $this->annotate($draft, $this->mhs, 'Catatan versi satu.', 2, ['row_id' => 'legacy-row-1']);
        $fresh = $draft->fresh();
        $rows = $fresh->riwayat_perbaikan;
        $this->assertCount(1, $rows);
        $rows[0]['anotasi_comment_id'] = $ann['id'];
        $rows[0]['perbaikan'] = 'Catatan versi satu.';
        $rows[0]['resolve_conflict'] = 'annotation';
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik legacy',
            'riwayat_perbaikan' => $rows,
        ], $this->versions($fresh)))->assertOk();
        $this->assertSame(1, count($draft->fresh()->riwayat_perbaikan));

        $beforeReplace = $draft->fresh();
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik legacy',
            'lampiran' => $this->pdf('pengganti.pdf'),
        ], $this->versions($beforeReplace)))->assertOk();
        $after = $draft->fresh();
        $this->assertSame(2, (int) $after->file_version);
        foreach ($after->riwayat_perbaikan as $row) {
            $this->assertArrayNotHasKey('anotasi_comment_id', $row);
            $this->assertNull($row['halaman'] ?? null);
            $this->assertNotEmpty($row['perbaikan']);
        }
        $wHtml = $this->actingAs($this->mhs)->get(route('logbook.create', ['draft_id' => $draft->id]))->assertOk()->getContent();
        $wConfig = $this->configFromHtml($wHtml);
        $this->assertCount(1, $wConfig['rows']);
        foreach ($wConfig['rows'] as $row) {
            $this->assertFalse($row['tautan_valid']);
            $this->assertTrue($row['perlu_anotasi']);
            $this->assertNotEmpty($row['perbaikan']);
        }
        $this->assertStringContainsString('Perlu anotasi', $wHtml);
        $this->assertStringContainsString('Catatan versi satu.', $wHtml);
    }

    public function test_g2a_revision_workspace_lists_every_required_request_and_extra_note_does_not_replace(): void
    {
        // Induk terkirim + dua permintaan wajib terstruktur.
        $e0 = $this->makeDraft('Topik revisi G2a');
        $this->annotate($e0, $this->mhs, 'Pertanyaan mahasiswa di tabel.', 12);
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
        $this->assertCount(2, $requests);

        $draftRes = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $e0->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi.pdf'),
        ])->assertCreated();
        $r1 = LogbookEntry::findOrFail($draftRes->json('entry_id'));

        $html = $this->actingAs($this->mhs)->get(route('logbook.create-revisi', ['draft_id' => $r1->id, 'parent_entry_id' => $e0->id]))
            ->assertOk()->getContent();
        $config = $this->configFromHtml($html);
        $this->assertSame('revision', $config['mode']);
        $this->assertSame(2, $config['summary']['required']);
        $this->assertSame(0, $config['summary']['answered']);
        $required = collect($config['points'])->flatMap(fn ($p) => collect($p['requests'])->where('required', true));
        $this->assertCount(2, $required);
        $this->assertStringContainsString('3. Tanggapi Permintaan', $html);
        $this->assertStringContainsString('Perbaiki satuan konsentrasi pada tabel.', $html);
        $this->assertStringContainsString('Cantumkan sumber data pada tabel.', $html);
        $this->assertStringContainsString('Belum lengkap', $html);
        $this->assertStringContainsString('Konteks lama', $html);
        $this->assertStringContainsString('0 dari 2 ditanggapi', $html);
        $this->assertStringNotContainsString('0 Sudah', $html);
        $this->assertStringNotContainsString('name="addressed_comment_status[', $html);
        $this->assertSame(1, preg_match_all('/<input\s+type="file"(?=\s|>)/', $html));

        // Tanggapi permintaan pertama via anotasi + binding PUT.
        $a1 = $this->annotate($r1, $this->mhs, 'Satuan sudah diperbaiki menjadi mol/L.', 16);
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => [[
                'anotasi_comment_id' => $a1['id'],
                'perbaikan' => 'Satuan sudah diperbaiki menjadi mol/L.',
                'status' => 'Sudah',
                'point_id' => $requests[0]->point_id,
                'review_request_id' => $requests[0]->id,
                'halaman' => 'Hal. 16',
            ]],
        ], $this->versions($r1)))->assertOk();

        $mid = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $r1))->assertOk()->json();
        $this->assertSame(1, $mid['summary']['answered']);
        $this->assertSame(1, $mid['summary']['claims_sudah']);
        $this->assertSame(0, $mid['summary']['claims_sebagian']);

        // Tambahan lepas (tanpa review_request_id) tidak menutup permintaan kedua.
        $a2 = $this->annotate($r1, $this->mhs, 'Catatan tambahan lepas.', 16);
        $rows = $r1->fresh()->riwayat_perbaikan;
        foreach ($rows as $i => $row) {
            if ((int) ($row['anotasi_comment_id'] ?? 0) === (int) $a2['id']) {
                $rows[$i]['perbaikan'] = 'Catatan tambahan lepas.';
                $rows[$i]['status'] = 'Sudah';
            }
        }
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $rows,
        ], $this->versions($r1)))->assertOk();
        $afterExtra = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $r1))->assertOk()->json();
        $this->assertSame(1, $afterExtra['summary']['answered']);

        // Sebagian tanpa alasan tidak dihitung selesai; dengan alasan menutup permintaan kedua.
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => array_map(function ($row) use ($a2, $requests) {
                if ((int) ($row['anotasi_comment_id'] ?? 0) === (int) $a2['id']) {
                    $row['status'] = 'Sebagian';
                    $row['perbaikan'] = '';
                    $row['point_id'] = $requests[1]->point_id;
                    $row['review_request_id'] = $requests[1]->id;
                }

                return $row;
            }, $rows),
        ], $this->versions($r1)))->assertOk();
        $stillOne = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $r1))->assertOk()->json();
        $this->assertSame(1, $stillOne['summary']['answered']);
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r1), $this->versions($r1))->assertStatus(422);

        $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', PdfComment::findOrFail($a2['id'])), array_merge([
            'comment' => 'Sumber sudah ditambahkan untuk sebagian sampel.',
        ], $this->versions($r1)))->assertOk();
        $fixedRows = array_map(function ($row) use ($a2, $requests) {
            if ((int) ($row['anotasi_comment_id'] ?? 0) === (int) $a2['id']) {
                $row['status'] = 'Sebagian';
                $row['perbaikan'] = 'Sumber sudah ditambahkan untuk sebagian sampel.';
                $row['point_id'] = $requests[1]->point_id;
                $row['review_request_id'] = $requests[1]->id;
            }

            return $row;
        }, $r1->fresh()->riwayat_perbaikan);
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r1), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $fixedRows,
        ], $this->versions($r1)))->assertOk();
        $done = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $r1))->assertOk()->json();
        $this->assertSame(2, $done['summary']['answered']);
        $this->assertSame(1, $done['summary']['claims_sudah']);
        $this->assertSame(1, $done['summary']['claims_sebagian']);

        $doneHtml = $this->actingAs($this->mhs)->get(route('logbook.create-revisi', ['draft_id' => $r1->id]))
            ->assertOk()->getContent();
        $this->assertStringContainsString('2 dari 2 ditanggapi', $doneHtml);
        $this->assertStringNotContainsString('1 Sudah', $doneHtml);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r1), $this->versions($r1))->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r1->fresh()->status);
    }

    public function test_g2a_generic_revision_message_needs_only_one_annotated_reply(): void
    {
        $parent = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 5,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk pesan umum',
            'status' => LogbookEntry::STATUS_REVISI,
            'feedback_dosen' => 'Tolong lengkapi pembahasan dan kesimpulan.',
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now()->subHour(),
            'lampiran_path' => 'lampiran/induk.pdf',
            'lampiran_original_name' => 'induk.pdf',
        ]);

        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-revisi-draft'), [
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'lampiran' => $this->pdf('revisi-umum.pdf'),
        ])->assertCreated();
        $r = LogbookEntry::findOrFail($res->json('entry_id'));

        $html = $this->actingAs($this->mhs)->get(route('logbook.create-revisi', ['draft_id' => $r->id]))->assertOk()->getContent();
        $config = $this->configFromHtml($html);
        $this->assertSame(1, $config['summary']['required']);
        $this->assertTrue($config['summary']['legacy_request']);
        $this->assertStringContainsString('pesan revisi umum', $html);

        // Satu tanggapan umum beranotasi cukup; status tanpa alasan ditolak server.
        $this->annotate($r, $this->mhs, 'Pembahasan dan kesimpulan sudah dilengkapi.', 2);
        $rows = $r->fresh()->riwayat_perbaikan;
        $rows[0]['status'] = 'Sebagian';
        $rows[0]['perbaikan'] = '';
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $rows,
        ], $this->versions($r)))->assertOk();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r), $this->versions($r))->assertStatus(422);

        $fixed = $r->fresh()->riwayat_perbaikan;
        $fixed[0]['status'] = 'Sudah';
        $fixed[0]['perbaikan'] = 'Pembahasan dan kesimpulan sudah dilengkapi.';
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $r), array_merge([
            'tanggal_pengiriman' => now()->toDateString(),
            'riwayat_perbaikan' => $fixed,
        ], $this->versions($r)))->assertOk();
        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $r), $this->versions($r))->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $r->fresh()->status);
    }

    public function test_g2a_text_conflict_shows_both_texts_and_resolution_choice(): void
    {
        $draft = $this->makeDraft('Topik konflik');
        $ann = $this->annotate($draft, $this->mhs, 'Teks anotasi.', 2);
        $fresh = $draft->fresh();
        $rows = $fresh->riwayat_perbaikan;
        $rows[0]['perbaikan'] = 'Teks kartu lama.';
        $fresh->update(['riwayat_perbaikan' => $rows]);

        $row = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draft))->assertOk()->json('rows.0');
        $this->assertTrue($row['konflik_teks']);
        $this->assertSame('Teks kartu lama.', $row['perbaikan']);
        $this->assertSame('Teks anotasi.', $row['anotasi_text']);

        $html = $this->actingAs($this->mhs)->get(route('logbook.create', ['draft_id' => $draft->id]))->assertOk()->getContent();
        $this->assertStringContainsString('data-text-conflict', $html);
        $this->assertStringContainsString('Teks kartu: Teks kartu lama.', $html);
        $this->assertStringContainsString('Teks anotasi: Teks anotasi.', $html);
        $this->assertStringContainsString('data-resolve-conflict="annotation"', $html);

        // Pilih teks anotasi: kartu mengikuti anotasi, konflik hilang.
        $resolved = $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik konflik',
            'riwayat_perbaikan' => [array_merge($rows[0], ['resolve_conflict' => 'annotation'])],
        ], $this->versions($draft->fresh())))->assertOk()->json();
        $after = $draft->fresh();
        $this->assertSame('Teks anotasi.', $after->riwayat_perbaikan[0]['perbaikan']);
        $this->assertFalse($this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $draft))->json('rows.0.konflik_teks'));
        $this->assertSame('Teks anotasi.', PdfComment::findOrFail($ann['id'])->comment);

        // Pilih teks kartu: anotasi disinkronkan ke teks kartu (satu jalur perubahan).
        $afterRows = $after->riwayat_perbaikan;
        $afterRows[0]['perbaikan'] = 'Teks kartu menang.';
        $after->update(['riwayat_perbaikan' => $afterRows]);
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik konflik',
            'riwayat_perbaikan' => [array_merge($afterRows[0], ['resolve_conflict' => 'card'])],
        ], $this->versions($after)))->assertOk();
        $this->assertSame('Teks kartu menang.', $draft->fresh()->riwayat_perbaikan[0]['perbaikan']);
        $this->assertSame('Teks kartu menang.', PdfComment::findOrFail($ann['id'])->comment);
    }

    public function test_g2a_revision_start_lists_published_requests_before_upload(): void
    {
        // Induk terkirim dengan dua permintaan dosen yang sudah terbit.
        $e0 = $this->makeDraft('Topik pratinjau permintaan');
        $this->annotate($e0, $this->mhs, 'Pertanyaan mahasiswa di tabel.', 12);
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
        $this->assertCount(2, LogbookReviewRequest::where('logbook_entry_id', $e0->id)->get());

        $html = $this->actingAs($this->mhs)
            ->get(route('logbook.create-revisi', ['parent_entry_id' => $e0->id, 'program' => 'ta']))
            ->assertOk()->getContent();

        $this->assertStringContainsString('data-parent-requests', $html);
        $this->assertStringContainsString('Permintaan perbaikan', $html);
        $this->assertStringContainsString('2 permintaan', $html);
        $this->assertStringContainsString('Perbaiki satuan konsentrasi pada tabel.', $html);
        $this->assertStringContainsString('Cantumkan sumber data pada tabel.', $html);
        $this->assertStringContainsString('data-parent-request="', $html);
        $this->assertStringContainsString(route('logbook.pdf-viewer', $e0), $html);
        $this->assertStringNotContainsString('Tidak ada feedback teks.', $html);

        // Detail entri memakai kartu permintaan yang sama dan aside dokumen asal.
        $detailHtml = $this->actingAs($this->mhs)
            ->get(route('logbook.show', $e0))
            ->assertOk()->getContent();
        $this->assertStringContainsString('data-student-revision-banner', $detailHtml);
        $this->assertStringContainsString('Permintaan perbaikan', $detailHtml);
        $this->assertStringContainsString('Perbaiki satuan konsentrasi pada tabel.', $detailHtml);
        $this->assertStringContainsString('Dokumen asal', $detailHtml);
        $this->assertStringContainsString('Kirim Perbaikan', $detailHtml);
    }

    public function test_g2a_export_contains_new_cards_for_logbook_and_revision(): void
    {
        // Logbook baru: anotasi -> kartu -> catatan PDF bisa diunduh & memuat teks.
        $draft = $this->makeDraft('Topik ekspor');
        $this->annotate($draft, $this->mhs, 'Isi catatan ekspor logbook baru.', 2);
        $draft = $draft->fresh();
        $this->assertNotNull($draft->catatan_perbaikan_path);
        $this->assertGreaterThan(0, (int) $draft->catatan_perbaikan_size);
        $this->actingAs($this->mhs)->get(route('logbook.catatan-pdf', $draft))->assertOk();

        $viewHtml = view('exports.catatan-perbaikan', [
            'logbook' => $draft,
            'riwayat' => $draft->riwayat_perbaikan,
            'pesan' => $draft->progres_kendala,
        ])->render();
        $this->assertStringContainsString('Isi catatan ekspor logbook baru.', $viewHtml);
    }
}
