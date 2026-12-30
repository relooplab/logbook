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
            ->assertSee('data-student-revision-banner', false)
            ->assertSee('data-student-answer', false)
            ->assertSee('Daftar isi diperbarui.')
            ->assertSee('Judul tugas akhir yang harus terlihat lengkap')
            ->assertSee('Draf tugas akhir.pdf')
            ->assertSee('Tanggal Bimbingan')
            ->assertDontSee('Menunggu review')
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
            ->assertSee('btn-primary', false)
            ->assertSee('aria-label="Perbaikan baris 1 halaman Hal. 1"', false)
            ->assertSee('brand-soft-text', false)
            ->assertSee('border-border-control', false)
            ->assertSee('Buka di browser', false);

        $this->actingAs($teacher)->get(route('logbook.show', $entry))
            ->assertOk()->assertDontSee('data-student-revision-banner', false)
            ->assertSee('Jawaban Mahasiswa')->assertSee('Balasan dosen yang belum terbit.');

        $entry->update(['status' => 'submitted']);
        $this->actingAs($student)->get(route('logbook.show', $entry))->assertOk()
            ->assertDontSee('data-student-revision-banner', false)->assertDontSee('data-student-answer', false)
            ->assertDontSee('Balasan dosen yang belum terbit.');
    }
}
