<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Support\Logbook\ReviewWorkspacePresenter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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

    public function test_presenter_menyediakan_url_dan_izin_catatan_untuk_reviewer(): void
    {
        $entry = $this->entry;
        $entry->update(['file_version' => 2, 'content_version' => 3]);

        $config = app(ReviewWorkspacePresenter::class)->config($entry->fresh(), $this->dosen, 'detail');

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
        $entry = $this->entry;
        $entry->update(['content_version' => 4, 'file_version' => 1]);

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

        $this->actingAs($this->dosen)
            ->deleteJson(route('pdf-comments.destroy', $comment), [
                'content_version' => 4,
                'file_version' => 1,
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
