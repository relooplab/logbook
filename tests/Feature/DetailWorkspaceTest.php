<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\SeminarSubmission;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class DetailWorkspaceTest extends AuditSmokeTest
{
    use DatabaseTransactions;

    public function test_reviewer_sees_logbook_in_the_revision_workspace_layout(): void
    {
        $this->entrySubmitted->update([
            'topik' => 'Pembahasan bab metodologi',
            'progres_kendala' => 'Metode penelitian sudah diperbaiki.',
            'lampiran_path' => 'lampiran/logbook.pdf',
        ]);

        $response = $this->actingAs($this->dosen)->get(route('logbook.show', $this->entrySubmitted));

        $response->assertOk()
            ->assertSee('data-lecturer-detail', false)
            ->assertSee('data-review-slot="actions"', false)
            ->assertSee('data-review-slot="dock"', false)
            ->assertSee('Sesi '.$this->entrySubmitted->sesi_ke)
            ->assertSee('Pembahasan bab metodologi')
            ->assertSee($this->entrySubmitted->tanggal_tampil->translatedFormat('d M Y'))
            ->assertSee('Metode penelitian sudah diperbaiki.')
            ->assertSee('review-decision-form')
            ->assertSee(route('logbook.pdf', $this->entrySubmitted))
            ->assertSee(route('logbook.approve', $this->entrySubmitted))
            ->assertSee(route('chat.start', ['user' => $this->mhs->id, 'ta' => $this->ta->id, 'entry' => $this->entrySubmitted->id]))
            ->assertSee(route('logbook.request-revisi', $this->entrySubmitted))
            ->assertDontSee('mengikuti data server')
            ->assertDontSee('Penerima');
    }

    public function test_viewer_exposes_parent_pdf_for_comparison(): void
    {
        $parent = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'sesi_ke' => 7,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk banding',
            'lampiran_path' => 'lampiran/induk.pdf',
            'lampiran_original_name' => 'induk.pdf',
        ]);
        $child = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'parent_entry_id' => $parent->id,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Jawaban banding',
            'lampiran_path' => 'lampiran/jawaban.pdf',
            'lampiran_original_name' => 'jawaban.pdf',
        ]);

        // Pemilik melihat URL PDF induk untuk mode banding (JSON escape slashes).
        $esc = fn ($url) => str_replace('/', '\\/', $url);
        $this->actingAs($this->mhs)->get(route('logbook.pdf-viewer', $child))
            ->assertOk()
            ->assertSee($esc(route('logbook.pdf', $parent)), false)
            ->assertSee($esc(route('logbook.pdf.comments', $parent)), false);

        // Tanpa induk ber-PDF: tidak ada URL pembanding.
        $this->entryDraft->update(['lampiran_path' => 'lampiran/draf.pdf', 'lampiran_original_name' => 'draf.pdf']);
        $this->actingAs($this->mhs)->get(route('logbook.pdf-viewer', $this->entryDraft))
            ->assertOk()
            ->assertSee('parentPdfUrl: null', false);
    }

    public function test_student_sees_logbook_workspace_without_reviewer_decision(): void
    {
        $response = $this->actingAs($this->mhs)->get(route('logbook.show', $this->entryDraft));

        $response->assertOk()
            ->assertSee('data-student-detail', false)
            ->assertDontSee('Ringkasan logbook bimbingan')
            ->assertDontSee('Ringkasan Perbaikan')
            ->assertSee(route('logbook.edit', $this->entryDraft))
            ->assertSee(route('chat.start', ['user' => $this->dosen->id, 'ta' => $this->ta->id, 'entry' => $this->entryDraft->id]))
            ->assertDontSee('id="review-decision-form"', false);
    }

    public function test_reviewer_sees_revision_workspace_and_existing_actions(): void
    {
        $this->entryRevisi->update([
            'dosen_id' => $this->dosen->id,
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'lampiran_path' => 'lampiran/revisi.pdf',
            'riwayat_perbaikan' => [
                ['halaman' => 'IV-1', 'komentar_dosen' => 'Perbaiki data tabel.', 'perbaikan' => 'Data tabel diperbaiki.', 'status' => 'Sudah'],
                ['halaman' => 'IV-2', 'komentar_dosen' => 'Periksa gambar.', 'perbaikan' => 'Gambar diperiksa.', 'status' => 'Belum'],
            ],
        ]);

        $response = $this->actingAs($this->dosen)->get(route('logbook.show', $this->entryRevisi));

        $response->assertOk()
            ->assertSee('>Jawaban mahasiswa</h2>', false)
            ->assertDontSee('1 dari 2 diperbaiki')
            ->assertSee('student-detail-who--lecturer', false)
            ->assertSee('student-detail-who--student', false)
            ->assertSee('Perbaiki data tabel.')
            ->assertSee('data-action-add', false)
            ->assertSee('review-decision-form')
            ->assertSee(route('logbook.pdf', $this->entryRevisi))
            ->assertSee(route('logbook.approve', $this->entryRevisi))
            ->assertSee(route('chat.start', ['user' => $this->mhs->id, 'ta' => $this->ta->id, 'entry' => $this->entryRevisi->id]))
            ->assertSee(route('logbook.request-revisi', $this->entryRevisi));
    }

    public function test_lecturer_sees_parent_session_number_instead_of_entry_id(): void
    {
        $parent = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id, 'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK, 'status' => LogbookEntry::STATUS_REVISI,
            'sesi_ke' => 777, 'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk', 'feedback_dosen' => 'Rapikan daftar isi.',
        ]);
        $this->entryRevisi->update([
            'dosen_id' => $this->dosen->id, 'parent_entry_id' => $parent->id,
            'status' => LogbookEntry::STATUS_SUBMITTED, 'submitted_at' => now(),
        ]);

        $this->actingAs($this->dosen)->get(route('logbook.show', $this->entryRevisi))
            ->assertOk()
            ->assertSee('dari Sesi 777')
            ->assertSee('Rapikan daftar isi.')
            ->assertDontSee('Sesi '.$parent->id.'<', false)
            ->assertDontSee('Sesi #'.$parent->id);
    }

    public function test_show_does_not_repeat_own_entry_comments_in_context(): void
    {
        // Komentar Lalu murni riwayat: anotasi sesi yang sedang dibuka tidak
        // diulang di kartu itu (sudah terlihat lewat PDF viewer).
        $this->entryRevisi->update([
            'dosen_id' => $this->dosen->id,
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);
        $this->entryRevisi->comments()->create([
            'user_id' => $this->dosen->id, 'file_type' => \App\Models\PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 4, 'comment' => 'Komentar milik entri ini.',
            'resolution_status' => \App\Models\PdfComment::STATUS_OPEN, 'is_resolved' => false,
        ]);

        $this->actingAs($this->dosen)->get(route('logbook.show', $this->entryRevisi))
            ->assertOk()
            ->assertDontSee('Anotasi PDF sesi ini', false);
    }

    public function test_approval_feedback_is_optional_but_revision_feedback_remains_required(): void
    {
        $this->actingAs($this->dosen)->post(route('logbook.approve', $this->entrySubmitted), [
            'feedback_dosen' => 'Sudah baik, lanjutkan ke bab berikutnya.',
        ])->assertRedirect();
        $this->assertSame('Sudah baik, lanjutkan ke bab berikutnya.', $this->entrySubmitted->fresh()->feedback_dosen);
        $this->actingAs($this->mhs)->get(route('logbook.show', $this->entrySubmitted))
            ->assertOk()->assertSee('Sudah baik, lanjutkan ke bab berikutnya.');

        $this->entryRevisi->update(['dosen_id' => $this->dosen->id, 'status' => LogbookEntry::STATUS_SUBMITTED]);
        $this->actingAs($this->dosen)->post(route('logbook.approve', $this->entryRevisi))->assertRedirect();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $this->entryRevisi->fresh()->status);
        $this->assertNull($this->entryRevisi->fresh()->feedback_dosen);

        $this->entryDraft->update(['status' => LogbookEntry::STATUS_SUBMITTED, 'dosen_id' => $this->dosen->id]);
        $this->actingAs($this->dosen)->post(route('logbook.request-revisi', $this->entryDraft), ['feedback_dosen' => 'Pendek'])
            ->assertSessionHasErrors('feedback_dosen');
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $this->entryDraft->fresh()->status);
    }

    public function test_seminar_detail_separates_location_and_meeting_link_without_changing_document_routes(): void
    {
        $submission = SeminarSubmission::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'jenis' => SeminarSubmission::JENIS_PROPOSAL,
            'tanggal' => now()->addDays(7)->toDateString(),
            'waktu' => '13:00',
            'lokasi' => 'Ruang Rapat',
            'meeting_link' => 'https://meet.google.com/abc-defg-hij',
            'undangan_path' => 'seminar/undangan.pdf',
            'undangan_original_name' => 'surat-undangan-panjang.pdf',
            'materi_path' => 'seminar/proposal.pdf',
            'materi_original_name' => 'proposal.pdf',
            'status' => SeminarSubmission::STATUS_SUBMITTED,
        ]);

        $response = $this->actingAs($this->dosen)->get(route('seminar-submission.show', $submission));

        $response->assertOk()
            ->assertSee('Jadwal Seminar Proposal')
            ->assertSee('Ruang Rapat')
            ->assertSee('Buka Tautan')
            ->assertSee('Video Conference')
            ->assertSee('surat-undangan-panjang.pdf')
            ->assertSee(route('seminar-submission.undangan-download', $submission))
            ->assertSee(route('seminar-submission.materi-preview', $submission))
            ->assertSee(route('seminar-submission.hardcopy-note', $submission))
            ->assertSee(route('dosen-sidang.index', ['submission' => $submission->id]));
        $response->assertDontSee('Zoom Meeting');
        $response->assertDontSee('Buka Zoom');
        $this->assertStringNotContainsString('Ruang Rapat https://', $response->getContent());
    }

    public function test_seminar_detail_falls_back_to_legacy_url_inside_lokasi(): void
    {
        $submission = SeminarSubmission::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'jenis' => SeminarSubmission::JENIS_PROPOSAL,
            'tanggal' => now()->addDays(7)->toDateString(),
            'waktu' => '13:00',
            'lokasi' => 'Ruang Rapat https://zoom.us/j/123456',
            'meeting_link' => null,
            'undangan_path' => 'seminar/undangan.pdf',
            'undangan_original_name' => 'surat-undangan.pdf',
            'materi_path' => 'seminar/proposal.pdf',
            'materi_original_name' => 'proposal.pdf',
            'status' => SeminarSubmission::STATUS_SUBMITTED,
        ]);

        $response = $this->actingAs($this->dosen)->get(route('seminar-submission.show', $submission));

        $response->assertOk()
            ->assertSee('Ruang Rapat')
            ->assertSee('Video Conference')
            ->assertSee('Buka Tautan');
        $this->assertStringNotContainsString('Ruang Rapat https://zoom.us', $response->getContent());
    }
}
