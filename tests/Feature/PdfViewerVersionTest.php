<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Versi data yang diberikan server ke halaman Buka PDF dan respons mutasi.
 */
class PdfViewerVersionTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);

        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->mhs = User::create([
            'name' => 'Mahasiswa Versi',
            'email' => 'versi-mhs-'.uniqid().'@test.com',
            'password' => bcrypt('password'),
            'nim' => 'V'.substr(md5(uniqid()), 0, 8),
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->dosen = User::create([
            'name' => 'Dosen Versi',
            'email' => 'versi-dosen-'.uniqid().'@test.com',
            'password' => bcrypt('password'),
            'nidn' => 'V'.substr(md5(uniqid()), 0, 9),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'Judul Versi',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function createDraft(): LogbookEntry
    {
        $response = $this->actingAs($this->mhs)->postJson(route('logbook.store'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik Versi',
            'lampiran' => UploadedFile::fake()->create('versi.pdf', 100, 'application/pdf'),
        ])->assertOk();

        return LogbookEntry::findOrFail($response->json('entry_id'));
    }

    private function annotationPayload(LogbookEntry $entry, array $extra = []): array
    {
        $fresh = $entry->fresh();

        return array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Catatan versi.',
            'page_number' => 1,
            'pos_x' => 0.1,
            'pos_y' => 0.2,
            'x2' => 0.3,
            'y2' => 0.4,
            'content_version' => (int) $fresh->content_version,
            'file_version' => (int) $fresh->file_version,
        ], $extra);
    }

    public function test_viewer_dan_daftar_komentar_memberi_versi_awal(): void
    {
        $draft = $this->createDraft();
        $draft->update(['content_version' => 3, 'file_version' => 2]);

        $view = $this->actingAs($this->mhs)->get(route('logbook.pdf-viewer', $draft));
        $view->assertOk();
        $view->assertSee('contentVersion: 3', false);
        $view->assertSee('fileVersion: 2', false);

        $list = $this->actingAs($this->mhs)->getJson(route('logbook.pdf.comments', [
            'logbook' => $draft,
            'type' => PdfComment::FILE_TYPE_DRAFT,
        ]));
        $list->assertOk()
            ->assertHeader('X-Content-Version', '3')
            ->assertHeader('X-File-Version', '2');
    }

    public function test_respons_simpan_ubah_balas_selesai_hapus_membawa_versi(): void
    {
        $draft = $this->createDraft();

        $store = $this->actingAs($this->mhs)->postJson(
            route('logbook.pdf.store-comment', $draft),
            $this->annotationPayload($draft)
        )->assertCreated();
        $commentId = $store->json('id');
        $draft->refresh();
        $store->assertJson([
            'content_version' => (int) $draft->content_version,
            'file_version' => (int) $draft->file_version,
        ]);
        $this->assertGreaterThan(1, (int) $draft->content_version);

        $update = $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $commentId), [
            'comment' => 'Catatan versi diubah.',
            'content_version' => (int) $draft->content_version,
            'file_version' => (int) $draft->file_version,
        ])->assertOk();
        $draft->refresh();
        $update->assertJson([
            'content_version' => (int) $draft->content_version,
            'file_version' => (int) $draft->file_version,
        ]);

        $reply = $this->actingAs($this->mhs)->postJson(route('pdf-comments.reply', $commentId), [
            'reply' => 'Tanggapan versi.',
        ])->assertOk();
        $draft->refresh();
        $reply->assertJson([
            'content_version' => (int) $draft->content_version,
            'file_version' => (int) $draft->file_version,
        ]);

        $resolve = $this->actingAs($this->mhs)->postJson(route('pdf-comments.resolve', $commentId))->assertOk();
        $draft->refresh();
        $resolve->assertJson([
            'content_version' => (int) $draft->content_version,
            'file_version' => (int) $draft->file_version,
        ]);

        $destroy = $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $commentId), [
            'content_version' => (int) $draft->content_version,
            'file_version' => (int) $draft->file_version,
        ])->assertOk();
        $draft->refresh();
        $destroy->assertJson([
            'content_version' => (int) $draft->content_version,
            'file_version' => (int) $draft->file_version,
        ]);
    }

    public function test_server_tetap_mewajibkan_versi_pada_draf_berversi_lebih_dari_satu(): void
    {
        $draft = $this->createDraft();
        $draft->update(['content_version' => 2, 'file_version' => 2]);

        $this->actingAs($this->mhs)->postJson(route('logbook.pdf.store-comment', $draft), [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Tanpa versi.',
            'page_number' => 1,
            'pos_x' => 0.1,
            'pos_y' => 0.2,
            'x2' => 0.3,
            'y2' => 0.4,
        ])->assertStatus(409)->assertJson([
            'ok' => false,
            'conflict' => true,
            'content_version' => 2,
            'file_version' => 2,
        ]);
    }
}
