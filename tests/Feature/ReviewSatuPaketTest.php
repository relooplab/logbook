<?php

namespace Tests\Feature;

use App\Events\PdfCommentCreated;
use App\Models\Achievement;
use App\Models\LogbookEntry;
use App\Models\LogbookReviewRequest;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\PdfCommentReply;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Services\Logbook\PdfCommentPublicationService;
use App\Services\Logbook\ReviewRoundService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Schema\Blueprint;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReviewSatuPaketTest extends TestCase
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

        $suffix = substr(md5(uniqid('', true)), 0, 8);
        $this->dosen = $this->makeUser('Dosen Paket '.$suffix, 'dosen');
        $this->dosen2 = $this->makeUser('Dosen Paket Dua '.$suffix, 'dosen');
        $this->mhs = $this->makeUser('Mhs Paket '.$suffix, 'mahasiswa');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'pembimbing_2_id' => $this->dosen2->id,
            'judul_ta' => 'Judul Paket '.$suffix,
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
        ], $extra, $role === 'mahasiswa' ? ['nim' => 'PKT'.substr(md5(uniqid()), 0, 7)] : [],
        $role === 'dosen' ? ['nidn' => 'PKT'.substr(md5(uniqid()), 0, 7)] : []));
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

    private function annotate(LogbookEntry $entry, User $user, string $text, int $page = 2): array
    {
        return $this->actingAs($user)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => $page,
            'pos_x' => 0.1,
            'pos_y' => 0.2,
            'x2' => 0.4,
            'y2' => 0.35,
        ], $this->versions($entry)))->assertCreated()->json();
    }

    private function project(LogbookEntry $entry, User $user): array
    {
        return $this->actingAs($user)->getJson(route('logbook.review-data', $entry->id))
            ->assertOk()->json();
    }

    private function token(LogbookEntry $entry, User $user): string
    {
        return $this->project($entry, $user)['entry']['review_token'];
    }

    private function makeSubmittedLogbook(string $topik = 'Topik Paket', int $annotations = 1): LogbookEntry
    {
        $res = $this->actingAs($this->mhs)->postJson(route('logbook.store-draft'), [
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => $topik,
            'progres_kendala' => 'Ringkasan awal.',
            'confirm_new_despite_revision' => 1,
            'lampiran' => $this->pdf(),
        ])->assertCreated();
        $entry = LogbookEntry::findOrFail($res->json('entry_id'));

        for ($i = 0; $i < $annotations; $i++) {
            $this->annotate($entry, $this->mhs, 'Catatan mahasiswa '.$topik.' '.$i, 2 + $i);
            $entry->refresh();
        }

        $this->actingAs($this->mhs)->postJson(route('logbook.submit', $entry->id), array_merge([
            'confirm_new_despite_revision' => 1,
        ], $this->versions($entry)))->assertOk();

        return $entry->fresh();
    }

    private function decisionNotifications(User $user, string $subject): int
    {
        return Notification::sent($user, ActivityNotification::class)
            ->filter(fn (ActivityNotification $n) => $n->subject === $subject)
            ->count();
    }

    public function test_komentar_dan_balasan_dosen_saat_submitted_draf_dan_tersembunyi_dari_mahasiswa(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Draf');
        $studentComment = $entry->comments()->where('user_id', $this->mhs->id)->firstOrFail();

        $draftCommentText = 'RAHASIA_KOMENTAR_DRAF_'.uniqid();
        $draftReplyText = 'RAHASIA_BALASAN_DRAF_'.uniqid();

        $commentRes = $this->actingAs($this->dosen)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $draftCommentText,
            'page_number' => 5,
            'pos_x' => 0.1,
            'pos_y' => 0.2,
            'x2' => 0.3,
            'y2' => 0.4,
        ], $this->versions($entry)))->assertCreated();

        $draftComment = PdfComment::findOrFail($commentRes->json('id'));
        $this->assertNull($draftComment->published_at);
        Notification::assertNotSentTo($this->mhs, ActivityNotification::class);
        Notification::assertSentTo($this->dosen2, ActivityNotification::class);

        $this->actingAs($this->dosen)->postJson(route('pdf-comments.reply', $studentComment->id), [
            'reply' => $draftReplyText,
        ])->assertOk();

        $draftReply = PdfCommentReply::where('body', $draftReplyText)->firstOrFail();
        $this->assertNull($draftReply->published_at);
        Notification::assertNotSentTo($this->mhs, ActivityNotification::class);

        // Broadcast draf tidak boleh memuat channel mahasiswa.
        $channels = array_map(fn ($c) => (string) $c, (new PdfCommentCreated($draftComment->fresh()))->broadcastOn());
        $this->assertNotContains('private-user.'.$this->mhs->id, $channels);

        // Mahasiswa tidak melihat draf lewat JSON komentar, show, workspace, maupun proyeksi.
        $mhsComments = $this->actingAs($this->mhs)->getJson(route('logbook.pdf.comments', ['logbook' => $entry, 'type' => PdfComment::FILE_TYPE_DRAFT]))
            ->assertOk()->json();
        $this->assertStringNotContainsString($draftCommentText, json_encode($mhsComments));
        $this->assertStringNotContainsString($draftReplyText, json_encode($mhsComments));

        $this->actingAs($this->mhs)->get(route('logbook.show', $entry))
            ->assertOk()
            ->assertDontSee($draftCommentText, false)
            ->assertDontSee($draftReplyText, false);

        $workspace = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $entry))
            ->assertOk()->json();
        $this->assertStringNotContainsString($draftCommentText, json_encode($workspace));
        $this->assertStringNotContainsString($draftReplyText, json_encode($workspace));

        $projection = $this->project($entry, $this->mhs);
        $this->assertStringNotContainsString($draftCommentText, json_encode($projection));
        $this->assertStringNotContainsString($draftReplyText, json_encode($projection));

        // Dosen pembimbing lain tetap melihat komentar dan balasan draf.
        $dosenComments = $this->actingAs($this->dosen2)->getJson(route('logbook.pdf.comments', ['logbook' => $entry, 'type' => PdfComment::FILE_TYPE_DRAFT]))
            ->assertOk()->json();
        $this->assertStringContainsString($draftCommentText, json_encode($dosenComments));
        $this->assertStringContainsString($draftReplyText, json_encode($dosenComments));
    }

    public function test_setujui_minta_revisi_dan_arsipkan_menerbitkan_semua_draf_dengan_satu_notifikasi(): void
    {
        $scenarios = [
            'approve' => ['subject' => 'Entri Disetujui', 'status' => LogbookEntry::STATUS_APPROVED],
            'revisi' => ['subject' => 'Permintaan Revisi', 'status' => LogbookEntry::STATUS_REVISI],
            'archive' => ['subject' => 'Entri Diarsipkan', 'status' => LogbookEntry::STATUS_ARCHIVED],
        ];

        foreach ($scenarios as $decision => $expect) {
            $entry = $this->makeSubmittedLogbook('Topik '.$decision);
            $studentComment = $entry->comments()->where('user_id', $this->mhs->id)->firstOrFail();

            // Dua dosen membuat draf komentar; satu balasan draf PDF; satu baris dosen_reply draf.
            $this->actingAs($this->dosen)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
                'file_type' => PdfComment::FILE_TYPE_DRAFT,
                'comment' => 'Draf dosen satu '.$decision,
                'page_number' => 3,
                'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.35,
            ], $this->versions($entry)))->assertCreated();
            $this->actingAs($this->dosen2)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
                'file_type' => PdfComment::FILE_TYPE_DRAFT,
                'comment' => 'Draf dosen dua '.$decision,
                'page_number' => 4,
                'pos_x' => 0.2, 'pos_y' => 0.2, 'x2' => 0.4, 'y2' => 0.35,
            ], $this->versions($entry)))->assertCreated();
            $this->actingAs($this->dosen)->postJson(route('pdf-comments.reply', $studentComment->id), [
                'reply' => 'Balasan draf PDF '.$decision,
            ])->assertOk();
            $this->actingAs($this->dosen)->postJson(route('logbook.jawaban-reply', $entry->id), [
                'index' => 0,
                'reply' => 'Balasan draf baris '.$decision,
            ])->assertOk();

            $commentIds = PdfComment::where('logbook_entry_id', $entry->id)->pluck('id')->all();
            $draftCommentIds = PdfComment::where('logbook_entry_id', $entry->id)
                ->where('user_id', '!=', $this->mhs->id)->pluck('id')->all();
            $replyIds = PdfCommentReply::whereIn('pdf_comment_id', $commentIds)->pluck('id')->all();
            $this->assertCount(2, $draftCommentIds);
            $this->assertNotEmpty($replyIds);
            $fixed = '2026-01-01 00:00:00';
            DB::table('pdf_comments')->whereIn('id', $commentIds)->update(['updated_at' => $fixed]);
            DB::table('pdf_comment_replies')->whereIn('id', $replyIds)->update(['updated_at' => $fixed]);

            // Pastikan draf belum terbit (komentar mahasiswa memang sudah terbit).
            $this->assertSame(0, PdfComment::whereIn('id', $draftCommentIds)->whereNotNull('published_at')->count());
            $this->assertSame(0, PdfCommentReply::whereIn('id', $replyIds)->whereNotNull('published_at')->count());

            $token = $this->token($entry, $this->dosen);
            if ($decision === 'approve') {
                $this->actingAs($this->dosen)->postJson(route('logbook.approve', $entry->id), [
                    'review_token' => $token,
                    'confirm_unreviewed' => 1,
                ])->assertOk();
            } elseif ($decision === 'revisi') {
                $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $entry->id), [
                    'review_token' => $token,
                    'feedback_dosen' => 'Mohon lengkapi pembahasan hasil pengujian pada dokumen.',
                ])->assertOk();
            } else {
                $this->actingAs($this->dosen)->postJson(route('logbook.archive', $entry->id), [
                    'review_token' => $token,
                    'archive_reason' => 'Dokumen dibahas langsung.',
                ])->assertOk();
            }

            $this->assertSame($expect['status'], $entry->fresh()->status);
            $this->assertSame(count($commentIds), PdfComment::whereIn('id', $commentIds)->whereNotNull('published_at')->count());
            $this->assertSame(count($replyIds), PdfCommentReply::whereIn('id', $replyIds)->whereNotNull('published_at')->count());
            // Penerbitan tidak mengubah updated_at komentar/balasan.
            $this->assertSame(0, PdfComment::whereIn('id', $commentIds)->where('updated_at', '!=', $fixed)->count());
            $this->assertSame(0, PdfCommentReply::whereIn('id', $replyIds)->where('updated_at', '!=', $fixed)->count());

            $row = $entry->fresh()->riwayat_perbaikan[0];
            $this->assertArrayNotHasKey('dosen_reply_draft', $row);
            $this->assertSame('Balasan draf baris '.$decision, $row['dosen_reply'] ?? null);

            // Tepat satu notifikasi keputusan; tidak ada notifikasi komentar draf ke mahasiswa.
            $this->assertSame(1, $this->decisionNotifications($this->mhs, $expect['subject']), 'Notifikasi keputusan '.$decision);
            $this->assertSame(0, Notification::sent($this->mhs, ActivityNotification::class)
                ->filter(fn (ActivityNotification $n) => in_array($n->subject, ['Komentar PDF Baru', 'Balasan Komentar PDF', 'Balasan Jawaban'], true))
                ->count());

            // Mahasiswa sekarang melihat komentar dan balasan.
            $mhsComments = $this->actingAs($this->mhs)->getJson(route('logbook.pdf.comments', ['logbook' => $entry, 'type' => PdfComment::FILE_TYPE_DRAFT]))
                ->assertOk()->json();
            $this->assertStringContainsString('Draf dosen satu '.$decision, json_encode($mhsComments));
            $this->assertStringContainsString('Draf dosen dua '.$decision, json_encode($mhsComments));
            $this->assertStringContainsString('Balasan draf PDF '.$decision, json_encode($mhsComments));
        }
    }

    public function test_keputusan_gagal_tidak_menerbitkan_apa_pun(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Gagal');
        $studentComment = $entry->comments()->where('user_id', $this->mhs->id)->firstOrFail();
        $this->actingAs($this->dosen)->postJson(route('pdf-comments.reply', $studentComment->id), [
            'reply' => 'Balasan draf PDF yang tidak boleh terbit.',
        ])->assertOk();
        $this->actingAs($this->dosen)->postJson(route('logbook.jawaban-reply', $entry->id), [
            'index' => 0,
            'reply' => 'Balasan draf baris yang tidak boleh terbit.',
        ])->assertOk();

        $draftReplyId = (int) PdfCommentReply::where('body', 'Balasan draf PDF yang tidak boleh terbit.')->value('id');
        $this->assertNull(PdfCommentReply::findOrFail($draftReplyId)->published_at);

        // Validasi pesan < 20 huruf tanpa permintaan → transaksi batal.
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $entry->id), [
            'review_token' => $this->token($entry, $this->dosen),
            'feedback_dosen' => 'Terlalu pendek',
        ])->assertStatus(422);

        $this->assertNull(PdfCommentReply::findOrFail($draftReplyId)->published_at);
        $this->assertTrue((bool) ($entry->fresh()->riwayat_perbaikan[0]['dosen_reply_draft'] ?? false));
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $entry->fresh()->status);
        $this->assertSame(0, LogbookReviewRequest::where('logbook_entry_id', $entry->id)->count());

        // Token usang → ditolak tanpa menerbitkan.
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $entry->id), [
            'review_token' => 'token-usang',
            'feedback_dosen' => 'Pesan cukup panjang tetapi token sudah usang sekali.',
        ])->assertStatus(409);

        $this->assertNull(PdfCommentReply::findOrFail($draftReplyId)->published_at);
        $this->assertTrue((bool) ($entry->fresh()->riwayat_perbaikan[0]['dosen_reply_draft'] ?? false));
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $entry->fresh()->status);
        $this->assertSame(0, LogbookReviewRequest::where('logbook_entry_id', $entry->id)->count());
        $this->assertSame(0, Notification::sent($this->mhs, ActivityNotification::class)->count());
    }

    public function test_komentar_pada_pdf_induk_saat_revisi_anak_direview_ikut_draf_dan_terbit_saat_anak_diputuskan(): void
    {
        $parent = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'tanggal_bimbingan' => now()->subDays(2)->toDateString(),
            'topik' => 'Induk utas',
            'progres_kendala' => 'Ringkasan induk.',
            'status' => LogbookEntry::STATUS_APPROVED,
            'submitted_at' => now()->subDays(2),
            'reviewed_at' => now()->subDay(),
        ]);
        $child = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'parent_entry_id' => $parent->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_REVISI,
            'revision_round' => 1,
            'tanggal_pengiriman' => now()->toDateString(),
            'topik' => 'Revisi anak',
            'progres_kendala' => 'Ringkasan revisi.',
            'status' => LogbookEntry::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        $secret = 'KOMENTAR_INDUK_SAAT_ANAK_DIREVIEW_'.uniqid();
        $commentRes = $this->actingAs($this->dosen)->postJson(route('logbook.pdf.store-comment', $parent->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $secret,
            'page_number' => 2,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.35,
        ], $this->versions($parent)))->assertCreated();
        $commentId = (int) $commentRes->json('id');
        $this->assertNull(PdfComment::findOrFail($commentId)->published_at);

        // Belum terlihat mahasiswa karena masih ada anak submitted.
        $mhsComments = $this->actingAs($this->mhs)->getJson(route('logbook.pdf.comments', ['logbook' => $parent, 'type' => PdfComment::FILE_TYPE_DRAFT]))
            ->assertOk()->json();
        $this->assertStringNotContainsString($secret, json_encode($mhsComments));

        // Keputusan atas anak menerbitkan draf seluruh utas, termasuk komentar di induk.
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $child->id), [
            'review_token' => $this->token($child, $this->dosen),
            'confirm_unreviewed' => 1,
        ])->assertOk();
        $this->assertNotNull(PdfComment::findOrFail($commentId)->published_at);

        $mhsComments = $this->actingAs($this->mhs)->getJson(route('logbook.pdf.comments', ['logbook' => $parent, 'type' => PdfComment::FILE_TYPE_DRAFT]))
            ->assertOk()->json();
        $this->assertStringContainsString($secret, json_encode($mhsComments));
    }

    public function test_komentar_dosen_setelah_keputusan_langsung_terbit_dan_ternotifikasi(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Setelah Keputusan');
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $entry->id), [
            'review_token' => $this->token($entry, $this->dosen),
            'confirm_unreviewed' => 1,
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_APPROVED, $entry->fresh()->status);

        Notification::fake();
        $text = 'KOMENTAR_SETELAH_KEPUTUSAN_'.uniqid();
        $res = $this->actingAs($this->dosen)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $text,
            'page_number' => 2,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.35,
        ], $this->versions($entry)))->assertCreated();

        $comment = PdfComment::findOrFail($res->json('id'));
        $this->assertNotNull($comment->published_at);
        Notification::assertSentTo($this->mhs, ActivityNotification::class, fn ($n) => $n->subject === 'Komentar PDF Baru');

        $mhsComments = $this->actingAs($this->mhs)->getJson(route('logbook.pdf.comments', ['logbook' => $entry, 'type' => PdfComment::FILE_TYPE_DRAFT]))
            ->assertOk()->json();
        $this->assertStringContainsString($text, json_encode($mhsComments));

        // Balasan dosen setelah keputusan juga langsung terbit dan memberi tahu.
        $studentComment = $entry->comments()->where('user_id', $this->mhs->id)->firstOrFail();
        Notification::fake();
        $this->actingAs($this->dosen)->postJson(route('pdf-comments.reply', $studentComment->id), [
            'reply' => 'Balasan setelah keputusan.',
        ])->assertOk();
        $reply = PdfCommentReply::where('body', 'Balasan setelah keputusan.')->firstOrFail();
        $this->assertNotNull($reply->published_at);
        Notification::assertSentTo($this->mhs, ActivityNotification::class, fn ($n) => $n->subject === 'Balasan Komentar PDF');
    }

    public function test_reopen_komentar_baru_draf_komentar_lama_tetap_terlihat(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Reopen');
        $old = 'KOMENTAR_LAMA_TERBIT_'.uniqid();
        $this->actingAs($this->dosen)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $old,
            'page_number' => 2,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.35,
        ], $this->versions($entry)))->assertCreated();
        $this->actingAs($this->dosen)->postJson(route('logbook.approve', $entry->id), [
            'review_token' => $this->token($entry, $this->dosen),
            'confirm_unreviewed' => 1,
        ])->assertOk();

        $this->actingAs($this->dosen)->postJson(route('logbook.reopen', $entry->id), [
            'review_token' => $this->token($entry->fresh(), $this->dosen),
        ])->assertOk();
        $this->assertSame(LogbookEntry::STATUS_SUBMITTED, $entry->fresh()->status);

        $new = 'KOMENTAR_BARU_DRAF_'.uniqid();
        $this->actingAs($this->dosen)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $new,
            'page_number' => 3,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.35,
        ], $this->versions($entry)))->assertCreated();
        $this->assertNull(PdfComment::where('comment', $new)->firstOrFail()->published_at);
        $this->assertNotNull(PdfComment::where('comment', $old)->firstOrFail()->published_at);

        $mhsComments = $this->actingAs($this->mhs)->getJson(route('logbook.pdf.comments', ['logbook' => $entry, 'type' => PdfComment::FILE_TYPE_DRAFT]))
            ->assertOk()->json();
        $this->assertStringContainsString($old, json_encode($mhsComments));
        $this->assertStringNotContainsString($new, json_encode($mhsComments));

        $workspace = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $entry))
            ->assertOk()->json();
        $this->assertStringContainsString($old, json_encode($workspace));
        $this->assertStringNotContainsString($new, json_encode($workspace));

        $this->actingAs($this->mhs)->get(route('logbook.show', $entry))
            ->assertOk()
            ->assertDontSee($new, false);
    }

    public function test_dosen_reply_draf_tersembunyi_lalu_terbit_saat_keputusan_dan_baris_lama_tetap_terlihat(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Balasan Baris', 2);
        $rows = $entry->fresh()->riwayat_perbaikan;
        $this->assertCount(2, $rows);

        $oldReply = 'BALASAN_LAMA_TANPA_PENANDA_'.uniqid();
        $rows[0]['dosen_reply'] = $oldReply;
        $rows[0]['dosen_reply_at'] = now()->subDay()->toIso8601String();
        unset($rows[0]['dosen_reply_draft']);
        $entry->update(['riwayat_perbaikan' => $rows]);

        Notification::fake();
        $newReply = 'BALASAN_DRAF_BARU_'.uniqid();
        $this->actingAs($this->dosen)->postJson(route('logbook.jawaban-reply', $entry->id), [
            'index' => 1,
            'reply' => $newReply,
        ])->assertOk();

        $stored = $entry->fresh()->riwayat_perbaikan;
        $this->assertTrue((bool) ($stored[1]['dosen_reply_draft'] ?? false));
        Notification::assertNotSentTo($this->mhs, ActivityNotification::class);

        // Mahasiswa melihat balasan lama, tidak melihat balasan draf.
        $this->actingAs($this->mhs)->get(route('logbook.show', $entry))
            ->assertOk()
            ->assertSee($oldReply, false)
            ->assertDontSee($newReply, false);

        $workspace = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $entry))
            ->assertOk()->json();
        $this->assertStringContainsString($oldReply, json_encode($workspace));
        $this->assertStringNotContainsString($newReply, json_encode($workspace));
        $this->assertArrayNotHasKey('dosen_reply', $workspace['rows'][1]);

        $projection = $this->project($entry, $this->mhs);
        $this->assertStringNotContainsString($newReply, json_encode($projection));

        // Ack balasan draf = 404; balasan lama (tanpa penanda) tetap bisa di-ack.
        $this->actingAs($this->mhs)->postJson(route('logbook.jawaban-ack', $entry->id), ['index' => 1])
            ->assertNotFound();
        $this->actingAs($this->mhs)->postJson(route('logbook.jawaban-ack', $entry->id), ['index' => 0])
            ->assertOk();

        // Ekspor catatan perbaikan mahasiswa tidak memuat balasan draf.
        $this->actingAs($this->mhs);
        $exportHtml = view('exports.catatan-perbaikan', [
            'logbook' => $entry->fresh(),
            'riwayat' => $entry->fresh()->riwayat_perbaikan,
            'pesan' => null,
        ])->render();
        $this->assertStringContainsString($oldReply, $exportHtml);
        $this->assertStringNotContainsString($newReply, $exportHtml);

        // Stored PDF catatan perbaikan juga aman sebelum keputusan.
        app(\App\Services\Logbook\CatatanPerbaikanExporter::class)->generate($entry->fresh());
        $pathBefore = $entry->fresh()->catatan_perbaikan_path;
        $this->assertNotNull($pathBefore);
        $bytesBefore = Storage::disk('local')->get($pathBefore);

        // Keputusan menerbitkan balasan draf dan menghapus penandanya.
        $this->actingAs($this->dosen)->postJson(route('logbook.request-revisi', $entry->id), [
            'review_token' => $this->token($entry, $this->dosen),
            'feedback_dosen' => 'Mohon lengkapi pembahasan hasil pengujian pada dokumen.',
        ])->assertOk();

        $after = $entry->fresh()->riwayat_perbaikan;
        $this->assertArrayNotHasKey('dosen_reply_draft', $after[1]);
        $this->assertSame($newReply, $after[1]['dosen_reply']);
        $this->assertSame($oldReply, $after[0]['dosen_reply']);

        $workspaceAfter = $this->actingAs($this->mhs)->getJson(route('logbook.workspace-data', $entry))
            ->assertOk()->json();
        $this->assertStringContainsString($newReply, json_encode($workspaceAfter));
        $this->assertArrayHasKey('dosen_reply', $workspaceAfter['rows'][1]);

        $this->actingAs($this->mhs)->get(route('logbook.show', $entry))
            ->assertOk()
            ->assertSee($oldReply, false)
            ->assertSee($newReply, false);

        $this->actingAs($this->mhs);
        $exportAfter = view('exports.catatan-perbaikan', [
            'logbook' => $entry->fresh(),
            'riwayat' => $entry->fresh()->riwayat_perbaikan,
            'pesan' => null,
        ])->render();
        $this->assertStringContainsString($newReply, $exportAfter);

        // PDF tersimpan disegarkan setelah keputusan.
        $pathAfter = $entry->fresh()->catatan_perbaikan_path;
        $this->assertNotNull($pathAfter);
        $bytesAfter = Storage::disk('local')->get($pathAfter);
        $this->assertNotSame($bytesBefore, $bytesAfter);
    }

    public function test_mahasiswa_membalas_pdf_403_dan_komentar_draf_404_tanpa_perubahan(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik 403');
        $studentComment = $entry->comments()->where('user_id', $this->mhs->id)->firstOrFail();

        $this->actingAs($this->mhs)->postJson(route('pdf-comments.reply', $studentComment->id), [
            'reply' => 'Balasan mahasiswa tidak boleh.',
        ])->assertForbidden()
            ->assertJsonPath('message', 'Jawab lewat Kirim Perbaikan. Untuk bertanya, pakai Diskusikan entri ini.');
        $this->assertSame(0, $studentComment->replies()->count());
        $this->assertNull($studentComment->fresh()->reply);

        $draftText = 'DRAF_TIDAK_TERLIHAT_'.uniqid();
        $draftRes = $this->actingAs($this->dosen)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => $draftText,
            'page_number' => 4,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.35,
        ], $this->versions($entry)))->assertCreated();
        $draft = PdfComment::findOrFail($draftRes->json('id'));

        $this->actingAs($this->mhs)->postJson(route('pdf-comments.reply', $draft->id), ['reply' => 'Coba balas draf.'])->assertNotFound();
        $this->actingAs($this->mhs)->postJson(route('pdf-comments.resolve', $draft->id))->assertNotFound();
        $this->actingAs($this->mhs)->patchJson(route('pdf-comments.update', $draft->id), ['comment' => 'Ubah draf.'])->assertNotFound();
        $this->actingAs($this->mhs)->deleteJson(route('pdf-comments.destroy', $draft->id))->assertNotFound();

        $fresh = $draft->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame($draftText, $fresh->comment);
        $this->assertSame(PdfComment::STATUS_OPEN, $fresh->resolution_status);
        $this->assertNull($fresh->published_at);

        // Dosen reviewer tetap bisa membalas.
        $this->actingAs($this->dosen)->postJson(route('pdf-comments.reply', $studentComment->id), [
            'reply' => 'Balasan dosen sah.',
        ])->assertOk();
        $this->assertDatabaseHas('pdf_comment_replies', [
            'pdf_comment_id' => $studentComment->id,
            'body' => 'Balasan dosen sah.',
        ]);
    }

    public function test_broadcast_komentar_draf_tanpa_channel_mahasiswa_dan_komentar_terbit_dengan_channel(): void
    {
        $entry = $this->makeSubmittedLogbook('Topik Broadcast');
        $draftRes = $this->actingAs($this->dosen)->postJson(route('logbook.pdf.store-comment', $entry->id), array_merge([
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'comment' => 'Draf broadcast.',
            'page_number' => 2,
            'pos_x' => 0.1, 'pos_y' => 0.2, 'x2' => 0.3, 'y2' => 0.35,
        ], $this->versions($entry)))->assertCreated();
        $draft = PdfComment::findOrFail($draftRes->json('id'));
        $draftChannels = array_map(fn ($c) => (string) $c, (new PdfCommentCreated($draft->fresh()))->broadcastOn());
        $this->assertNotContains('private-user.'.$this->mhs->id, $draftChannels);
        $this->assertContains('private-user.'.$this->dosen->id, $draftChannels);

        $studentComment = $entry->comments()->where('user_id', $this->mhs->id)->firstOrFail();
        $publishedChannels = array_map(fn ($c) => (string) $c, (new PdfCommentCreated($studentComment->fresh()))->broadcastOn());
        $this->assertContains('private-user.'.$this->mhs->id, $publishedChannels);
    }

    public function test_sanitasi_baris_mempertahankan_penanda_lama_tetapi_menolak_suntikan_mahasiswa(): void
    {
        $draft = LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => 1,
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Draf penanda',
            'status' => LogbookEntry::STATUS_DRAFT,
            'lampiran_path' => 'lampiran/uji.pdf',
            'lampiran_original_name' => 'uji.pdf',
            'file_version' => 1,
            'content_version' => 1,
        ]);
        Storage::disk('local')->put('lampiran/uji.pdf', "%PDF-1.4\n% uji\n");
        $ann = $this->annotate($draft, $this->mhs, 'Anotasi untuk penanda.', 1);
        $rows = $draft->fresh()->riwayat_perbaikan;
        $rows[0]['dosen_reply'] = 'Balasan draf.';
        $rows[0]['dosen_reply_at'] = now()->toIso8601String();
        $rows[0]['dosen_reply_draft'] = true;
        $draft->update(['riwayat_perbaikan' => $rows]);

        // Input mahasiswa mencoba menghapus penanda dan menyuntik balasan.
        $input = $rows;
        unset($input[0]['dosen_reply_draft']);
        $input[0]['dosen_reply'] = 'Suntikan jahat.';
        $this->actingAs($this->mhs)->putJson(route('logbook.update', $draft), array_merge([
            'tanggal_bimbingan' => now()->toDateString(),
            'topik' => 'Draf penanda',
            'riwayat_perbaikan' => $input,
        ], $this->versions($draft)))->assertOk();

        $after = $draft->fresh()->riwayat_perbaikan[0];
        $this->assertTrue((bool) ($after['dosen_reply_draft'] ?? false));
        $this->assertSame('Balasan draf.', $after['dosen_reply']);

        $public = app(\App\Services\Logbook\LogbookEvidenceService::class)
            ->publicRows($draft->fresh(), null, $this->mhs);
        $this->assertArrayNotHasKey('dosen_reply', $public[0]);
        $this->assertArrayNotHasKey('dosen_reply_draft', $public[0]);
    }

    public function test_migrasi_published_at_backfill_baris_lama_dan_down_bekerja(): void
    {
        $path = sys_get_temp_dir().'/paket_mig_'.uniqid().'.sqlite';
        touch($path);
        $originalConnection = DB::getDefaultConnection();
        config(['database.connections.migration_test' => [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);
        DB::purge('migration_test');
        DB::setDefaultConnection('migration_test');

        try {
            Schema::create('pdf_comments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('logbook_entry_id');
                $table->unsignedBigInteger('user_id');
                $table->string('file_type');
                $table->unsignedInteger('page_number');
                $table->text('comment');
                $table->boolean('is_resolved')->default(false);
                $table->timestamps();
            });
            Schema::create('pdf_comment_replies', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('pdf_comment_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->text('body');
                $table->timestamps();
            });

            $oldCreated = '2025-01-02 03:04:05';
            $oldUpdated = '2025-05-06 07:08:09';
            $commentId = DB::table('pdf_comments')->insertGetId([
                'logbook_entry_id' => 1,
                'user_id' => 1,
                'file_type' => 'draft',
                'page_number' => 1,
                'comment' => 'Lama',
                'is_resolved' => 0,
                'created_at' => $oldCreated,
                'updated_at' => $oldUpdated,
            ]);
            DB::table('pdf_comments')->insert([
                'logbook_entry_id' => 1,
                'user_id' => 1,
                'file_type' => 'draft',
                'page_number' => 1,
                'comment' => 'Tanpa created_at',
                'is_resolved' => 0,
                'created_at' => null,
                'updated_at' => $oldUpdated,
            ]);
            $replyId = DB::table('pdf_comment_replies')->insertGetId([
                'pdf_comment_id' => $commentId,
                'user_id' => 1,
                'body' => 'Balasan lama',
                'created_at' => $oldCreated,
                'updated_at' => $oldUpdated,
            ]);

            $migration = require database_path('migrations/2026_12_28_000100_add_published_at_to_pdf_comments_and_replies.php');
            $migration->up();

            $this->assertTrue(Schema::hasColumn('pdf_comments', 'published_at'));
            $this->assertTrue(Schema::hasColumn('pdf_comment_replies', 'published_at'));
            $first = DB::table('pdf_comments')->where('id', $commentId)->first();
            $this->assertSame($oldCreated, $first->published_at);
            $this->assertSame($oldUpdated, $first->updated_at);
            $second = DB::table('pdf_comments')->where('comment', 'Tanpa created_at')->first();
            $this->assertNotNull($second->published_at);
            $this->assertSame($oldUpdated, $second->updated_at);
            $reply = DB::table('pdf_comment_replies')->where('id', $replyId)->first();
            $this->assertSame($oldCreated, $reply->published_at);
            $this->assertSame($oldUpdated, $reply->updated_at);

            $migration->down();
            $this->assertFalse(Schema::hasColumn('pdf_comments', 'published_at'));
            $this->assertFalse(Schema::hasColumn('pdf_comment_replies', 'published_at'));
        } finally {
            DB::setDefaultConnection($originalConnection);
            DB::purge('migration_test');
            @unlink($path);
        }
    }
}
