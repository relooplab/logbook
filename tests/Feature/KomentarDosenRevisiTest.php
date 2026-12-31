<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\LogbookReviewPoint;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\User;
use App\Support\Logbook\FeedbackSourceCatalog;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Komentar dosen pada baris jawaban revisi harus diambil dari permintaan
 * (logbook_review_requests.text_snapshot) bila kolom komentar_dosen kosong,
 * tanpa menulis balik ke riwayat_perbaikan.
 */
class KomentarDosenRevisiTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private User $penguji;

    private User $dosenLuar;

    private MahasiswaTa $ta;

    private LogbookEntry $parent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Storage::fake('local');
        Notification::fake();

        foreach (['admin', 'system_admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->dosen = $this->makeUser('Dosen Komentar', 'dosen', ['nidn' => 'KMT'.substr(md5(uniqid()), 0, 8)]);
        $this->penguji = $this->makeUser('Penguji Komentar', 'dosen', ['nidn' => 'KMT'.substr(md5(uniqid()), 0, 8)]);
        $this->dosenLuar = $this->makeUser('Dosen Luar Komentar', 'dosen', ['nidn' => 'KMT'.substr(md5(uniqid()), 0, 8)]);
        $this->mhs = $this->makeUser('Mhs Komentar', 'mahasiswa', ['nim' => 'KMT'.substr(md5(uniqid()), 0, 8)]);

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'penguji_1_id' => $this->penguji->id,
            'judul_ta' => 'Judul Komentar Revisi',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);

        $this->parent = $this->makeParent($this->ta, $this->dosen);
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

    private function makeParent(MahasiswaTa $ta, User $ownerDosen): LogbookEntry
    {
        return LogbookEntry::create([
            'mahasiswa_ta_id' => $ta->id,
            'dosen_id' => $ownerDosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'tanggal_bimbingan' => now()->subDays(5)->toDateString(),
            'topik' => 'Induk komentar',
            'progres_kendala' => 'Ringkasan awal.',
            'status' => LogbookEntry::STATUS_REVISI,
            'submitted_at' => now()->subDays(5),
            'reviewed_at' => now()->subDays(4),
        ]);
    }

    private function makeRevision(array $rows, ?\Illuminate\Support\Carbon $submittedAt = null, ?User $ownerDosen = null): LogbookEntry
    {
        return LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'parent_entry_id' => $this->parent->id,
            'dosen_id' => ($ownerDosen ?? $this->dosen)->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Revisi komentar',
            'progres_kendala' => 'Revisi.',
            'submitted_at' => $submittedAt ?? now(),
            'riwayat_perbaikan' => $rows,
        ]);
    }

    private function makeRequest(string $text, LogbookEntry $entry, array $overrides = []): LogbookReviewRequest
    {
        $programId = (int) $entry->mahasiswa_ta_id;
        $point = LogbookReviewPoint::create([
            'mahasiswa_ta_id' => $programId,
            'origin_entry_id' => $entry->id,
            'created_by' => $this->dosen->id,
        ]);

        return LogbookReviewRequest::create(array_merge([
            'point_id' => $point->id,
            'mahasiswa_ta_id' => $programId,
            'logbook_entry_id' => $entry->id,
            'jenis' => $entry->jenis,
            'author_id' => $this->dosen->id,
            'author_name' => $this->dosen->name,
            'round' => 1,
            'cycle' => 1,
            'kind' => LogbookReviewRequest::KIND_PERBAIKAN,
            'status' => LogbookReviewRequest::STATUS_ACTIVE,
            'text_snapshot' => $text,
            'published_at' => now()->subDays(3),
        ], $overrides));
    }

    private function makeRequestOnPoint(LogbookReviewPoint $point, string $text, array $overrides = []): LogbookReviewRequest
    {
        return LogbookReviewRequest::create(array_merge([
            'point_id' => $point->id,
            'mahasiswa_ta_id' => (int) $point->mahasiswa_ta_id,
            'logbook_entry_id' => (int) $point->origin_entry_id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'author_id' => $this->dosen->id,
            'author_name' => $this->dosen->name,
            'round' => 1,
            'cycle' => 1,
            'kind' => LogbookReviewRequest::KIND_PERBAIKAN,
            'status' => LogbookReviewRequest::STATUS_ACTIVE,
            'text_snapshot' => $text,
            'published_at' => now()->subDays(3),
        ], $overrides));
    }

    private function row(array $overrides = []): array
    {
        return array_merge([
            'halaman' => 'Hal. 1',
            'komentar_dosen' => '',
            'perbaikan' => 'Jawaban mahasiswa.',
            'status' => 'Sudah',
        ], $overrides);
    }

    private function pageHtml(LogbookEntry $entry, User $user): string
    {
        return $this->actingAs($user)->get(route('logbook.show', $entry))
            ->assertOk()
            ->getContent();
    }

    private function rowCommentText(string $html, int $rowIndex, string $label): string
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query(
            '//article[@data-jawaban-row="'.$rowIndex.'"]//p[normalize-space(.)="'.$label.'"]/following-sibling::p[1]'
        );
        $this->assertSame(1, $nodes->length, "Isi kartu {$label} baris {$rowIndex} tidak ditemukan.");

        return $nodes->item(0)->textContent;
    }

    /** Pertanyaan dosen pada halaman mahasiswa; '' bila barisnya tampil tanpa pertanyaan. */
    private function studentCommentText(string $html, int $rowIndex): string
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $row = '//*[@data-student-detail]//article[@data-jawaban-row="'.$rowIndex.'"]';
        $this->assertSame(1, $xpath->query($row)->length, "Baris jawaban {$rowIndex} tidak ditemukan.");
        $nodes = $xpath->query($row.'//p[normalize-space(.)="Dosen"]/following-sibling::div[1]/p[1]');
        $this->assertLessThanOrEqual(1, $nodes->length);

        return $nodes->length ? $nodes->item(0)->textContent : '';
    }

    private function exportCommentText(string $html, string $perbaikanText): string
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//table[contains(concat(" ", normalize-space(@class), " "), " data ")]//tbody/tr') as $tr) {
            $cells = $xpath->query('./td', $tr);
            if ($cells->length >= 5 && trim($cells->item(3)->textContent) === $perbaikanText) {
                return $cells->item(2)->textContent;
            }
        }

        $this->fail('Baris ekspor tidak ditemukan untuk perbaikan: '.$perbaikanText);
    }

    public function test_halaman_detail_mahasiswa_dosen_dan_penguji_menampilkan_komentar_dosen(): void
    {
        $reqExplicit = $this->makeRequest('Perbaiki tabel hasil penelitian.', $this->parent);
        $reqPoint = $this->makeRequest('Tambahkan sumber data pada bab dua.', $this->parent);

        $revision = $this->makeRevision([
            $this->row([
                'komentar_dosen' => '',
                'perbaikan' => 'Jawaban pertama.',
                'review_request_id' => $reqExplicit->id,
                'point_id' => $reqExplicit->point_id,
            ]),
            $this->row([
                'komentar_dosen' => '',
                'perbaikan' => 'Jawaban kedua.',
                'point_id' => $reqPoint->point_id,
            ]),
        ], now()->subDay());

        $htmlMhs = $this->pageHtml($revision, $this->mhs);
        $this->assertSame('Perbaiki tabel hasil penelitian.', $this->studentCommentText($htmlMhs, 0));
        $this->assertSame('Tambahkan sumber data pada bab dua.', $this->studentCommentText($htmlMhs, 1));

        $htmlDosen = $this->pageHtml($revision, $this->dosen);
        $this->assertSame('Perbaiki tabel hasil penelitian.', $this->rowCommentText($htmlDosen, 0, 'Masukan Anda'));
        $this->assertSame('Tambahkan sumber data pada bab dua.', $this->rowCommentText($htmlDosen, 1, 'Masukan Anda'));

        $htmlPenguji = $this->pageHtml($revision, $this->penguji);
        $this->assertSame('Perbaiki tabel hasil penelitian.', $this->rowCommentText($htmlPenguji, 0, 'Masukan Anda'));
        $this->assertSame('Tambahkan sumber data pada bab dua.', $this->rowCommentText($htmlPenguji, 1, 'Masukan Anda'));
    }

    public function test_komentar_spasi_saja_dianggap_kosong_dan_data_lama_tetap_dipertahankan(): void
    {
        $request = $this->makeRequest('Komentar pengganti dari snapshot.', $this->parent);
        $revision = $this->makeRevision([
            $this->row([
                'komentar_dosen' => "   \n\t ",
                'perbaikan' => 'Jawaban spasi.',
                'review_request_id' => $request->id,
            ]),
            $this->row([
                'komentar_dosen' => 'Teks lama apa adanya.',
                'perbaikan' => 'Jawaban data lama.',
                'review_request_id' => $request->id,
            ]),
            $this->row([
                'komentar_dosen' => '   ',
                'perbaikan' => 'Jawaban tanpa sumber.',
            ]),
        ], now()->subDay());

        $html = $this->pageHtml($revision, $this->mhs);
        $this->assertSame('Komentar pengganti dari snapshot.', $this->studentCommentText($html, 0));
        $this->assertSame('Teks lama apa adanya.', $this->studentCommentText($html, 1));
        $this->assertSame('', $this->studentCommentText($html, 2));
    }

    public function test_tidak_ada_sumber_permintaan_program_lain_dan_belum_terbit_tampil_strip(): void
    {
        // Program lain dengan permintaan sah milik program tersebut.
        $mhsLain = $this->makeUser('Mhs Program Lain', 'mahasiswa', ['nim' => 'LNY'.substr(md5(uniqid()), 0, 8)]);
        $taLain = MahasiswaTa::create([
            'user_id' => $mhsLain->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosenLuar->id,
            'judul_ta' => 'Judul Program Lain',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
        $parentLain = $this->makeParent($taLain, $this->dosenLuar);
        $foreignRequest = $this->makeRequest('Rahasia milik program lain.', $parentLain, [
            'author_id' => $this->dosenLuar->id,
            'author_name' => $this->dosenLuar->name,
        ]);

        $ownRequest = $this->makeRequest('Komentar program sendiri.', $this->parent);
        $unpublished = $this->makeRequest('Belum terbit jangan tampil.', $this->parent, ['published_at' => null]);

        $revision = $this->makeRevision([
            $this->row(['perbaikan' => 'Tanpa sumber sama sekali.']),
            $this->row([
                'perbaikan' => 'Menunjuk permintaan program lain.',
                'review_request_id' => $foreignRequest->id,
                'point_id' => $foreignRequest->point_id,
            ]),
            $this->row([
                'perbaikan' => 'Permintaan asing dengan poin sendiri.',
                'review_request_id' => $foreignRequest->id,
                'point_id' => $ownRequest->point_id,
            ]),
            $this->row([
                'perbaikan' => 'Permintaan belum terbit.',
                'review_request_id' => $unpublished->id,
            ]),
            $this->row([
                'perbaikan' => 'Poin permintaan belum terbit.',
                'point_id' => $unpublished->point_id,
            ]),
        ], now()->subDay());

        $html = $this->pageHtml($revision, $this->mhs);
        foreach ([0, 1, 2, 3, 4] as $index) {
            $this->assertSame('', $this->studentCommentText($html, $index), 'Baris '.$index.' harus tampil tanpa komentar.');
        }
        $this->assertStringNotContainsString('Rahasia milik program lain.', $html);
        $this->assertStringNotContainsString('Belum terbit jangan tampil.', $html);

        $export = view('exports.catatan-perbaikan', [
            'logbook' => $revision,
            'riwayat' => $revision->riwayat_perbaikan,
            'pesan' => null,
        ])->render();
        $this->assertSame('—', $this->exportCommentText($export, 'Tanpa sumber sama sekali.'));
        $this->assertSame('—', $this->exportCommentText($export, 'Menunjuk permintaan program lain.'));
        $this->assertStringNotContainsString('Rahasia milik program lain.', $export);
        $this->assertStringNotContainsString('Belum terbit jangan tampil.', $export);
    }

    public function test_pilihan_permintaan_poin_dan_explicit_serta_dua_baris_tidak_tertukar(): void
    {
        $point = LogbookReviewPoint::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'origin_entry_id' => $this->parent->id,
            'created_by' => $this->dosen->id,
        ]);
        $old = $this->makeRequestOnPoint($point, 'Komentar lama.', [
            'cycle' => 1,
            'published_at' => now()->subDays(4),
        ]);
        $beforeSubmit = $this->makeRequestOnPoint($point, 'Komentar baru sebelum kirim.', [
            'cycle' => 2,
            'published_at' => now()->subDays(3),
        ]);
        $afterSubmit = $this->makeRequestOnPoint($point, 'Komentar terbit setelah kirim.', [
            'cycle' => 3,
            'published_at' => now()->subHours(2),
        ]);
        $otherRequest = $this->makeRequest('Komentar poin lain.', $this->parent);

        $revision = $this->makeRevision([
            $this->row([
                'perbaikan' => 'Hanya point_id.',
                'point_id' => $point->id,
            ]),
            $this->row([
                'perbaikan' => 'Menyebut review_request_id lama.',
                'review_request_id' => $old->id,
                'point_id' => $point->id,
            ]),
            $this->row([
                'perbaikan' => 'Sumber poin lain.',
                'point_id' => $otherRequest->point_id,
            ]),
        ], now()->subDay());

        $html = $this->pageHtml($revision, $this->mhs);
        $this->assertSame('Komentar baru sebelum kirim.', $this->studentCommentText($html, 0));
        $this->assertSame('Komentar lama.', $this->studentCommentText($html, 1));
        $this->assertSame('Komentar poin lain.', $this->studentCommentText($html, 2));
        $this->assertStringNotContainsString('Komentar terbit setelah kirim.', $html);
        $this->assertStringNotContainsString($afterSubmit->text_snapshot, $html);
        $this->assertNotSame($this->studentCommentText($html, 0), $this->studentCommentText($html, 2));
        $this->assertNotSame((int) $old->id, (int) $beforeSubmit->id);
    }

    public function test_permintaan_pada_draf_belum_terbit_tidak_terlihat_di_dosen_maupun_mahasiswa(): void
    {
        $draft = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 2,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Draf belum terbit',
            'status' => LogbookEntry::STATUS_DRAFT,
            'submitted_at' => null,
        ]);
        $draftRequest = $this->makeRequest('Komentar dari draf belum terbit.', $draft, [
            'published_at' => now()->subDay(),
        ]);
        $revision = $this->makeRevision([
            $this->row([
                'perbaikan' => 'Jawaban menunjuk draf.',
                'review_request_id' => $draftRequest->id,
            ]),
        ], now()->subHours(2));

        $htmlDosen = $this->pageHtml($revision, $this->dosen);
        $this->assertSame('—', $this->rowCommentText($htmlDosen, 0, 'Masukan Anda'));
        $this->assertStringNotContainsString('Komentar dari draf belum terbit.', $htmlDosen);

        $htmlPenguji = $this->pageHtml($revision, $this->penguji);
        $this->assertSame('—', $this->rowCommentText($htmlPenguji, 0, 'Masukan Anda'));
        $this->assertStringNotContainsString('Komentar dari draf belum terbit.', $htmlPenguji);

        $htmlMhs = $this->pageHtml($revision, $this->mhs);
        $this->assertSame('', $this->studentCommentText($htmlMhs, 0));
        $this->assertStringNotContainsString('Komentar dari draf belum terbit.', $htmlMhs);
    }

    public function test_ekspor_memakai_teks_komentar_dosen_hasil_resolusi(): void
    {
        $requestA = $this->makeRequest('Komentar ekspor A.', $this->parent);
        $requestB = $this->makeRequest("Baris satu\nBaris <dua> & tebal", $this->parent);
        $revision = $this->makeRevision([
            $this->row([
                'perbaikan' => 'Ekspor A.',
                'review_request_id' => $requestA->id,
            ]),
            $this->row([
                'perbaikan' => 'Ekspor B.',
                'point_id' => $requestB->point_id,
            ]),
            $this->row([
                'perbaikan' => 'Ekspor C.',
                'komentar_dosen' => '   ',
                'review_request_id' => $requestA->id,
            ]),
            $this->row([
                'perbaikan' => 'Ekspor D.',
                'komentar_dosen' => 'Teks lama ekspor.',
            ]),
            $this->row([
                'perbaikan' => 'Ekspor E.',
            ]),
        ], now()->subDay());

        $export = view('exports.catatan-perbaikan', [
            'logbook' => $revision,
            'riwayat' => $revision->riwayat_perbaikan,
            'pesan' => null,
        ])->render();

        $this->assertSame('Komentar ekspor A.', $this->exportCommentText($export, 'Ekspor A.'));
        $this->assertSame("Baris satu\nBaris <dua> & tebal", $this->exportCommentText($export, 'Ekspor B.'));
        $this->assertSame('Komentar ekspor A.', $this->exportCommentText($export, 'Ekspor C.'));
        $this->assertSame('Teks lama ekspor.', $this->exportCommentText($export, 'Ekspor D.'));
        $this->assertSame('—', $this->exportCommentText($export, 'Ekspor E.'));
        $this->assertStringContainsString('Baris &lt;dua&gt; &amp; tebal', $export);
    }

    public function test_teks_di_escape_dan_baris_baru_tetap_tampil_di_halaman(): void
    {
        $text = "Baris pertama\nBaris <kedua> & \"kutip\"";
        $request = $this->makeRequest($text, $this->parent);
        $revision = $this->makeRevision([
            $this->row([
                'perbaikan' => 'Jawaban escape.',
                'review_request_id' => $request->id,
            ]),
        ], now()->subDay());

        $html = $this->pageHtml($revision, $this->mhs);
        $this->assertSame($text, $this->studentCommentText($html, 0));
        $this->assertStringContainsString('Baris &lt;kedua&gt; &amp; &quot;kutip&quot;', $html);
        $this->assertStringContainsString('student-detail-text', $html);
        $this->assertStringNotContainsString('Baris <kedua>', $html);
    }

    public function test_katalog_sumber_umpan_balik_memakai_komentar_dosen_hasil_resolusi(): void
    {
        $request = $this->makeRequest('Komentar asal katalog.', $this->parent);
        $revision = $this->makeRevision([
            $this->row([
                'perbaikan' => 'Perbaikan katalog.',
                'komentar_dosen' => '',
                'review_request_id' => $request->id,
                'dosen_reply' => 'Balasan dosen katalog.',
            ]),
        ], now()->subDay());

        $catalog = app(FeedbackSourceCatalog::class)->catalog($revision, $this->dosen);
        $source = collect($catalog['sources'])->firstWhere('kind', 'row_reply');
        $this->assertNotNull($source);
        $this->assertStringContainsString('Komentar asal katalog. → Perbaikan katalog. → Balasan dosen katalog.', $source['preview']);
        $this->assertSame('Komentar asal katalog. → Perbaikan katalog.', $source['context']);

        // Penonton tanpa hak lihat atas entri sumber tidak melihat teksnya.
        $outsider = $this->makeUser('Mhs Luar Katalog', 'mahasiswa', ['nim' => 'KTL'.substr(md5(uniqid()), 0, 8)]);
        $catalogLuar = app(FeedbackSourceCatalog::class)->catalog($revision, $outsider);
        $sourceLuar = collect($catalogLuar['sources'])->firstWhere('kind', 'row_reply');
        $this->assertNotNull($sourceLuar);
        $this->assertStringNotContainsString('Komentar asal katalog.', json_encode($catalogLuar));
    }

    public function test_jumlah_query_tidak_naik_per_baris(): void
    {
        $requests = [];
        for ($i = 0; $i < 6; $i++) {
            $requests[] = $this->makeRequest('Komentar baris '.$i.'.', $this->parent);
        }

        $revisionSatu = $this->makeRevision([
            $this->row([
                'perbaikan' => 'Satu baris.',
                'point_id' => $requests[0]->point_id,
            ]),
        ], now()->subDay());

        $rowsBanyak = [];
        for ($i = 0; $i < 6; $i++) {
            $rowsBanyak[] = $this->row([
                'halaman' => 'Hal. '.($i + 1),
                'perbaikan' => 'Banyak baris '.$i.'.',
                'point_id' => $requests[$i]->point_id,
            ]);
        }
        $revisionBanyak = $this->makeRevision($rowsBanyak, now()->subDay());

        // Pemanasan agar inisialisasi request pertama tidak mengganggu hitungan.
        $this->pageHtml($revisionSatu, $this->mhs);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->pageHtml($revisionSatu, $this->mhs);
        $queriesSatu = count(DB::getQueryLog());

        DB::flushQueryLog();
        $htmlBanyak = $this->pageHtml($revisionBanyak, $this->mhs);
        $queriesBanyak = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame('Komentar baris 0.', $this->studentCommentText($htmlBanyak, 0));
        $this->assertSame('Komentar baris 5.', $this->studentCommentText($htmlBanyak, 5));
        $this->assertLessThanOrEqual(
            $queriesSatu + 1,
            $queriesBanyak,
            "Query bertambah per baris: satu baris={$queriesSatu}, enam baris={$queriesBanyak}."
        );
    }

    public function test_komentar_tampil_utuh_saat_sama_dengan_instruction(): void
    {
        $text = "Komentar dosen utuh.\nBaris kedua tetap utuh.";
        $revision = $this->makeRevision([
            $this->row([
                'komentar_dosen' => '',
                'perbaikan' => 'Jawaban untuk komentar utuh.',
            ]),
        ], now()->subDay());
        $request = $this->makeRequest($text, $revision, ['instruction' => $text]);
        $rows = $revision->riwayat_perbaikan;
        $rows[0]['review_request_id'] = $request->id;
        $rows[0]['point_id'] = $request->point_id;
        $revision->update(['riwayat_perbaikan' => $rows]);

        $html = $this->pageHtml($revision->fresh(), $this->mhs);
        $this->assertSame($text, $this->studentCommentText($html, 0));
        $this->assertStringContainsString(e($text), $html);
        $this->assertStringNotContainsString('data-jawaban-instruction', $html);
    }

    public function test_html_di_dalam_komentar_dosen_tetap_di_escape(): void
    {
        $text = '<script>alert("xss")</script> <b>tebal</b> & "kutip"';
        $request = $this->makeRequest($text, $this->parent);
        $revision = $this->makeRevision([
            $this->row([
                'komentar_dosen' => '',
                'perbaikan' => 'Jawaban untuk komentar HTML.',
                'review_request_id' => $request->id,
            ]),
        ], now()->subDay());

        $html = $this->pageHtml($revision, $this->mhs);
        $this->assertSame($text, $this->studentCommentText($html, 0));
        $this->assertStringContainsString(e($text), $html);
        $this->assertStringNotContainsString($text, $html);
    }

    public function test_id_sumber_baris_memakai_rumus_lama(): void
    {
        $text = 'Komentar asal untuk id sumber.';
        $request = $this->makeRequest($text, $this->parent);
        $row = $this->row([
            'halaman' => '3',
            'komentar_dosen' => '',
            'perbaikan' => 'Jawaban untuk id sumber.',
            'dosen_reply' => 'Balasan dosen untuk id sumber.',
            'review_request_id' => $request->id,
        ]);
        $revision = $this->makeRevision([$row], now()->subDay());

        $oldHash = substr(sha1(json_encode([
            'entry' => (int) $revision->id,
            'index' => 0,
            'halaman' => $row['halaman'] ?? null,
            'komentar' => $row['komentar_dosen'] ?? null,
            'perbaikan' => $row['perbaikan'] ?? null,
            'reply' => trim((string) ($row['dosen_reply'] ?? '')),
        ], JSON_UNESCAPED_UNICODE)), 0, 12);
        $resolvedHash = substr(sha1(json_encode([
            'entry' => (int) $revision->id,
            'index' => 0,
            'halaman' => $row['halaman'] ?? null,
            'komentar' => $text,
            'perbaikan' => $row['perbaikan'] ?? null,
            'reply' => trim((string) ($row['dosen_reply'] ?? '')),
        ], JSON_UNESCAPED_UNICODE)), 0, 12);
        $this->assertNotSame($oldHash, $resolvedHash);

        $catalog = app(FeedbackSourceCatalog::class)->catalog($revision, $this->dosen);
        $source = collect($catalog['sources'])->firstWhere('kind', 'row_reply');
        $this->assertNotNull($source);
        $this->assertSame('row:'.$revision->id.':'.$oldHash, $source['id']);
        $this->assertSame($text.' → '.$row['perbaikan'].' → '.$row['dosen_reply'].' | Hal. 3', $source['preview']);
        $this->assertSame($text.' → '.$row['perbaikan'], $source['context']);
    }
}
