<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Support\Logbook\ReviewWorkspacePresenter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReviewNotesPanelTest extends TestCase
{
    use DatabaseTransactions;

    private User $mahasiswa;

    private User $dosen;

    private LogbookEntry $entry;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->mahasiswa = User::create([
            'name' => 'Mhs Panel Catatan',
            'email' => 'mhs-panel-catatan-'.uniqid().'@t.test',
            'password' => bcrypt('password'),
            'nim' => 'NIM'.substr(md5(uniqid()), 0, 8),
            'whatsapp' => '6281234567890',
            'registration_status' => 'active',
        ]);
        $this->mahasiswa->assignRole('mahasiswa');

        $this->dosen = User::create([
            'name' => 'Dosen Panel Catatan',
            'email' => 'dosen-panel-catatan-'.uniqid().'@t.test',
            'password' => bcrypt('password'),
            'nidn' => 'NIDN'.substr(md5(uniqid()), 0, 10),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $ta = MahasiswaTa::create([
            'user_id' => $this->mahasiswa->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'target_sesi' => 7,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
        ]);

        $this->entry = LogbookEntry::create([
            'mahasiswa_ta_id' => $ta->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'dosen_id' => $this->dosen->id,
            'topik' => 'Bimbingan panel catatan',
            'progres_kendala' => 'Uji panel catatan.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);
    }

    private function otherDosen(): User
    {
        $user = User::create([
            'name' => 'Dosen Lain Catatan',
            'email' => 'dosen-lain-catatan-'.uniqid().'@t.test',
            'password' => bcrypt('password'),
        ]);
        $user->assignRole('dosen');

        return $user;
    }

    private function naturalVersionedSubmittedEntry(int $fileVersion = 1): LogbookEntry
    {
        Storage::fake('local');
        Notification::fake();

        $created = $this->actingAs($this->mahasiswa)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Panel catatan versi alami',
            'progres_kendala' => 'Versi alami lewat aksi aplikasi.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => UploadedFile::fake()->create('panel-catatan.pdf', 100, 'application/pdf'),
        ])->assertCreated();
        $entry = LogbookEntry::findOrFail($created->json('entry_id'));

        for ($i = 1; $i < $fileVersion; $i++) {
            $before = $entry->fresh();
            $this->actingAs($this->mahasiswa)->put(route('logbook.update', $entry), [
                'tanggal_bimbingan' => now()->toDateString(),
                'topik' => 'Panel catatan versi alami',
                'content_version' => (int) $before->content_version,
                'file_version' => (int) $before->file_version,
                'lampiran' => UploadedFile::fake()->create('panel-catatan-v'.($i + 1).'.pdf', 100, 'application/pdf'),
            ])->assertRedirect();
        }

        $before = $entry->fresh();
        $this->actingAs($this->mahasiswa)->postJson(route('logbook.pdf.store-comment', $entry), [
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Catatan versi awal.',
            'page_number' => 2,
            'pos_x' => 0.1,
            'pos_y' => 0.2,
            'x2' => 0.3,
            'y2' => 0.4,
            'content_version' => (int) $before->content_version,
            'file_version' => (int) $before->file_version,
        ])->assertCreated();
        $entry = $entry->fresh();
        $this->assertGreaterThan(1, (int) $entry->content_version);

        $this->actingAs($this->mahasiswa)->postJson(route('logbook.submit', $entry), [
            'content_version' => (int) $entry->content_version,
            'file_version' => (int) $entry->file_version,
            'confirm_new_despite_revision' => 1,
        ])->assertOk();

        return $entry->fresh();
    }

    public function test_presenter_menyediakan_url_dan_izin_catatan_untuk_reviewer(): void
    {
        $entry = $this->naturalVersionedSubmittedEntry(2);
        $this->assertSame(2, (int) $entry->file_version);
        $this->assertGreaterThan(1, (int) $entry->content_version);

        $config = app(ReviewWorkspacePresenter::class)->config($entry, $this->dosen, 'detail');

        $this->assertSame(
            route('logbook.pdf.comments', ['logbook' => $entry->id, 'type' => 'draft', 'file_version' => 2]),
            $config['urls']['comments']
        );
        $this->assertSame(url('/pdf-comments/{id}'), $config['urls']['commentUpdate']);
        $this->assertSame(url('/pdf-comments/{id}'), $config['urls']['commentDelete']);
        $this->assertSame(url('/pdf-comments/{id}/reply'), $config['urls']['commentReply']);
        $this->assertSame(url('/pdf-comments/{id}/resolve'), $config['urls']['commentResolve']);

        $this->assertTrue($config['permissions']['isReviewer']);
        $this->assertTrue($config['permissions']['canReply']);
        $this->assertTrue($config['permissions']['canResolve']);
        $this->assertTrue($config['permissions']['canDelete']);
        $this->assertFalse($config['permissions']['canEdit']);
    }

    public function test_non_reviewer_tidak_mendapat_izin_aksi_catatan(): void
    {
        $config = app(ReviewWorkspacePresenter::class)->config($this->entry, $this->otherDosen(), 'detail');

        $this->assertFalse($config['permissions']['isReviewer']);
        $this->assertFalse($config['permissions']['canReply']);
        $this->assertFalse($config['permissions']['canResolve']);
        $this->assertFalse($config['permissions']['canDelete']);
        $this->assertFalse($config['permissions']['canEdit']);
    }

    public function test_aksi_dosen_pada_catatan_berhasil_saat_content_version_lebih_dari_satu(): void
    {
        $entry = $this->naturalVersionedSubmittedEntry();
        $this->assertGreaterThan(1, (int) $entry->content_version);
        $this->assertSame(1, (int) $entry->file_version);

        $comment = PdfComment::create([
            'logbook_entry_id' => $entry->id,
            'user_id' => $this->dosen->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 2,
            'comment' => 'Catatan dosen tanpa penilaian.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'file_version' => 1,
        ]);

        $this->actingAs($this->dosen)
            ->postJson(route('pdf-comments.reply', $comment), ['reply' => 'Tanggapan dosen.'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->actingAs($this->dosen)
            ->postJson(route('pdf-comments.resolve', $comment))
            ->assertOk()
            ->assertJsonPath('resolution_status', PdfComment::STATUS_RESOLVED);

        $current = $entry->fresh();
        $this->actingAs($this->dosen)
            ->deleteJson(route('pdf-comments.destroy', $comment), [
                'content_version' => (int) $current->content_version,
                'file_version' => (int) $current->file_version,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertNull(PdfComment::find($comment->id));
    }

    public function test_dosen_tidak_dapat_menghapus_bukti_milik_mahasiswa(): void
    {
        $entry = $this->entry;
        $comment = PdfComment::create([
            'logbook_entry_id' => $entry->id,
            'user_id' => $this->mahasiswa->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 2,
            'comment' => 'Bukti mahasiswa.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'file_version' => (int) ($entry->file_version ?? 1),
        ]);

        $this->actingAs($this->dosen)
            ->deleteJson(route('pdf-comments.destroy', $comment), [
                'content_version' => (int) ($entry->content_version ?? 1),
                'file_version' => (int) ($entry->file_version ?? 1),
            ])
            ->assertForbidden();

        $this->assertNotNull(PdfComment::find($comment->id));
    }
}
