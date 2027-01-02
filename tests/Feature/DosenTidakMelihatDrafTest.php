<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\Message;
use App\Models\PdfComment;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Notifications\InactivityReminderNotification;
use App\Notifications\WeeklyDigestNotification;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Dosen tidak boleh melihat logbook/revisi yang belum dikirim mahasiswa,
 * lewat daftar, ringkasan, dashboard, halaman induk, chat, pencarian,
 * ataupun alamat langsung (detail, PDF, viewer, komentar, review-data,
 * Quick Review, draf review, ekspor).
 */
class DosenTidakMelihatDrafTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $dosen1;

    private User $dosen2;

    private User $dosen3;

    private User $mhs;

    private User $anggota;

    private MahasiswaTa $ta;

    private LogbookEntry $draftLogbook;

    private LogbookEntry $draftRevisi;

    private LogbookEntry $sentLogbook;

    private LogbookEntry $parentDraft;

    private LogbookEntry $parentSent;

    private LogbookEntry $sentRevisi;

    private LogbookEntry $sentRevisionInProgress;

    private PdfComment $draftComment;

    private PdfComment $draftRevisionComment;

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

        $this->admin = $this->makeUser('Admin Draf '.$suffix, 'admin');
        $this->dosen1 = $this->makeUser('Pembimbing 1 '.$suffix, 'dosen');
        $this->dosen2 = $this->makeUser('Pembimbing 2 '.$suffix, 'dosen');
        $this->dosen3 = $this->makeUser('Penerima Revisi '.$suffix, 'dosen');
        $this->mhs = $this->makeUser('Mahasiswa Pemilik '.$suffix, 'mahasiswa');
        $this->anggota = $this->makeUser('Anggota Kelompok '.$suffix, 'mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen1->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'penguji_1_id' => $this->dosen3->id,
            'judul_ta' => 'Judul Uji Draf '.$suffix,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
        $this->ta->members()->attach($this->anggota->id);

        $this->putPdf('lampiran/uji/draf-logbook.pdf');
        $this->putPdf('lampiran/uji/draf-revisi.pdf');
        $this->putPdf('lampiran/uji/terkirim-logbook.pdf');
        $this->putPdf('lampiran/uji/induk-draf.pdf');
        $this->putPdf('lampiran/uji/induk-terkirim.pdf');
        $this->putPdf('lampiran/uji/revisi-terkirim.pdf');
        $this->putPdf('lampiran/uji/revisi-dikerjakan-terkirim.pdf');

        $this->draftLogbook = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Draf rahasia logbook',
            'progres_kendala' => 'Isi draf logbook belum dikirim.',
            'status' => LogbookEntry::STATUS_DRAFT,
            'submitted_at' => null,
            'lampiran_path' => 'lampiran/uji/draf-logbook.pdf',
            'lampiran_original_name' => 'draf-logbook.pdf',
        ]);

        $this->sentLogbook = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 2,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Logbook terkirim',
            'progres_kendala' => 'Isi logbook yang sudah dikirim.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'lampiran_path' => 'lampiran/uji/terkirim-logbook.pdf',
            'lampiran_original_name' => 'terkirim-logbook.pdf',
        ]);

        $this->parentDraft = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 3,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk dengan anak draf',
            'progres_kendala' => 'Induk yang sudah dikirim.',
            'status' => LogbookEntry::STATUS_REVISI,
            'submitted_at' => now(),
            'lampiran_path' => 'lampiran/uji/induk-draf.pdf',
            'lampiran_original_name' => 'induk-draf.pdf',
        ]);

        $this->draftRevisi = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'parent_entry_id' => $this->parentDraft->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 1,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Draf revisi rahasia',
            'progres_kendala' => 'Isi draf revisi belum dikirim.',
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'submitted_at' => null,
            'lampiran_path' => 'lampiran/uji/draf-revisi.pdf',
            'lampiran_original_name' => 'draf-revisi.pdf',
        ]);

        $this->parentSent = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 4,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk revisi terkirim',
            'progres_kendala' => 'Induk untuk revisi terkirim.',
            'status' => LogbookEntry::STATUS_REVISI,
            'submitted_at' => now(),
            'lampiran_path' => 'lampiran/uji/induk-terkirim.pdf',
            'lampiran_original_name' => 'induk-terkirim.pdf',
        ]);

        $this->sentRevisi = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'parent_entry_id' => $this->parentSent->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 1,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Revisi terkirim',
            'progres_kendala' => 'Isi revisi yang sudah dikirim.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'lampiran_path' => 'lampiran/uji/revisi-terkirim.pdf',
            'lampiran_original_name' => 'revisi-terkirim.pdf',
        ]);

        $this->sentRevisionInProgress = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 1,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Revisi dikerjakan terkirim',
            'progres_kendala' => 'Revisi berstatus dikerjakan yang sudah pernah dikirim.',
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'submitted_at' => now(),
            'lampiran_path' => 'lampiran/uji/revisi-dikerjakan-terkirim.pdf',
            'lampiran_original_name' => 'revisi-dikerjakan-terkirim.pdf',
        ]);

        $this->draftComment = $this->draftLogbook->comments()->create([
            'user_id' => $this->mhs->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'Anotasi rahasia pada draf logbook.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);

        $this->draftRevisionComment = $this->draftRevisi->comments()->create([
            'user_id' => $this->mhs->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'Anotasi rahasia pada draf revisi.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
    }

    private function makeUser(string $name, string $role): User
    {
        $suffix = substr(md5(uniqid('', true)), 0, 10);
        $user = User::create([
            'name' => $name,
            'email' => $role.'-'.$suffix.'@uji-draf.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'NIM'.$suffix : null,
            'nidn' => $role === 'dosen' ? 'NIDN'.$suffix : null,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function putPdf(string $path): void
    {
        Storage::disk('local')->put($path, "%PDF-1.4\n% uji draf\n");
    }

    /** @return array<int, User> */
    private function dosenPembaca(): array
    {
        return [$this->dosen1, $this->dosen2, $this->dosen3];
    }

    private function assertDosenTidakBisaMengaksesDraf(LogbookEntry $entry, PdfComment $comment): void
    {
        foreach ($this->dosenPembaca() as $dosen) {
            $label = $dosen->name.' pada entri #'.$entry->id;

            foreach ([
                route('logbook.show', $entry),
                route('logbook.pdf', $entry),
                route('logbook.catatan-pdf', $entry),
                route('logbook.pdf-viewer', $entry),
                route('logbook.pdf.burn', $entry),
                route('logbook.pdf.comments', $entry),
                route('logbook.workspace-data', $entry),
                route('logbook.review-data', $entry),
            ] as $url) {
                $response = str_starts_with($this->getPath($url), '/logbook/'.$entry->id.'/') && str_ends_with($url, '/workspace-data')
                    ? $this->actingAs($dosen)->getJson($url)
                    : $this->actingAs($dosen)->get($url);
                $this->assertSame(403, $response->status(), 'GET '.$url.' harus 403 untuk '.$label);
            }

            $this->actingAs($dosen)->postJson(route('logbook.pdf.store-comment', $entry), [
                'file_type' => PdfComment::FILE_TYPE_DRAFT,
                'comment' => 'Coba menulis komentar.',
                'page_number' => 1,
                'pos_x' => 0.1,
                'pos_y' => 0.1,
                'x2' => 0.2,
                'y2' => 0.2,
            ])->assertForbidden();

            $this->actingAs($dosen)->postJson(route('pdf-comments.resolve', $comment))->assertForbidden();
            $this->actingAs($dosen)->postJson(route('pdf-comments.reply', $comment), ['reply' => 'Balasan dosen.'])->assertForbidden();
            $this->actingAs($dosen)->patchJson(route('pdf-comments.update', $comment), ['comment' => 'Ubah.'])->assertForbidden();
            $this->actingAs($dosen)->deleteJson(route('pdf-comments.destroy', $comment))->assertForbidden();

            $this->actingAs($dosen)->postJson(route('action-items.store', $entry), ['text' => 'Tindak lanjut.'])->assertForbidden();

            $this->actingAs($dosen)->postJson(route('review-drafts.store'), [
                'logbook_entry_id' => $entry->id,
                'feedback_dosen' => 'Draf keputusan dosen.',
                'review_decision' => 'approve',
            ])->assertForbidden();
            $this->actingAs($dosen)->deleteJson(route('review-drafts.destroy', $entry))->assertForbidden();

            $this->actingAs($dosen)->getJson(route('quick-review.feedback-sources', $entry))->assertForbidden();
            $this->actingAs($dosen)->postJson(route('quick-review.build-feedback', $entry))->assertForbidden();
            $this->actingAs($dosen)->postJson(route('quick-review.feedback-draft', $entry), [
                'source_ids' => ['comment:'.$comment->id],
            ])->assertForbidden();

            $this->actingAs($dosen)->postJson(route('quick-review.approve-next', $entry))->assertForbidden();
            $this->actingAs($dosen)->postJson(route('quick-review.revisi-next', $entry), [
                'feedback_dosen' => 'Mohon lengkapi pembahasan pada bab hasil.',
            ])->assertForbidden();
            $this->actingAs($dosen)->postJson(route('quick-review.archive-next', $entry))->assertForbidden();

            $this->actingAs($dosen)->postJson(route('logbook.approve', $entry))->assertForbidden();
            $this->actingAs($dosen)->postJson(route('logbook.request-revisi', $entry), [
                'feedback_dosen' => 'Mohon lengkapi pembahasan pada bab hasil.',
            ])->assertForbidden();
            $this->actingAs($dosen)->postJson(route('logbook.archive', $entry))->assertForbidden();

            $this->actingAs($dosen)->get(route('quick-review.index', ['item' => $entry->id]))->assertNotFound();
        }
    }

    private function getPath(string $url): string
    {
        return (string) parse_url($url, PHP_URL_PATH);
    }

    public function test_dosen_ditolak_mengakses_draf_logbook_lewat_semua_jalur(): void
    {
        $this->assertDosenTidakBisaMengaksesDraf($this->draftLogbook, $this->draftComment);
    }

    public function test_dosen_ditolak_mengakses_draf_revisi_lewat_semua_jalur(): void
    {
        $this->assertDosenTidakBisaMengaksesDraf($this->draftRevisi, $this->draftRevisionComment);
    }

    public function test_daftar_ringkasan_dashboard_quick_review_dan_halaman_mahasiswa_tidak_memuat_draf(): void
    {
        $expectedTotal = $this->ta->entries()
            ->whereNotIn('id', [$this->draftLogbook->id, $this->draftRevisi->id])
            ->count();

        foreach ($this->dosenPembaca() as $dosen) {
            $index = $this->actingAs($dosen)->get(route('logbook.index'))->assertOk();
            $index->assertDontSee('Draf rahasia logbook')
                ->assertDontSee('Draf revisi rahasia')
                ->assertDontSee(route('logbook.show', $this->draftLogbook), false)
                ->assertDontSee(route('logbook.show', $this->draftRevisi), false);
            $ids = $index->viewData('entries')->getCollection()->pluck('id')->all();
            $this->assertNotContains($this->draftLogbook->id, $ids);
            $this->assertNotContains($this->draftRevisi->id, $ids);
            $this->assertSame($expectedTotal, (int) $index->viewData('summary')->total);
            $parentRow = $index->viewData('entries')->getCollection()->firstWhere('id', $this->parentDraft->id);
            $this->assertNotNull($parentRow);
            $this->assertNotSame('Terkunci', $parentRow->statusLabel());

            $dashboard = $this->actingAs($dosen)->get(route('dashboard'))->assertOk();
            $dashboard->assertDontSee('Draf rahasia logbook')
                ->assertDontSee('Draf revisi rahasia')
                ->assertDontSee(route('logbook.show', $this->draftLogbook), false)
                ->assertDontSee(route('logbook.show', $this->draftRevisi), false);

            $quick = $this->actingAs($dosen)->get(route('quick-review.index'))->assertOk();
            $quick->assertDontSee('Draf rahasia logbook')
                ->assertDontSee('Draf revisi rahasia')
                ->assertDontSee(route('logbook.show', $this->draftLogbook), false)
                ->assertDontSee(route('logbook.show', $this->draftRevisi), false);

            $mahasiswa = $this->actingAs($dosen)->get(route('mahasiswa-ta.show', $this->ta))->assertOk();
            $mahasiswa->assertDontSee('Draf rahasia logbook')
                ->assertDontSee('Draf revisi rahasia')
                ->assertDontSee(route('logbook.show', $this->draftLogbook), false)
                ->assertDontSee(route('logbook.show', $this->draftRevisi), false);
            $visibleIds = $mahasiswa->viewData('entries')->pluck('id')->all();
            $this->assertNotContains($this->draftLogbook->id, $visibleIds);
            $this->assertNotContains($this->draftRevisi->id, $visibleIds);

            $search = $this->actingAs($dosen)->getJson(route('global-search', ['q' => 'Draf rahasia']))->assertOk();
            $this->assertStringNotContainsString('Draf rahasia logbook', $search->getContent());
            $this->assertStringNotContainsString('Draf revisi rahasia', $search->getContent());
        }
    }

    public function test_halaman_induk_dan_thread_tidak_menyebut_anak_revisi_draf_untuk_dosen(): void
    {
        foreach ($this->dosenPembaca() as $dosen) {
            $response = $this->actingAs($dosen)->get(route('logbook.show', $this->parentDraft))->assertOk();
            $response->assertDontSee(route('logbook.show', $this->draftRevisi), false)
                ->assertDontSee(route('logbook.edit', $this->draftRevisi), false)
                ->assertDontSee('Revisi 1 · Draf')
                ->assertDontSee('Kembali ke Revisi')
                ->assertDontSee('Terkunci');
        }

        // Mahasiswa tetap melihat dan bisa melanjutkan draf revisinya.
        $this->actingAs($this->mhs)->get(route('logbook.show', $this->parentDraft))
            ->assertOk()
            ->assertSee(route('logbook.show', $this->draftRevisi), false)
            ->assertSee(route('logbook.edit', $this->draftRevisi), false)
            ->assertSee('Lanjutkan draf');
    }

    public function test_setelah_mahasiswa_mengirim_dosen_kembali_bisa_mengakses_dan_daftar_memuatnya(): void
    {
        $this->draftLogbook->update([
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);
        $this->draftRevisi->update([
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        foreach ($this->dosenPembaca() as $dosen) {
            foreach ([$this->draftLogbook, $this->draftRevisi] as $entry) {
                $this->actingAs($dosen)->get(route('logbook.show', $entry))->assertOk();
                $this->actingAs($dosen)->get(route('logbook.pdf', $entry))->assertOk();
                $this->actingAs($dosen)->get(route('logbook.pdf-viewer', $entry))->assertOk();
                $this->actingAs($dosen)->getJson(route('logbook.pdf.comments', $entry))->assertOk();
                $this->actingAs($dosen)->getJson(route('logbook.review-data', $entry))->assertOk();
                $this->actingAs($dosen)->get(route('quick-review.index', ['item' => $entry->id]))->assertOk();
            }

            // Komentar pada entri yang sudah dikirim tetap bisa diresolusi dosen.
            $this->actingAs($dosen)->postJson(route('pdf-comments.resolve', $this->draftComment->id))->assertOk();

            $index = $this->actingAs($dosen)->get(route('logbook.index'))->assertOk();
            $index->assertSee('Draf rahasia logbook')->assertSee('Draf revisi rahasia');
        }
    }

    public function test_pemilik_anggota_dan_admin_tetap_bisa(): void
    {
        foreach ([$this->mhs, $this->anggota] as $viewer) {
            $this->actingAs($viewer)->get(route('logbook.show', $this->draftLogbook))->assertOk();
            $this->actingAs($viewer)->get(route('logbook.pdf', $this->draftLogbook))->assertOk();
            $this->actingAs($viewer)->get(route('logbook.pdf-viewer', $this->draftLogbook))->assertOk();
            $this->actingAs($viewer)->getJson(route('logbook.pdf.comments', $this->draftLogbook))->assertOk();
            $this->actingAs($viewer)->getJson(route('logbook.review-data', $this->draftLogbook))->assertOk();
            $this->actingAs($viewer)->get(route('logbook.show', $this->draftRevisi))->assertOk();
        }

        // Admin tidak berubah: daftar dan halaman program tetap memuat draf.
        $this->actingAs($this->admin)->get(route('logbook.index'))
            ->assertOk()
            ->assertSee('Draf rahasia logbook')
            ->assertSee('Draf revisi rahasia');
        $this->actingAs($this->admin)->get(route('mahasiswa-ta.show', $this->ta))
            ->assertOk()
            ->assertSee('Draf rahasia logbook')
            ->assertSee('Draf revisi rahasia');
    }

    public function test_entri_revision_in_progress_yang_sudah_dikirim_tetap_terlihat_dosen(): void
    {
        foreach ($this->dosenPembaca() as $dosen) {
            $this->actingAs($dosen)->get(route('logbook.show', $this->sentRevisionInProgress))->assertOk();
            $this->actingAs($dosen)->getJson(route('logbook.review-data', $this->sentRevisionInProgress))->assertOk();
            $this->actingAs($dosen)->get(route('logbook.index'))
                ->assertOk()
                ->assertSee('Revisi dikerjakan terkirim');
            $this->actingAs($dosen)->get(route('mahasiswa-ta.show', $this->ta))
                ->assertOk()
                ->assertSee('Revisi dikerjakan terkirim');
        }
    }

    public function test_chat_dosen_tidak_menampilkan_atau_menautkan_draf(): void
    {
        $conversation = Conversation::create([
            'user_one_id' => min($this->mhs->id, $this->dosen1->id),
            'user_two_id' => max($this->mhs->id, $this->dosen1->id),
            'mahasiswa_ta_id' => $this->ta->id,
        ]);

        $this->actingAs($this->dosen1)->get(route('chat.show', ['conversation' => $conversation, 'entry' => $this->draftLogbook->id]))
            ->assertForbidden();
        $this->actingAs($this->dosen1)->get(route('chat.start', [
            'user' => $this->mhs->id,
            'ta' => $this->ta->id,
            'entry' => $this->draftLogbook->id,
        ]))->assertForbidden();
        $this->actingAs($this->mhs)->get(route('chat.start', [
            'user' => $this->dosen1->id,
            'ta' => $this->ta->id,
            'entry' => $this->draftLogbook->id,
        ]))->assertForbidden();

        $options = $this->actingAs($this->dosen1)->postJson(route('chat.attach-options', $conversation))->assertOk();
        $this->assertStringNotContainsString('Draf rahasia logbook', $options->getContent());
        $this->assertStringNotContainsString('Draf revisi rahasia', $options->getContent());

        $this->actingAs($this->dosen1)->post(route('chat.store', $conversation), [
            'body' => 'Coba sematkan draf.',
            'attachable_type' => 'logbook',
            'attachable_id' => $this->draftLogbook->id,
        ])->assertForbidden();
        $this->actingAs($this->mhs)->post(route('chat.store', $conversation), [
            'body' => 'Coba sematkan draf saya.',
            'attachable_type' => 'logbook',
            'attachable_id' => $this->draftLogbook->id,
        ])->assertForbidden();

        // Pesan lama yang menyematkan draf tidak boleh menampilkan tautan ke dosen.
        Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $this->mhs->id,
            'body' => 'Referensi lama.',
            'attachable_type' => LogbookEntry::class,
            'attachable_id' => $this->draftLogbook->id,
        ]);
        $this->actingAs($this->dosen1)->get(route('chat.show', $conversation))
            ->assertOk()
            ->assertDontSee(route('logbook.show', $this->draftLogbook), false)
            ->assertDontSee('Draf rahasia logbook');
    }

    public function test_draf_tidak_mengirim_notifikasi_atau_tautan_ke_dosen(): void
    {
        Notification::fake();

        $this->draftLogbook->notifyDosen('Ada draf baru.', route('logbook.show', $this->draftLogbook));
        $this->draftLogbook->notifyReviewers('Ada draf baru.', route('logbook.show', $this->draftLogbook));
        $this->draftLogbook->notifyParties('Ada draf baru.', route('logbook.show', $this->draftLogbook));
        Notification::assertNotSentTo([$this->dosen1, $this->dosen2, $this->dosen3], ActivityNotification::class);

        // Balasan mahasiswa pada komentar lama di draf tidak mengirim tautan draf ke dosen.
        $dosenComment = $this->draftLogbook->comments()->create([
            'user_id' => $this->dosen3->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'Komentar lama dosen pada draf.',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);
        $this->actingAs($this->mhs)->postJson(route('pdf-comments.reply', $dosenComment->id), [
            'reply' => 'Tanggapan mahasiswa.',
        ])->assertForbidden();
        Notification::assertNotSentTo([$this->dosen1, $this->dosen2, $this->dosen3], ActivityNotification::class);

        // Ack balasan dosen pada draf tidak mengirim notifikasi ke dosen.
        $this->draftRevisi->update([
            'riwayat_perbaikan' => [[
                'halaman' => 'Bab 1',
                'komentar_dosen' => 'Perbaiki.',
                'perbaikan' => 'Sudah.',
                'status' => 'Sudah',
                'dosen_reply' => 'Cek ulang.',
                'dosen_reply_at' => now()->toIso8601String(),
            ]],
        ]);
        $this->actingAs($this->mhs)->postJson(route('logbook.jawaban-ack', $this->draftRevisi), ['index' => 0])
            ->assertOk();
        Notification::assertNotSentTo([$this->dosen1, $this->dosen2, $this->dosen3], ActivityNotification::class);
    }

    public function test_ekspor_dosen_tidak_memuat_draf(): void
    {
        // Ekspor dosen tidak boleh memuat feedback/entri draf belum dikirim.
        $this->draftLogbook->update(['feedback_dosen' => 'UMPAN_BALIK_DRAF_RAHASIA']);

        $pdf = $this->actingAs($this->dosen1)->get(route('logbook.export.pdf', $this->ta));
        $pdf->assertOk();
        $this->assertStringNotContainsString('UMPAN_BALIK_DRAF_RAHASIA', $pdf->getContent());

        $excel = $this->actingAs($this->dosen1)->get(route('logbook.export.excel', $this->ta));
        $excel->assertOk();
    }

    public function test_definisi_draf_dan_scope_sepakat_untuk_semua_kombinasi(): void
    {
        $matrix = [];

        foreach (LogbookEntry::STATUSES as $status) {
            foreach (LogbookEntry::JENISES as $jenis) {
                foreach ([null, now()] as $submittedAt) {
                    $entry = LogbookEntry::create([
                        'mahasiswa_ta_id' => $this->ta->id,
                        'jenis' => $jenis,
                        'status' => $status,
                        'submitted_at' => $submittedAt,
                        'topik' => 'Matriks '.$status.' '.$jenis.' '.($submittedAt ? 'terkirim' : 'kosong'),
                        'progres_kendala' => 'Uji matriks definisi draf.',
                    ]);

                    $expectedDraft = $submittedAt === null
                        && ($status === LogbookEntry::STATUS_DRAFT
                            || ($status === LogbookEntry::STATUS_REVISION_IN_PROGRESS && $jenis === LogbookEntry::JENIS_REVISI));
                    $expectedEditable = $submittedAt === null
                        && in_array($status, [LogbookEntry::STATUS_DRAFT, LogbookEntry::STATUS_REVISION_IN_PROGRESS], true);

                    $matrix[] = [$entry, $expectedDraft, $expectedEditable];
                }
            }
        }

        $visibleIds = LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)
            ->excludeUnsentDrafts()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($matrix as [$entry, $expectedDraft, $expectedEditable]) {
            $label = $entry->status.'/'.$entry->jenis.'/'.($entry->submitted_at ? 'isi' : 'kosong');
            $this->assertSame($expectedDraft, $entry->isUnsentDraft(), 'isUnsentDraft salah untuk '.$label);
            $this->assertSame(! $expectedDraft, in_array((int) $entry->id, $visibleIds, true), 'scopeExcludeUnsentDrafts tidak sepakat untuk '.$label);
            $this->assertSame($expectedEditable, $entry->isEditable(), 'isEditable salah untuk '.$label);
        }

        // Induk terkunci oleh anak revisi tetap tidak bisa diedit.
        $lockedParent = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'submitted_at' => null,
            'topik' => 'Induk terkunci.',
        ]);
        LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'parent_entry_id' => $lockedParent->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'status' => LogbookEntry::STATUS_DRAFT,
            'submitted_at' => null,
            'topik' => 'Anak draf.',
        ]);
        $this->assertFalse($lockedParent->fresh()->isEditable());
    }

    public function test_induk_lama_tetap_tampil_di_quick_review_dan_detail_setelah_revisi_anak_dikirim(): void
    {
        $legacyParent = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 6,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Induk lama yang pernah ditinjau',
            'progres_kendala' => 'Induk lama revision_in_progress.',
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'submitted_at' => null,
            'feedback_dosen' => 'UMPAN_BALIK_INDUK_LAMA_TETAP_TERLIHAT',
        ]);

        $legacyParent->comments()->create([
            'user_id' => $this->dosen3->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'KOMENTAR_INDUK_LAMA_TETAP_TERLIHAT',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);

        $child = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'parent_entry_id' => $legacyParent->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 1,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Revisi anak sudah dikirim',
            'progres_kendala' => 'Anak revisi terkirim.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        foreach ($this->dosenPembaca() as $dosen) {
            foreach ([
                route('logbook.show', $legacyParent),
                route('logbook.show', $child),
                route('quick-review.index', ['item' => $child->id]),
            ] as $url) {
                $response = $this->actingAs($dosen)->get($url)->assertOk();
                $response->assertSee('UMPAN_BALIK_INDUK_LAMA_TETAP_TERLIHAT')
                    ->assertSee('KOMENTAR_INDUK_LAMA_TETAP_TERLIHAT');
            }
        }
    }

    public function test_heatmap_dan_sesi_berikutnya_dihitung_dari_entri_terlihat(): void
    {
        $today = now()->toDateString();

        $dosenView = $this->actingAs($this->dosen1)->get(route('mahasiswa-ta.show', $this->ta))->assertOk();
        $dosenToday = collect($dosenView->viewData('heatmap'))->flatten(1)->firstWhere('date', $today);
        $this->assertSame(5, $dosenToday['count']);
        $dosenFuture = collect($dosenView->viewData('timeline'))->firstWhere('type', 'future');
        $this->assertStringStartsWith('Sesi 4 ', $dosenFuture['label']);

        foreach ([$this->mhs, $this->admin] as $viewer) {
            $response = $this->actingAs($viewer)->get(route('mahasiswa-ta.show', $this->ta))->assertOk();
            $todayCell = collect($response->viewData('heatmap'))->flatten(1)->firstWhere('date', $today);
            $this->assertSame(7, $todayCell['count']);
            $future = collect($response->viewData('timeline'))->firstWhere('type', 'future');
            $this->assertStringStartsWith('Sesi 5 ', $future['label']);
        }
    }

    public function test_digest_mingguan_dosen_tidak_menghitung_draf(): void
    {
        LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)
            ->update(['tanggal_bimbingan' => now()->subDays(60)->toDateString()]);
        LogbookEntry::whereKey($this->draftLogbook->id)
            ->update(['tanggal_bimbingan' => now()->toDateString()]);

        $this->artisan('ta:weekly-digest')->assertSuccessful();

        $notifications = Notification::sent($this->dosen1, WeeklyDigestNotification::class);
        $this->assertCount(1, $notifications);
        $message = $notifications->first()->message;
        $this->assertStringContainsString('• 2 entri menunggu review', $message);
        $this->assertStringContainsString('• 1 mahasiswa status merah', $message);
        $this->assertStringContainsString('• 0 komentar PDF belum direspons', $message);

        Notification::assertSentTo($this->mhs, WeeklyDigestNotification::class, function (WeeklyDigestNotification $notification) {
            return str_contains($notification->message, 'Status bimbingan: Green');
        });
    }

    public function test_salinan_pengingat_pembimbing_menghitung_hari_dari_entri_terkirim(): void
    {
        $sentAt = now()->subDays(60);
        $draftAt = now()->subDays(30);
        LogbookEntry::where('mahasiswa_ta_id', $this->ta->id)->update(['created_at' => $sentAt]);
        LogbookEntry::whereKey([$this->draftLogbook->id, $this->draftRevisi->id])->update(['created_at' => $draftAt]);

        $rawMessages = [];
        Event::listen(MessageSending::class, function (MessageSending $event) use (&$rawMessages) {
            $rawMessages[] = $event->message;
        });

        $this->artisan('ta:notify-inactive')->assertSuccessful();

        $sentDate = $sentAt->translatedFormat('d M Y');
        $draftDate = $draftAt->translatedFormat('d M Y');

        Notification::assertSentTo($this->mhs, InactivityReminderNotification::class, function (InactivityReminderNotification $notification) use ($draftDate) {
            return $notification->inactiveDays === '30' && $notification->lastActivityDate === $draftDate;
        });

        $copies = collect($rawMessages)
            ->map(fn ($message) => (string) $message->getTextBody())
            ->filter(fn ($text) => str_contains($text, $this->mhs->name) && str_contains($text, 'salinan untuk pembimbing'))
            ->values();
        $this->assertCount(1, $copies);
        $copy = $copies->first();
        $this->assertStringContainsString('sejak '.$sentDate.' (60 hari)', $copy);
        $this->assertStringNotContainsString('sejak '.$draftDate, $copy);

        // Tanpa entri terkirim: salinan pembimbing tetap wajar dan tidak memakai tanggal draf.
        $rawMessages = [];
        $oldDraftAt = now()->subDays(40);
        $draftOnlyMhs = $this->makeUser('Mahasiswa Belum Kirim '.substr(md5(uniqid('', true)), 0, 6), 'mahasiswa');
        $draftOnlyTa = MahasiswaTa::create([
            'user_id' => $draftOnlyMhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen1->id,
            'judul_ta' => 'Judul Draf Lama '.substr(md5(uniqid('', true)), 0, 6),
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
        $draftOnly = LogbookEntry::create([
            'mahasiswa_ta_id' => $draftOnlyTa->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'tanggal_bimbingan' => $oldDraftAt->toDateString(),
            'topik' => 'Draf lama satu-satunya.',
            'progres_kendala' => 'Belum pernah dikirim.',
            'status' => LogbookEntry::STATUS_DRAFT,
            'submitted_at' => null,
        ]);
        LogbookEntry::whereKey($draftOnly->id)->update(['created_at' => $oldDraftAt]);

        $this->artisan('ta:notify-inactive')->assertSuccessful();

        $copiesWithoutSent = collect($rawMessages)
            ->map(fn ($message) => (string) $message->getTextBody())
            ->filter(fn ($text) => str_contains($text, $draftOnlyMhs->name) && str_contains($text, 'salinan untuk pembimbing'))
            ->values();
        $this->assertCount(1, $copiesWithoutSent);
        $copyWithoutSent = $copiesWithoutSent->first();
        $this->assertStringNotContainsString($oldDraftAt->translatedFormat('d M Y'), $copyWithoutSent);
        $this->assertStringNotContainsString('draf', mb_strtolower($copyWithoutSent));
        $this->assertStringContainsString('belum memiliki entri bimbingan yang terkirim', $copyWithoutSent);
    }

    public function test_induk_langsung_draf_tidak_menampilkan_umpan_balik_dan_komentarnya_kepada_dosen(): void
    {
        $draftParent = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 1,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Induk draf langsung',
            'progres_kendala' => 'Draf revisi belum dikirim.',
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'submitted_at' => null,
            'feedback_dosen' => 'UMPAN_BALIK_INDUK_DRAF_LANGSUNG_RAHASIA',
        ]);

        $draftParent->comments()->create([
            'user_id' => $this->dosen3->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'KOMENTAR_INDUK_DRAF_LANGSUNG_RAHASIA',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);

        $child = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'parent_entry_id' => $draftParent->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 2,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Anak dari induk draf langsung',
            'progres_kendala' => 'Revisi anak sudah dikirim.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'feedback_dosen' => 'UMPAN_BALIK_ANAK_DARI_INDUK_DRAF',
        ]);

        foreach ($this->dosenPembaca() as $dosen) {
            $quick = $this->actingAs($dosen)->get(route('quick-review.index', ['item' => $child->id]))->assertOk();
            $quick->assertDontSee('UMPAN_BALIK_INDUK_DRAF_LANGSUNG_RAHASIA')
                ->assertDontSee('KOMENTAR_INDUK_DRAF_LANGSUNG_RAHASIA')
                ->assertDontSee(route('logbook.show', $draftParent), false);
            $quickEntry = $quick->viewData('reviewWorkspace')['projection']['entry'];
            $this->assertArrayHasKey('parent_entry_id', $quickEntry);
            $this->assertNull($quickEntry['parent_entry_id']);

            $detail = $this->actingAs($dosen)->get(route('logbook.show', $child))->assertOk();
            $detail->assertDontSee('UMPAN_BALIK_INDUK_DRAF_LANGSUNG_RAHASIA')
                ->assertDontSee('KOMENTAR_INDUK_DRAF_LANGSUNG_RAHASIA')
                ->assertDontSee(route('logbook.show', $draftParent), false);
            $detailEntry = $detail->viewData('reviewWorkspace')['projection']['entry'];
            $this->assertArrayHasKey('parent_entry_id', $detailEntry);
            $this->assertNull($detailEntry['parent_entry_id']);

            $reviewData = $this->actingAs($dosen)->getJson(route('logbook.review-data', $child))->assertOk();
            $reviewData->assertJsonPath('entry.parent_entry_id', null);
            $this->assertStringNotContainsString('UMPAN_BALIK_INDUK_DRAF_LANGSUNG_RAHASIA', $reviewData->getContent());
            $this->assertStringNotContainsString('KOMENTAR_INDUK_DRAF_LANGSUNG_RAHASIA', $reviewData->getContent());
        }

        $mhsDetail = $this->actingAs($this->mhs)->get(route('logbook.show', $child))->assertOk();
        $mhsDetail->assertSee('UMPAN_BALIK_INDUK_DRAF_LANGSUNG_RAHASIA')
            ->assertSee('KOMENTAR_INDUK_DRAF_LANGSUNG_RAHASIA');

        $mhsReviewData = $this->actingAs($this->mhs)->getJson(route('logbook.review-data', $child))->assertOk();
        $mhsReviewData->assertJsonPath('entry.parent_entry_id', $draftParent->id);
    }

    public function test_kakek_draf_tidak_menampilkan_umpan_balik_dan_komentarnya_kepada_dosen(): void
    {
        $grandDraft = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 1,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Kakek draf',
            'progres_kendala' => 'Draf kakek belum dikirim.',
            'status' => LogbookEntry::STATUS_REVISION_IN_PROGRESS,
            'submitted_at' => null,
            'feedback_dosen' => 'UMPAN_BALIK_KAKEK_DRAF_RAHASIA',
        ]);

        $grandDraft->comments()->create([
            'user_id' => $this->dosen3->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'KOMENTAR_KAKEK_DRAF_RAHASIA',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);

        $parent = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'parent_entry_id' => $grandDraft->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 2,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Induk tengah terlihat',
            'progres_kendala' => 'Induk tengah sudah dikirim.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now()->subMinute(),
            'feedback_dosen' => 'UMPAN_BALIK_INDUK_TENGAH_TERLIHAT',
        ]);

        $parent->comments()->create([
            'user_id' => $this->dosen3->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'KOMENTAR_INDUK_TENGAH_TERLIHAT',
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);

        $child = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'parent_entry_id' => $parent->id,
            'dosen_id' => $this->dosen3->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 3,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Anak dari induk berkakek draf',
            'progres_kendala' => 'Revisi anak sudah dikirim.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'feedback_dosen' => 'UMPAN_BALIK_ANAK_BERKAKEK_DRAF',
        ]);

        foreach ($this->dosenPembaca() as $dosen) {
            $quick = $this->actingAs($dosen)->get(route('quick-review.index', ['item' => $child->id]))->assertOk();
            $quick->assertDontSee('UMPAN_BALIK_KAKEK_DRAF_RAHASIA')
                ->assertDontSee('KOMENTAR_KAKEK_DRAF_RAHASIA')
                ->assertDontSee(route('logbook.show', $grandDraft), false)
                ->assertSee('UMPAN_BALIK_INDUK_TENGAH_TERLIHAT')
                ->assertSee('KOMENTAR_INDUK_TENGAH_TERLIHAT');

            $detail = $this->actingAs($dosen)->get(route('logbook.show', $child))->assertOk();
            $detail->assertDontSee('UMPAN_BALIK_KAKEK_DRAF_RAHASIA')
                ->assertDontSee('KOMENTAR_KAKEK_DRAF_RAHASIA')
                ->assertDontSee(route('logbook.show', $grandDraft), false)
                ->assertSee('UMPAN_BALIK_INDUK_TENGAH_TERLIHAT')
                ->assertSee('KOMENTAR_INDUK_TENGAH_TERLIHAT');

            $childData = $this->actingAs($dosen)->getJson(route('logbook.review-data', $child))->assertOk();
            $childData->assertJsonPath('entry.parent_entry_id', $parent->id);
            $this->assertStringNotContainsString('KOMENTAR_KAKEK_DRAF_RAHASIA', $childData->getContent());

            $parentData = $this->actingAs($dosen)->getJson(route('logbook.review-data', $parent))->assertOk();
            $parentData->assertJsonPath('entry.parent_entry_id', null);
            $this->assertStringNotContainsString('UMPAN_BALIK_KAKEK_DRAF_RAHASIA', $parentData->getContent());
            $this->assertStringNotContainsString('KOMENTAR_KAKEK_DRAF_RAHASIA', $parentData->getContent());
        }

        $mhsDetail = $this->actingAs($this->mhs)->get(route('logbook.show', $child))->assertOk();
        $mhsDetail->assertSee('KOMENTAR_KAKEK_DRAF_RAHASIA')
            ->assertSee('UMPAN_BALIK_INDUK_TENGAH_TERLIHAT');

        $mhsParentData = $this->actingAs($this->mhs)->getJson(route('logbook.review-data', $parent))->assertOk();
        $mhsParentData->assertJsonPath('entry.parent_entry_id', $grandDraft->id);
    }
}
