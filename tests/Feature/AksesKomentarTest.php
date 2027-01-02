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
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Akses silang pada catatan PDF: siapa boleh membaca, menambah, menandai, dan menghapus. */
class AksesKomentarTest extends TestCase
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

        $this->dosen = $this->makeUser('Dosen Otomatis', 'dosen', ['nidn' => 'AUTO'.substr(md5(uniqid()), 0, 8)]);
        $this->dosen2 = $this->makeUser('Dosen Lain Otomatis', 'dosen', ['nidn' => 'AUTO'.substr(md5(uniqid()), 0, 8)]);
        $this->mhs = $this->makeUser('Mhs Otomatis', 'mahasiswa', ['nim' => 'AUTO'.substr(md5(uniqid()), 0, 8)]);
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'judul_ta' => 'Judul Otomatis',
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

    private function makeSubmittedLogbook(string $topik = 'Topik Otomatis', int $page = 12): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Ringkasan awal.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf(),
        ])->assertCreated();
        $entry = LogbookEntry::findOrFail($res->json('entry_id'));

        $this->annotate($entry, $this->mhs, 'Pertanyaan mahasiswa awal.', $page);

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry->id), array_merge([
            'confirm_new_despite_revision' => 1,
        ], $this->versions($entry)))->assertOk();

        $fresh = $entry->fresh();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $fresh->status);

        return $fresh;
    }


    private function dosenTanpaHubungan(): User
    {
        return $this->makeUser('Dosen Luar', 'dosen', ['nidn' => 'L'.substr(md5(uniqid()), 0, 10)]);
    }

    private function dosenDenganProgramLain(): User
    {
        $dosen = $this->dosenTanpaHubungan();
        $mhs = $this->makeUser('Mhs Lain', 'mahasiswa', ['nim' => 'L'.substr(md5(uniqid()), 0, 10)]);
        MahasiswaTa::create(['user_id' => $mhs->id, 'jenis' => MahasiswaTa::JENIS_TA, 'pembimbing_1_id' => $dosen->id,
            'judul_ta' => 'Program lain', 'status_ta' => MahasiswaTa::STATUS_AKTIF, 'fase' => 'proposal', 'target_sesi' => 7]);

        return $dosen;
    }

    /** Rekan segrup pembimbing 1: boleh melihat entri, tetapi bukan pesertanya. */
    private function rekanSegrup(): User
    {
        $rekan = $this->dosenTanpaHubungan();
        $univ = \App\Models\University::create(['name' => 'Univ Uji '.uniqid()]);
        $grup = \App\Models\Group::create(['name' => 'Grup '.uniqid(), 'university_id' => $univ->id]);
        foreach ([$this->dosen, $rekan] as $anggota) {
            \Illuminate\Support\Facades\DB::table('group_members')->insert([
                'group_id' => $grup->id, 'user_id' => $anggota->id, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $rekan;
    }

    private function catatan(LogbookEntry $e, ?User $dosen = null, string $teks = 'Draf pembimbing 1.'): PdfComment
    {
        return PdfComment::findOrFail((int) $this->annotate($e, $dosen ?? $this->dosen, $teks)['id']);
    }

    private function daftar(LogbookEntry $e, User $user): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->getJson(route('logbook.pdf.comments', ['logbook' => $e->id, 'type' => 'draft']));
    }

    private function tambah(LogbookEntry $e, User $user): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->postJson(route('logbook.pdf.store-comment', $e->id), [
            'file_type' => PdfComment::FILE_TYPE_DRAFT, 'comment' => 'Sisipan.', 'page_number' => 1,
            'pos_x' => 0.1, 'pos_y' => 0.1, 'x2' => 0.2, 'y2' => 0.2,
        ] + $this->versions($e));
    }

    public function test_dosen_tanpa_hubungan_tidak_bisa_masuk(): void
    {
        $e = $this->makeSubmittedLogbook();
        $c = $this->catatan($e);
        $jumlah = $e->comments()->count();

        foreach ([$this->dosenTanpaHubungan(), $this->dosenDenganProgramLain()] as $luar) {
            $this->assertFalse($luar->hasDirectRelation($this->dosen));
            $this->actingAs($luar)->get(route('logbook.show', $e))->assertForbidden();
            $this->actingAs($luar)->get(route('logbook.pdf-viewer', $e->id))->assertForbidden();
            $this->actingAs($luar)->get(route('logbook.pdf.burn', ['logbook' => $e->id, 'type' => 'draft']))->assertForbidden();
            $this->daftar($e, $luar)->assertForbidden();
            $this->tambah($e, $luar)->assertForbidden();
            $this->actingAs($luar)->postJson(route('pdf-comments.resolve', $c))->assertForbidden();
            $this->actingAs($luar)->deleteJson(route('pdf-comments.destroy', $c))->assertForbidden();
        }
        $this->assertSame($jumlah, $e->comments()->count());
    }

    public function test_dosen_satu_program_atau_segrup_tetap_berhubungan(): void
    {
        $this->assertTrue($this->dosen->hasDirectRelation($this->dosen2));
        $this->assertTrue($this->rekanSegrup()->hasDirectRelation($this->dosen));
    }

    public function test_rekan_segrup_hanya_membaca_yang_sudah_terbit(): void
    {
        $e = $this->makeSubmittedLogbook();
        $draf = $this->catatan($e);
        $draf->replies()->create(['user_id' => $this->dosen->id, 'body' => 'Balasan draf.', 'published_at' => null]);
        $terbit = $this->catatan($e, null, 'Sudah terbit.');
        $terbit->forceFill(['published_at' => now()])->save();
        $terbit->replies()->create(['user_id' => $this->dosen->id, 'body' => 'Balasan rahasia.', 'published_at' => null]);
        $rekan = $this->rekanSegrup();

        $lihat = $this->daftar($e, $rekan)->assertOk();
        $this->assertSame(['Pertanyaan mahasiswa awal.', 'Sudah terbit.'], collect($lihat->json())->pluck('comment')->all());
        $this->assertStringNotContainsString('Balasan rahasia.', $lihat->getContent());
        $this->tambah($e, $rekan)->assertForbidden();
        $this->actingAs($rekan)->get(route('logbook.show', $e))->assertOk()->assertDontSee('Draf pembimbing 1.')->assertDontSee('Balasan draf.');
        $this->actingAs($rekan)->get(route('logbook.pdf-viewer', $e->id))->assertOk()->assertSee('readOnly: true', false);
    }

    public function test_peserta_entri_tetap_membaca_draf_dan_menambah_catatan(): void
    {
        $e = $this->makeSubmittedLogbook();
        $this->catatan($e);
        $penguji = $this->dosenTanpaHubungan();
        $this->ta->update(['penguji_1_id' => $penguji->id]);

        foreach ([$this->dosen, $this->dosen2, $penguji] as $peserta) {
            $this->assertContains('Draf pembimbing 1.', collect($this->daftar($e->fresh(), $peserta)->assertOk()->json())->pluck('comment'));
            $this->tambah($e->fresh(), $peserta)->assertCreated();
        }
        // Draf dosen tetap tidak terlihat mahasiswa; hanya catatannya sendiri.
        $this->assertSame(['Pertanyaan mahasiswa awal.'], collect($this->daftar($e, $this->mhs)->assertOk()->json())->pluck('comment')->all());
    }

    public function test_dosen_lain_tidak_bisa_menandai_atau_menghapus_catatan_dosen(): void
    {
        $e = $this->makeSubmittedLogbook();
        $c = $this->catatan($e);

        $this->actingAs($this->dosen2)->postJson(route('pdf-comments.resolve', $c))->assertForbidden();
        $this->actingAs($this->dosen2)->deleteJson(route('pdf-comments.destroy', $c), $this->versions($e))->assertForbidden();
        $this->assertSame(1, $this->project($e, $this->dosen)['review']['request_count']);

        $this->actingAs($this->dosen)->postJson(route('pdf-comments.resolve', $c))->assertOk();
        $this->actingAs($this->dosen)->deleteJson(route('pdf-comments.destroy', $c), $this->versions($e))->assertOk();
    }

    public function test_data_penulis_catatan_hanya_nama_dan_id(): void
    {
        $e = $this->makeSubmittedLogbook();
        $baru = $this->tambah($e, $this->dosen)->assertCreated()->json('user');
        $daftar = collect($this->daftar($e, $this->dosen2)->assertOk()->json())->last()['user'];
        foreach ([$baru, $daftar] as $user) {
            $this->assertSame(['id', 'name'], array_keys($user));
        }
    }

    public function test_aturan_kueri_sama_dengan_aturan_policy(): void
    {
        $e = $this->makeSubmittedLogbook();
        $penguji = $this->dosenTanpaHubungan();
        $this->ta->update(['penguji_2_id' => $penguji->id]);
        $policy = app(\App\Policies\LogbookEntryPolicy::class);

        foreach ([$this->dosen, $this->dosen2, $penguji, $this->dosenTanpaHubungan(), $this->dosenDenganProgramLain()] as $dosen) {
            $this->assertSame(
                $policy->assignedDosen($dosen, $e->fresh()),
                LogbookEntry::assignedTo($dosen->id)->whereKey($e->id)->exists(),
                $dosen->name
            );
        }
    }

    public function test_audit_menampilkan_catatan_dosen_luar(): void
    {
        $e = $this->makeSubmittedLogbook();
        $this->catatan($e);
        $this->artisan('logbook:audit-catatan-dosen')
            ->expectsOutput('Tidak ada catatan dari dosen di luar peserta entri.')->assertSuccessful();

        $luar = $this->dosenTanpaHubungan();
        $e->comments()->create(['user_id' => $luar->id, 'file_type' => PdfComment::FILE_TYPE_DRAFT, 'page_number' => 1, 'comment' => 'Dari luar.']);
        $jumlah = $e->comments()->count();
        $this->artisan('logbook:audit-catatan-dosen')->expectsOutputToContain('Dosen Luar')->assertSuccessful();
        $this->assertSame($jumlah, $e->comments()->count());
    }
}
