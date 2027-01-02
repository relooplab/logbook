<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Support\Logbook\StudentWorkspacePresenter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Panel Catatan ruang mahasiswa: presenter menyediakan penanda pemilik
 * program untuk membatasi balas/tandai selesai sesuai server (anggota
 * kelompok bukan pemilik program mendapat 403).
 */
class StudentNotesPanelTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;

    private User $member;

    private User $dosen;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        Storage::fake('local');
        foreach (['admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $suffix = substr(md5(uniqid('', true)), 0, 8);

        $this->dosen = User::create([
            'name' => 'Dosen Panel Catatan',
            'email' => "panel-dosen-{$suffix}@test.com",
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nidn' => 'PN'.$suffix,
        ]);
        $this->dosen->assignRole('dosen');

        $this->owner = User::create([
            'name' => 'Pemilik Program',
            'email' => "panel-owner-{$suffix}@test.com",
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => 'PO'.$suffix,
        ]);
        $this->owner->assignRole('mahasiswa');

        $this->member = User::create([
            'name' => 'Anggota Kelompok',
            'email' => "panel-member-{$suffix}@test.com",
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => 'PM'.$suffix,
        ]);
        $this->member->assignRole('mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->owner->id,
            'jenis' => MahasiswaTa::JENIS_KP,
            'pembimbing_1_id' => $this->dosen->id,
            'tempat_kp' => 'PT Panel Catatan',
            'judul_ta' => 'Panel Catatan',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'pelaksanaan',
            'target_sesi' => 7,
        ]);
        DB::table('mahasiswa_ta_members')->insert([
            'mahasiswa_ta_id' => $this->ta->id,
            'user_id' => $this->member->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeEntry(): LogbookEntry
    {
        return LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Topik panel catatan',
            'progres_kendala' => 'Ringkasan.',
            'status' => LogbookEntry::STATUS_DRAFT,
            'lampiran_path' => 'lampiran/1/panel.pdf',
            'lampiran_original_name' => 'panel.pdf',
            'file_version' => 1,
            'content_version' => 1,
        ]);
    }

    private function addComment(LogbookEntry $entry, User $user, string $text, string $status = PdfComment::STATUS_OPEN): PdfComment
    {
        return $entry->comments()->create([
            'user_id' => $user->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => $text,
            'pos_x' => 0.1,
            'pos_y' => 0.2,
            'x2' => 0.4,
            'y2' => 0.3,
            'resolution_status' => $status,
            'is_resolved' => $status === PdfComment::STATUS_RESOLVED,
            'file_version' => 1,
        ]);
    }

    public function test_presenter_menandai_pemilik_program_dan_anggota_kelompok(): void
    {
        $entry = $this->makeEntry();

        $ownerConfig = app(StudentWorkspacePresenter::class)->configFor($entry->fresh(), $this->owner);
        $memberConfig = app(StudentWorkspacePresenter::class)->configFor($entry->fresh(), $this->member);

        $this->assertTrue($ownerConfig['isProgramOwner']);
        $this->assertFalse($memberConfig['isProgramOwner']);
        $this->assertTrue($memberConfig['canEdit']);
        $this->assertTrue($ownerConfig['canEdit']);
        $this->assertStringContainsString('/logbook/'.$entry->id, $ownerConfig['viewer']['urls']['update']);
        $this->assertStringNotContainsString('/edit', $ownerConfig['viewer']['urls']['update']);
    }

    public function test_anggota_kelompok_ditolak_server_untuk_balas_dan_tandai_selesai(): void
    {
        $entry = $this->makeEntry();
        $ownerNote = $this->addComment($entry, $this->owner, 'Catatan pemilik.');
        $dosenNote = $this->addComment($entry, $this->dosen, 'Catatan dosen.');

        $this->actingAs($this->member)
            ->postJson(route('pdf-comments.reply', $ownerNote), ['reply' => 'Balasan anggota.'])
            ->assertForbidden();
        $this->actingAs($this->member)
            ->postJson(route('pdf-comments.resolve', $dosenNote))
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->postJson(route('pdf-comments.resolve', $dosenNote))
            ->assertOk();
        $this->assertSame(PdfComment::STATUS_ADDRESSED, $dosenNote->fresh()->resolution_status);
        // Mahasiswa menjawab lewat Kirim Perbaikan, bukan balasan PDF.
        $this->actingAs($this->owner)
            ->postJson(route('pdf-comments.reply', $dosenNote), ['reply' => 'Balasan pemilik.'])
            ->assertForbidden();
        $this->assertSame(0, $dosenNote->replies()->count());

        // Catatan resolved tidak dapat dibuka kembali oleh mahasiswa.
        $resolvedNote = $this->addComment($entry, $this->dosen, 'Catatan sudah ditinjau.', PdfComment::STATUS_RESOLVED);
        $this->actingAs($this->owner)
            ->postJson(route('pdf-comments.resolve', $resolvedNote))
            ->assertForbidden();
    }
}
