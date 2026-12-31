<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StudentLogbookDetailUiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_student_sees_repair_action_and_own_answer_without_draft_reviewer_reply(): void
    {
        $student = User::factory()->create();
        $teacher = User::factory()->create();
        $student->assignRole(Role::findOrCreate('mahasiswa', 'web'));
        $teacher->assignRole(Role::findOrCreate('dosen', 'web'));
        MahasiswaTa::create(['user_id' => $student->id, 'jenis' => 'kp', 'status_ta' => 'aktif']);
        $program = MahasiswaTa::create([
            'user_id' => $student->id, 'jenis' => 'ta', 'status_ta' => 'aktif',
            'pembimbing_1_id' => $teacher->id, 'judul_ta' => 'Judul tugas akhir yang harus terlihat lengkap',
        ]);
        $entry = LogbookEntry::create([
            'mahasiswa_ta_id' => $program->id, 'jenis' => 'logbook', 'sesi_ke' => 7,
            'dosen_id' => $teacher->id, 'topik' => 'Perbaikan daftar isi', 'tanggal_bimbingan' => now(),
            'submitted_at' => now(), 'status' => 'revisi', 'lampiran_path' => 'lampiran/test.pdf',
            'lampiran_original_name' => 'Draf tugas akhir.pdf',
        ]);
        $mark = PdfComment::create([
            'logbook_entry_id' => $entry->id, 'user_id' => $student->id, 'file_type' => 'draft',
            'page_number' => 1, 'pos_x' => 0.1, 'pos_y' => 0.1, 'comment' => 'Catatan mahasiswa',
        ]);
        $entry->update(['riwayat_perbaikan' => [[
            'halaman' => 'Hal. 1', 'perbaikan' => 'Daftar isi diperbarui.', 'anotasi_comment_id' => $mark->id,
            'dosen_reply' => 'Balasan dosen yang belum terbit.', 'dosen_reply_draft' => true,
        ]]]);

        $response = $this->actingAs($student)->get(route('logbook.show', ['logbook' => $entry, 'program' => 'kp']));
        $response->assertOk()
            ->assertSee('data-student-detail', false)
            ->assertSee('Sesi 7, '.$teacher->name)
            ->assertSee('Daftar isi diperbarui.')
            ->assertSee('Draf tugas akhir.pdf')
            ->assertDontSee('Judul tugas akhir yang harus terlihat lengkap')
            ->assertDontSee('Menunggu Review')
            ->assertSee('href="'.route('logbook.index', ['program' => 'ta']).'" aria-current="page"', false)
            ->assertSee(route('logbook.create-revisi', ['parent_entry_id' => $entry->id, 'program' => 'ta']))
            ->assertDontSee('Balasan dosen yang belum terbit.')
            ->assertSee('aria-label="Buka menu"', false)
            ->assertSee('aria-label="Tutup menu"', false)
            ->assertSee('aria-label="Ciutkan sidebar"', false)
            ->assertSee('aria-controls="sidebar"', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('id="sidebar-overlay" aria-hidden="true"', false)
            ->assertSee('prefers-reduced-motion: reduce', false)
            ->assertSee('focus-visible', false)
            ->assertSee('btn-primary', false);

        $this->actingAs($teacher)->get(route('logbook.show', $entry))
            ->assertOk()->assertDontSee('data-student-detail', false)
            ->assertSee('Jawaban Mahasiswa')->assertSee('Balasan dosen yang belum terbit.');

        $entry->update(['status' => 'submitted']);
        $this->actingAs($student)->get(route('logbook.show', $entry))->assertOk()
            ->assertSee('Menunggu Review')->assertDontSee('Kirim Perbaikan</a>', false)
            ->assertDontSee('Balasan dosen yang belum terbit.');
    }

    public function test_revision_names_the_parent_session_and_primary_action_follows_status(): void
    {
        $student = User::factory()->create();
        $teacher = User::factory()->create();
        $student->assignRole(Role::findOrCreate('mahasiswa', 'web'));
        $teacher->assignRole(Role::findOrCreate('dosen', 'web'));
        $program = MahasiswaTa::create([
            'user_id' => $student->id, 'jenis' => 'ta', 'status_ta' => 'aktif', 'pembimbing_1_id' => $teacher->id,
        ]);
        $parent = LogbookEntry::create([
            'mahasiswa_ta_id' => $program->id, 'jenis' => 'logbook', 'sesi_ke' => 7, 'dosen_id' => $teacher->id,
            'topik' => 'Daftar isi', 'tanggal_bimbingan' => now(), 'submitted_at' => now()->subDays(2),
            'reviewed_at' => now()->subDay(), 'status' => 'revisi', 'lampiran_path' => 'lampiran/a.pdf',
        ]);
        $revision = LogbookEntry::create([
            'mahasiswa_ta_id' => $program->id, 'jenis' => 'revisi', 'parent_entry_id' => $parent->id,
            'revision_round' => 1, 'dosen_id' => $teacher->id, 'topik' => 'Daftar isi',
            'status' => 'draft', 'lampiran_path' => 'lampiran/b.pdf',
        ]);
        $primary = function (LogbookEntry $entry) use ($student): string {
            $html = $this->actingAs($student)->get(route('logbook.show', $entry))->assertOk()->getContent();
            $this->assertSame(1, preg_match('/data-detail-primary[^>]*>([^<]+)</', $html, $match));

            return $match[1];
        };

        $this->assertSame('Kirim', $primary($revision));
        $this->assertSame('Lanjutkan draf', $primary($parent));

        $revision->update(['status' => 'submitted', 'submitted_at' => now()]);
        $this->assertSame('Buka PDF', $primary($revision->fresh()));
        $this->actingAs($student)->get(route('logbook.show', $revision))
            ->assertSee('Revisi ke-1 dari Sesi 7, '.$teacher->name)
            ->assertDontSee('Sesi '.$parent->id)
            ->assertDontSee('berikan keputusan')
            ->assertDontSee('data server');
    }

    public function test_every_status_badge_icon_is_registered(): void
    {
        foreach (['draft', 'submitted', 'approved', 'revisi', 'archived', 'revision_in_progress', 'locked', 'aktif', 'pending_approval', 'tamat', 'ditolak'] as $status) {
            $html = view('partials.status-badge', ['status' => $status])->render();
            $this->assertSame(1, preg_match('/data-icon="([^"]+)"/', $html, $match), $status);
            $this->assertTrue(\App\Support\LucideIcons::has($match[1]), $match[1]);
        }
    }
}
