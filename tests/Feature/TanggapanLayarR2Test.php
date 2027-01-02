<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Services\Logbook\LogbookEvidenceService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TanggapanLayarR2Test extends TestCase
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
            'name' => 'Dosen R2 '.$suffix,
            'email' => 'r2-dosen-'.$suffix.'@test.com',
            'password' => bcrypt('password'),
            'nidn' => 'R2D'.$suffix,
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->mhs = User::create([
            'name' => 'Mhs R2 '.$suffix,
            'email' => 'r2-mhs-'.$suffix.'@test.com',
            'password' => bcrypt('password'),
            'nim' => 'R2M'.$suffix,
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul R2 '.$suffix,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function createDraft(string $topik = 'Draf format lama'): LogbookEntry
    {
        $response = $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'lampiran' => UploadedFile::fake()->create('draft.pdf', 100, 'application/pdf'),
        ])->assertOk();

        return LogbookEntry::findOrFail($response->json('entry_id'));
    }

    private function versionsFor(LogbookEntry $entry): array
    {
        $fresh = $entry->fresh();

        return [
            'content_version' => (int) ($fresh->content_version ?? 1),
            'file_version' => (int) ($fresh->file_version ?? 1),
        ];
    }

    private function makeComment(
        LogbookEntry $entry,
        string $text = 'Catatan lampau.',
        int $page = 1,
        ?User $user = null,
        ?int $fileVersion = null
    ): PdfComment {
        return $entry->comments()->create([
            'user_id' => ($user ?? $this->mhs)->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'file_version' => $fileVersion,
            'page_number' => $page,
            'comment' => $text,
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
    }

    private function legacyRow(PdfComment $annotation, array $overrides = []): array
    {
        return array_merge([
            'halaman' => 'Hal. '.($annotation->page_number ?: 1),
            'komentar_dosen' => 'Perbaiki bagian ini.',
            'perbaikan' => (string) $annotation->comment,
            'status' => 'Sudah',
            'komentar_comment_id' => $annotation->id,
        ], $overrides);
    }

    private function service(): LogbookEvidenceService
    {
        return app(LogbookEvidenceService::class);
    }

    public function test_kartu_format_lama_dianggap_terhubung_di_public_row_dan_public_rows(): void
    {
        $draft = $this->createDraft('Draf kartu lama');
        $ann = $this->makeComment($draft, 'Catatan anotasi lama.', 2);

        $row = $this->legacyRow($ann, ['perbaikan' => 'Tanggapan berbeda dari anotasi.']);

        // publicRow tanpa entri tidak menebak tautan lama.
        $noEntry = $this->service()->publicRow($row);
        $this->assertNull($noEntry['anotasi_comment_id']);
        $this->assertSame($ann->id, $noEntry['komentar_comment_id']);
        $this->assertSame('none', $noEntry['tautan_status']);
        $this->assertFalse($noEntry['tautan_valid']);
        $this->assertNull($noEntry['anotasi_text']);
        $this->assertFalse($noEntry['konflik_teks']);

        $public = $this->service()->publicRow($row, $draft);
        $this->assertSame($ann->id, $public['anotasi_comment_id']);
        $this->assertNull($public['komentar_comment_id']);
        $this->assertSame('sah', $public['tautan_status']);
        $this->assertTrue($public['tautan_valid']);
        $this->assertFalse($public['perlu_anotasi']);
        $this->assertSame('Catatan anotasi lama.', $public['anotasi_text']);
        $this->assertTrue($public['konflik_teks']);

        $sameText = $this->legacyRow($ann, ['anotasi_comment_id' => null]);
        $publicSame = $this->service()->publicRow($sameText, $draft);
        $this->assertSame($ann->id, $publicSame['anotasi_comment_id']);
        $this->assertNull($publicSame['komentar_comment_id']);
        $this->assertSame('sah', $publicSame['tautan_status']);
        $this->assertFalse($publicSame['konflik_teks']);

        $viaRows = $this->service()->publicRows($draft, [$row]);
        $this->assertCount(1, $viaRows);
        $this->assertSame($ann->id, $viaRows[0]['anotasi_comment_id']);
        $this->assertNull($viaRows[0]['komentar_comment_id']);
        $this->assertSame('sah', $viaRows[0]['tautan_status']);
        $this->assertSame('Catatan anotasi lama.', $viaRows[0]['anotasi_text']);
        $this->assertTrue($viaRows[0]['konflik_teks']);
    }

    public function test_komentar_dosen_tetap_sumber_komentar_dosen_bukan_anotasi(): void
    {
        $draft = $this->createDraft('Draf komentar dosen');
        $dosenComment = $this->makeComment($draft, 'Komentar dosen.', 1, $this->dosen);

        $row = $this->legacyRow($dosenComment);

        $public = $this->service()->publicRow($row, $draft);
        $this->assertNull($public['anotasi_comment_id']);
        $this->assertSame($dosenComment->id, $public['komentar_comment_id']);
        $this->assertSame('none', $public['tautan_status']);
        $this->assertFalse($public['tautan_valid']);
        $this->assertTrue($public['perlu_anotasi']);
        $this->assertNull($public['anotasi_text']);
        $this->assertFalse($public['konflik_teks']);

        $viaRows = $this->service()->publicRows($draft, [$row]);
        $this->assertNull($viaRows[0]['anotasi_comment_id']);
        $this->assertSame($dosenComment->id, $viaRows[0]['komentar_comment_id']);
        $this->assertSame('none', $viaRows[0]['tautan_status']);
    }

    public function test_fallback_menolak_anotasi_versi_lama_entri_lain_atau_orang_lain(): void
    {
        $draft = $this->createDraft('Draf fallback tidak sah');

        $oldVersion = $this->makeComment($draft, 'Versi berkas lama.', 1, $this->mhs, 2);

        $otherEntry = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 99,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Entri lain fallback',
            'status' => LogbookEntry::STATUS_DRAFT,
        ]);
        $otherEntryAnn = $this->makeComment($otherEntry, 'Anotasi entri lain.', 1);

        $otherUser = User::create([
            'name' => 'Mahasiswa Lain R2',
            'email' => 'r2-lain-'.uniqid().'@test.com',
            'password' => bcrypt('password'),
            'nim' => 'R2L'.substr(md5(uniqid()), 0, 6),
            'registration_status' => 'active',
        ]);
        $otherUser->assignRole('mahasiswa');
        $otherPerson = $this->makeComment($draft, 'Anotasi orang lain.', 1, $otherUser);

        foreach ([$oldVersion, $otherEntryAnn, $otherPerson] as $bad) {
            $row = $this->legacyRow($bad);
            $public = $this->service()->publicRow($row, $draft);
            $this->assertNull($public['anotasi_comment_id'], 'Anotasi tidak sah #'.$bad->id);
            $this->assertSame($bad->id, $public['komentar_comment_id']);
            $this->assertSame('none', $public['tautan_status']);
            $this->assertFalse($public['tautan_valid']);
            $this->assertNull($public['anotasi_text']);
            $this->assertFalse($public['konflik_teks']);

            $viaRows = $this->service()->publicRows($draft, [$row]);
            $this->assertNull($viaRows[0]['anotasi_comment_id'], 'publicRows anotasi tidak sah #'.$bad->id);
            $this->assertSame('none', $viaRows[0]['tautan_status']);
            $this->assertSame($bad->id, $viaRows[0]['komentar_comment_id']);
        }
    }

    public function test_baris_yang_sudah_punya_anotasi_comment_id_tidak_tertimpa_fallback(): void
    {
        $draft = $this->createDraft('Draf sudah tertaut');
        $annA = $this->makeComment($draft, 'Anotasi A.', 1);
        $annB = $this->makeComment($draft, 'Anotasi B.', 2);

        $rowA = $this->legacyRow($annB, [
            'anotasi_comment_id' => $annA->id,
            'perbaikan' => 'Isi A.',
        ]);
        $publicA = $this->service()->publicRow($rowA, $draft);
        $this->assertSame($annA->id, $publicA['anotasi_comment_id']);
        $this->assertSame($annB->id, $publicA['komentar_comment_id']);
        $this->assertSame('sah', $publicA['tautan_status']);
        $this->assertSame('Anotasi A.', $publicA['anotasi_text']);
        $this->assertTrue($publicA['konflik_teks']);

        $rowMissing = $this->legacyRow($annB, ['anotasi_comment_id' => 999999]);
        $publicMissing = $this->service()->publicRow($rowMissing, $draft);
        $this->assertSame(999999, $publicMissing['anotasi_comment_id']);
        $this->assertSame($annB->id, $publicMissing['komentar_comment_id']);
        $this->assertSame('hilang', $publicMissing['tautan_status']);
        $this->assertFalse($publicMissing['tautan_valid']);
        $this->assertNull($publicMissing['anotasi_text']);
        $this->assertFalse($publicMissing['konflik_teks']);
    }

    public function test_public_rows_memuat_komentar_sekali_tanpa_query_per_baris(): void
    {
        $draft = $this->createDraft('Draf tanpa N+1');
        $rows = [];
        for ($i = 1; $i <= 5; $i++) {
            $ann = $this->makeComment($draft, 'Anotasi banyak '.$i.'.', $i);
            $rows[] = $this->legacyRow($ann);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $public = $this->service()->publicRows($draft->fresh(), $rows);
        $queries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn ($sql) => str_contains((string) $sql, 'pdf_comments'))
            ->values();
        DB::disableQueryLog();

        $this->assertCount(5, $public);
        $commentQueries = $queries->filter(fn ($sql) => ! str_contains((string) $sql, 'update ') && ! str_contains((string) $sql, 'insert '))->count();
        $this->assertSame(1, $commentQueries, 'Komentar harus dimuat sekaligus: '.$queries->implode(' | '));
        foreach ($public as $row) {
            $this->assertSame('sah', $row['tautan_status']);
            $this->assertNull($row['komentar_comment_id']);
        }
    }

    public function test_putaran_penuh_kartu_lama_disimpan_ulang_lewat_rute_lalu_dikirim_tanpa_ganda(): void
    {
        $topik = 'Draf putaran penuh';
        $draft = $this->createDraft($topik);
        $ann1 = $this->makeComment($draft, 'Bukti lama satu.', 1);
        $ann2 = $this->makeComment($draft, 'Bukti lama dua.', 2);

        $draft->update(['riwayat_perbaikan' => [
            $this->legacyRow($ann1),
            $this->legacyRow($ann2),
        ]]);

        $publicRows = $this->service()->publicRows($draft->fresh());
        $this->assertCount(2, $publicRows);
        $this->assertEqualsCanonicalizing(
            [$ann1->id, $ann2->id],
            array_map(fn ($row) => $row['anotasi_comment_id'], $publicRows)
        );
        foreach ($publicRows as $row) {
            $this->assertNull($row['komentar_comment_id']);
            $this->assertSame('sah', $row['tautan_status']);
        }

        $this->actingAs($this->mhs)->put(route('logbook.update', $draft), [
            ...$this->versionsFor($draft),
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'riwayat_perbaikan' => $publicRows,
        ])->assertRedirect();

        $saved = $draft->fresh()->riwayat_perbaikan;
        $this->assertCount(2, $saved);
        $this->assertEqualsCanonicalizing(
            [$ann1->id, $ann2->id],
            array_map(fn ($row) => (int) ($row['anotasi_comment_id'] ?? 0), $saved)
        );
        foreach ($saved as $row) {
            $this->assertEmpty($row['komentar_comment_id'] ?? null);
        }

        $this->actingAs($this->mhs)->post(route('logbook.submit', $draft), $this->versionsFor($draft))->assertRedirect();

        $final = $draft->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $final->status);
        $this->assertCount(2, $final->riwayat_perbaikan);
        $this->assertEqualsCanonicalizing(
            [$ann1->id, $ann2->id],
            array_map(fn ($row) => (int) ($row['anotasi_comment_id'] ?? 0), $final->riwayat_perbaikan)
        );
    }
}
