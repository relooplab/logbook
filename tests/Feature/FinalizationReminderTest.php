<?php

namespace Tests\Feature;

use App\Models\FinalizationApproval;
use App\Models\Institution;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Notifications\FinalizationReviewRequested;
use App\Services\FinalizationReminderService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Builder 1 (G2): notifikasi email finalisasi terperinci + pengingat manual
 * (POST finalization.remind) dan otomatis (finalization:remind tiap jam).
 */
class FinalizationReminderTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        foreach (['mahasiswa', 'dosen', 'admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        Notification::fake();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string $name = 'User', ?int $institutionId = null): User
    {
        $id = uniqid();
        $user = User::create([
            'name' => $name.' '.$id,
            'email' => $id.'@t.test',
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'NIM'.$id : null,
            'nidn' => $role === 'dosen' ? 'NIDN'.$id : null,
            'institution_id' => $institutionId,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function program(
        array $roles,
        string $fase = 'sidang',
        string $jenis = 'ta',
        string $status = MahasiswaTa::STATUS_AKTIF,
        ?User $student = null,
        ?int $institutionId = null,
    ): MahasiswaTa {
        return MahasiswaTa::create(array_merge([
            'user_id' => ($student ?? $this->user('mahasiswa', 'Mhs'))->id,
            'institution_id' => $institutionId,
            'jenis' => $jenis,
            'fase' => $fase,
            'status_ta' => $status,
            'target_sesi' => 7,
        ], $roles));
    }

    private function finalization(MahasiswaTa $ta, array $attributes = []): ThesisFinalization
    {
        return $ta->finalization()->create($attributes);
    }

    private function reminderNotifications(User $user)
    {
        return Notification::sent($user, FinalizationReviewRequested::class)
            ->filter(fn (FinalizationReviewRequested $n) => $n->reminder === true)
            ->values();
    }

    /**
     * Fake dispatcher yang melempar exception untuk user tertentu (simulasi
     * kegagalan kirim tanpa email nyata) dan merekam percobaan.
     */
    private function dispatcherFailingFor(array $failingIds): NotificationFake
    {
        $fake = new class($failingIds) extends NotificationFake
        {
            public array $failingIds;

            public array $attemptedIds = [];

            public function __construct(array $failingIds)
            {
                $this->failingIds = $failingIds;
            }

            public function send($notifiables, $notification)
            {
                $this->sendNow($notifiables, $notification);
            }

            public function sendNow($notifiables, $notification, ?array $channels = null)
            {
                if (! $notifiables instanceof \Illuminate\Support\Collection && ! is_array($notifiables)) {
                    $notifiables = [$notifiables];
                }
                foreach ($notifiables as $notifiable) {
                    $this->attemptedIds[] = (int) $notifiable->getKey();
                    if (in_array((int) $notifiable->getKey(), $this->failingIds, true)) {
                        throw new \RuntimeException('Simulasi gagal kirim ke '.$notifiable->getKey());
                    }
                    parent::sendNow($notifiable, $notification, $channels);
                }
            }
        };
        Notification::swap($fake);

        return $fake;
    }

    /**
     * Ganti fake Notification dengan ChannelManager asli + antrean palsu,
     * sehingga kanal (database/mail) benar-benar dieksekusi saat notifyNow().
     */
    private function useRealChannels(): \Illuminate\Notifications\ChannelManager
    {
        $channels = new \Illuminate\Notifications\ChannelManager($this->app);
        $this->app->instance(\Illuminate\Notifications\ChannelManager::class, $channels);
        $this->app->instance(\Illuminate\Contracts\Notifications\Dispatcher::class, $channels);
        $this->app->instance(\Illuminate\Contracts\Notifications\Factory::class, $channels);

        return $channels;
    }

    // ---------------------------------------------------------------- Route & manual HTTP

    public function test_route_remind_post_dalam_grup_auth_dan_path_benar(): void
    {
        $route = Route::getRoutes()->getByName('finalization.remind');
        $this->assertNotNull($route);
        $this->assertContains('POST', $route->methods());
        $this->assertSame('finalisasi/{finalization}/ingatkan', $route->uri());
        $this->assertContains('auth', $route->gatherMiddleware());

        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'abstrak' => 'Isi',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(2),
        ]);

        $this->post(route('finalization.remind', $f))->assertRedirect(route('login'));
        Notification::assertNothingSent();
        $this->assertNull($f->fresh()->last_reminded_at);
    }

    public function test_manual_reminder_http_mengirim_satu_notifikasi_ke_reviewer_aktual_dedup(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $u1 = $this->user('dosen', 'U1');
        $u2 = $this->user('dosen', 'U2');
        $mhs = $this->user('mahasiswa', 'Mhs Manual');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
            'penguji_1_id' => $p1->id, // peran ganda: tetap satu notifikasi
            'penguji_2_id' => $u1->id,
        ], student: $mhs);
        $f = $this->finalization($ta, [
            'abstrak' => 'Isi abstrak',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(2),
            'keyword' => 'Kata kunci',
            'keyword_status' => 'draft',
            'cover_path' => 'finalization/c.pdf',
            'cover_status' => 'approved',
        ]);
        $url = route('finalization.review').'#finalisasi-'.$f->id;

        $this->actingAs($mhs)
            ->post(route('finalization.remind', $f))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        foreach ([$p1, $p2, $u1] as $reviewer) {
            Notification::assertSentToTimes($reviewer, FinalizationReviewRequested::class, 1);
            Notification::assertSentTo($reviewer, FinalizationReviewRequested::class, function (FinalizationReviewRequested $n) use ($f, $url, $mhs) {
                return $n->reminder === true
                    && $n->items === ['abstrak']
                    && $n->url === $url
                    && $n->subject === 'Periksa Berkas Finalisasi'
                    && $n->channels === ['database', 'mail']
                    && $n->finalization->id === $f->id
                    && str_starts_with($n->message, 'Pengingat:')
                    && str_contains($n->message, $mhs->name)
                    && str_contains($n->message, 'Abstrak')
                    && ! str_contains($n->message, 'Kata kunci');
            });
        }
        Notification::assertNotSentTo($u2, FinalizationReviewRequested::class);
        Notification::assertNotSentTo($mhs, FinalizationReviewRequested::class);

        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->last_reminded_at);
        $this->assertNull($fresh->abstrak_auto_reminded_at, 'Item <72 jam belum memenuhi syarat auto.');
    }

    public function test_manual_reminder_menolak_bukan_anggota_dosen_admin_program_nonaktif_dan_selesai(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $mhs = $this->user('mahasiswa', 'Mhs Aktif');
        $aktif = $this->program(['pembimbing_1_id' => $p1->id], student: $mhs);
        $fAktif = $this->finalization($aktif, ['abstrak' => 'A', 'abstrak_status' => 'submitted']);

        $bukanAnggota = $this->user('mahasiswa', 'Mhs Lain');
        $this->actingAs($bukanAnggota)->post(route('finalization.remind', $fAktif))->assertForbidden();
        $this->actingAs($p1)->post(route('finalization.remind', $fAktif))->assertForbidden();
        $admin = $this->user('admin', 'Admin');
        $this->actingAs($admin)->post(route('finalization.remind', $fAktif))->assertForbidden();

        $nonaktif = $this->program(['pembimbing_1_id' => $p1->id], status: MahasiswaTa::STATUS_NONAKTIF);
        $fNonaktif = $this->finalization($nonaktif, ['abstrak' => 'A', 'abstrak_status' => 'submitted']);
        $this->actingAs($nonaktif->mahasiswa)->post(route('finalization.remind', $fNonaktif))->assertForbidden();

        $selesai = $this->program(['pembimbing_1_id' => $p1->id], 'achievement');
        $fSelesai = $this->finalization($selesai, ['abstrak' => 'A', 'abstrak_status' => 'submitted']);
        $this->actingAs($selesai->mahasiswa)->post(route('finalization.remind', $fSelesai))->assertForbidden();

        $kpSelesai = $this->program(['pembimbing_1_id' => $p1->id], 'selesai', 'kp');
        $fKpSelesai = $this->finalization($kpSelesai, ['full_file_path' => 'x.pdf', 'full_file_status' => 'submitted']);
        $this->actingAs($kpSelesai->mahasiswa)->post(route('finalization.remind', $fKpSelesai))->assertForbidden();

        Notification::assertNothingSent();
        foreach ([$fAktif, $fNonaktif, $fSelesai, $fKpSelesai] as $f) {
            $this->assertNull($f->fresh()->last_reminded_at);
        }
    }

    public function test_manual_reminder_tidak_lintas_mahasiswa(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $mhsA = $this->user('mahasiswa', 'Mhs A');
        $mhsB = $this->user('mahasiswa', 'Mhs B');
        $taA = $this->program(['pembimbing_1_id' => $p1->id], student: $mhsA);
        $taB = $this->program(['pembimbing_1_id' => $p2->id], student: $mhsB);
        $fA = $this->finalization($taA, ['abstrak' => 'A', 'abstrak_status' => 'submitted', 'abstrak_submitted_at' => now()->subHours(80)]);
        $fB = $this->finalization($taB, ['abstrak' => 'B', 'abstrak_status' => 'submitted', 'abstrak_submitted_at' => now()->subHours(80)]);

        // Mahasiswa B menembak finalisasi mahasiswa A: ditolak, tidak ada efek.
        $this->actingAs($mhsB)->post(route('finalization.remind', $fA))->assertForbidden();
        Notification::assertNotSentTo($p1, FinalizationReviewRequested::class);
        $this->assertNull($fA->fresh()->last_reminded_at);
        $this->assertNull($fB->fresh()->last_reminded_at);

        // Milik sendiri tetap bisa.
        $this->actingAs($mhsB)->post(route('finalization.remind', $fB))->assertSessionHas('success');
        Notification::assertSentToTimes($p2, FinalizationReviewRequested::class, 1);
        Notification::assertNotSentTo($p1, FinalizationReviewRequested::class);
        $this->assertNull($fA->fresh()->last_reminded_at);
        $this->assertNotNull($fB->fresh()->last_reminded_at);
    }

    public function test_manual_reminder_validasi_tidak_ada_item_submitted_atau_penerima_valid(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');

        // Tidak ada item submitted (hanya draf).
        $taDraft = $this->program(['pembimbing_1_id' => $p1->id]);
        $fDraft = $this->finalization($taDraft, ['abstrak' => 'Draf', 'abstrak_status' => 'draft']);
        $this->actingAs($taDraft->mahasiswa)
            ->post(route('finalization.remind', $fDraft))
            ->assertRedirect()
            ->assertSessionHasErrors('finalization');
        $this->assertNull($fDraft->fresh()->last_reminded_at);

        // Submitted tetapi tidak ada pembimbing/penguji.
        $mhsKosong = $this->user('mahasiswa', 'Mhs Tanpa Dosen');
        $taKosong = $this->program([], student: $mhsKosong);
        $fKosong = $this->finalization($taKosong, ['abstrak' => 'A', 'abstrak_status' => 'submitted', 'abstrak_submitted_at' => now()->subHours(80)]);
        $this->actingAs($mhsKosong)
            ->post(route('finalization.remind', $fKosong))
            ->assertRedirect()
            ->assertSessionHasErrors('finalization');
        $this->assertNull($fKosong->fresh()->last_reminded_at);

        // Penerima bukan dosen (bukan penerima valid).
        $bukanDosen = $this->user('mahasiswa', 'Bukan Dosen');
        $mhsPalsu = $this->user('mahasiswa', 'Mhs Penerima Palsu');
        $taPalsu = $this->program(['pembimbing_1_id' => $bukanDosen->id], student: $mhsPalsu);
        $fPalsu = $this->finalization($taPalsu, ['abstrak' => 'A', 'abstrak_status' => 'submitted', 'abstrak_submitted_at' => now()->subHours(80)]);
        $this->actingAs($mhsPalsu)
            ->post(route('finalization.remind', $fPalsu))
            ->assertRedirect()
            ->assertSessionHasErrors('finalization');
        $this->assertNull($fPalsu->fresh()->last_reminded_at);

        Notification::assertNothingSent();
    }

    public function test_manual_reminder_cooldown_24_jam_per_program_untuk_semua_anggota(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $mhs = $this->user('mahasiswa', 'Mhs KP');
        $member = $this->user('mahasiswa', 'Anggota KP');
        $ta = $this->program(['pembimbing_1_id' => $p1->id], 'seminar_kp', 'kp', student: $mhs);
        $ta->members()->attach($member->id);
        $f = $this->finalization($ta, [
            'full_file_path' => 'finalization/f.pdf',
            'full_file_status' => 'submitted',
            'full_file_submitted_at' => now()->subHours(10),
        ]);

        // Pemilik memicu pengingat pertama.
        $this->actingAs($mhs)->post(route('finalization.remind', $f))->assertSessionHas('success');
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);

        // Anggota lain di program yang sama kena cooldown bersama.
        $this->actingAs($member)->post(route('finalization.remind', $f))->assertSessionHasErrors('finalization');
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);

        // Program lain (mahasiswa lain) tidak ikut terblokir.
        $mhsLain = $this->user('mahasiswa', 'Mhs Lain');
        $taLain = $this->program(['pembimbing_1_id' => $p2->id], student: $mhsLain);
        $fLain = $this->finalization($taLain, ['abstrak' => 'A', 'abstrak_status' => 'submitted', 'abstrak_submitted_at' => now()->subHours(80)]);
        $this->actingAs($mhsLain)->post(route('finalization.remind', $fLain))->assertSessionHas('success');
        Notification::assertSentToTimes($p2, FinalizationReviewRequested::class, 1);

        // 23 jam 59 menit 59 detik: masih ditolak.
        Carbon::setTestNow('2026-04-06 09:59:59');
        $this->actingAs($member)->post(route('finalization.remind', $f))->assertSessionHasErrors('finalization');
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);

        // Tepat 24 jam: boleh lagi.
        Carbon::setTestNow('2026-04-06 10:00:00');
        $this->actingAs($member)->post(route('finalization.remind', $f))->assertSessionHas('success');
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 2);
        $this->assertEquals(Carbon::parse('2026-04-06 10:00:00'), $f->fresh()->last_reminded_at);
    }

    public function test_manual_reminder_memakai_instance_usang_tetap_hanya_sekali(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);
        $stale = ThesisFinalization::with('mahasiswaTa')->findOrFail($f->id);
        $this->assertNull($stale->last_reminded_at);

        $service = app(FinalizationReminderService::class);
        $service->remindManual($stale, $ta->mahasiswa);
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);

        // Request kedua memakai objek usang (last_reminded_at masih null di memori);
        // service harus membaca status terbaru di dalam lock.
        try {
            $service->remindManual($stale, $ta->mahasiswa);
            $this->fail('Pengingat kedua dalam 24 jam harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('finalization', $e->errors());
        }
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $f->fresh()->last_reminded_at);
    }

    public function test_manual_reminder_menandai_auto_terpenuhi_hanya_untuk_item_ge_72_jam(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(73),
            'keyword' => 'K',
            'keyword_status' => 'submitted',
            'keyword_submitted_at' => now()->subHours(10),
            'cover_path' => 'c.pdf',
            'cover_status' => 'submitted', // legacy tanpa submitted_at
        ]);

        $this->actingAs($ta->mahasiswa)->post(route('finalization.remind', $f))->assertSessionHas('success');

        Notification::assertSentTo($p1, FinalizationReviewRequested::class, fn (FinalizationReviewRequested $n) => $n->reminder === true
            && $n->items === ['abstrak', 'keyword', 'cover']);
        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->last_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->abstrak_auto_reminded_at);
        $this->assertNull($fresh->keyword_auto_reminded_at);
        $this->assertNull($fresh->cover_auto_reminded_at);
    }

    public function test_cooldown_bersama_manual_dan_otomatis(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'cover_path' => 'c.pdf',
            'cover_status' => 'submitted',
            'cover_submitted_at' => now()->subHours(73),
        ]);

        // Pengingat otomatis pertama.
        $this->artisan('finalization:remind')->assertExitCode(0);
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $f->fresh()->cover_auto_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $f->fresh()->last_reminded_at);

        // Manual <24 jam setelah otomatis: ditolak.
        Carbon::setTestNow('2026-04-05 11:00:00');
        $this->actingAs($ta->mahasiswa)->post(route('finalization.remind', $f))->assertSessionHasErrors('finalization');
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);

        // Manual >=24 jam setelah otomatis: boleh; jejak auto awal tidak ditimpa.
        Carbon::setTestNow('2026-04-06 10:00:00');
        $this->actingAs($ta->mahasiswa)->post(route('finalization.remind', $f))->assertSessionHas('success');
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 2);
        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->cover_auto_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-06 10:00:00'), $fresh->last_reminded_at);
    }

    // ---------------------------------------------------------------- Otomatis (command)

    public function test_command_otomatis_mengelompokkan_item_ge_72_jam_dan_sekali_per_item(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $u1 = $this->user('dosen', 'U1');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
            'penguji_1_id' => $p1->id,
            'penguji_2_id' => $u1->id,
        ]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(72),
            'keyword' => 'K',
            'keyword_status' => 'submitted',
            'keyword_submitted_at' => now()->subHours(71),
            'cover_path' => 'c.pdf',
            'cover_status' => 'submitted',
            'cover_submitted_at' => now()->subHours(73),
            'pengesahan_path' => 'p.pdf',
            'pengesahan_status' => 'approved',
            'full_file_path' => 'f.pdf',
            'full_file_status' => 'draft',
        ]);

        $this->artisan('finalization:remind')->assertExitCode(0);
        foreach ([$p1, $p2, $u1] as $reviewer) {
            Notification::assertSentToTimes($reviewer, FinalizationReviewRequested::class, 1);
            Notification::assertSentTo($reviewer, FinalizationReviewRequested::class, fn (FinalizationReviewRequested $n) => $n->reminder === true
                && $n->items === ['abstrak', 'cover']
                && $n->finalization->id === $f->id
                && $n->url === route('finalization.review').'#finalisasi-'.$f->id);
        }
        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->last_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->abstrak_auto_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->cover_auto_reminded_at);
        $this->assertNull($fresh->keyword_auto_reminded_at);

        // Jalankan lagi di jam yang sama: tidak ada kiriman ganda.
        $this->artisan('finalization:remind')->assertExitCode(0);
        foreach ([$p1, $p2, $u1] as $reviewer) {
            Notification::assertSentToTimes($reviewer, FinalizationReviewRequested::class, 1);
        }

        // Keyword genap 72 jam, tetapi cooldown bersama <24 jam: ditunda.
        Carbon::setTestNow('2026-04-05 11:00:00');
        $this->artisan('finalization:remind')->assertExitCode(0);
        foreach ([$p1, $p2, $u1] as $reviewer) {
            Notification::assertSentToTimes($reviewer, FinalizationReviewRequested::class, 1);
        }
        $this->assertNull($f->fresh()->keyword_auto_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $f->fresh()->last_reminded_at);

        // Setelah cooldown lewat: keyword dikirim sekali, item lama tidak diulang.
        Carbon::setTestNow('2026-04-06 10:00:00');
        $this->artisan('finalization:remind')->assertExitCode(0);
        foreach ([$p1, $p2, $u1] as $reviewer) {
            Notification::assertSentToTimes($reviewer, FinalizationReviewRequested::class, 2);
            $sent = Notification::sent($reviewer, FinalizationReviewRequested::class)->values();
            $this->assertSame(['keyword'], $sent->last()->items);
            $this->assertTrue($sent->last()->reminder);
        }
        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-06 10:00:00'), $fresh->keyword_auto_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->abstrak_auto_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->cover_auto_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-06 10:00:00'), $fresh->last_reminded_at);
    }

    public function test_command_otomatis_melewati_selesai_nonaktif_keputusan_selesai_dan_tanpa_penerima(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');

        $aktif = $this->program(['pembimbing_1_id' => $p1->id]);
        $fAktif = $this->finalization($aktif, [
            'abstrak' => 'Aktif',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);

        $selesai = $this->program(['pembimbing_1_id' => $p1->id], 'achievement');
        $fSelesai = $this->finalization($selesai, [
            'abstrak' => 'Selesai',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);

        $nonaktif = $this->program(['pembimbing_1_id' => $p1->id], status: MahasiswaTa::STATUS_NONAKTIF);
        $fNonaktif = $this->finalization($nonaktif, [
            'abstrak' => 'Nonaktif',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);

        $kpSelesai = $this->program(['pembimbing_1_id' => $p1->id], 'selesai', 'kp');
        $fKpSelesai = $this->finalization($kpSelesai, [
            'full_file_path' => 'f.pdf',
            'full_file_status' => 'submitted',
            'full_file_submitted_at' => now()->subHours(80),
        ]);

        $diputuskan = $this->program(['pembimbing_1_id' => $p1->id]);
        $fDiputuskan = $this->finalization($diputuskan, [
            'abstrak' => 'Sudah diputuskan',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);
        $this->actingAs($p1)->post(route('finalization.approve', [$fDiputuskan, 'abstrak']))->assertSessionHas('success');

        $tanpaPenerima = $this->program([]);
        $fTanpaPenerima = $this->finalization($tanpaPenerima, [
            'abstrak' => 'Tanpa dosen',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);

        $this->artisan('finalization:remind')->assertExitCode(0);

        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
        Notification::assertSentTo($p1, FinalizationReviewRequested::class, fn (FinalizationReviewRequested $n) => $n->finalization->id === $fAktif->id);

        foreach ([$fSelesai, $fNonaktif, $fKpSelesai, $fDiputuskan, $fTanpaPenerima] as $f) {
            $this->assertNull($f->fresh()->last_reminded_at);
            $this->assertNull($f->fresh()->abstrak_auto_reminded_at ?? $f->fresh()->full_file_auto_reminded_at);
        }
        $this->assertNotNull($fAktif->fresh()->abstrak_auto_reminded_at);
    }

    public function test_command_otomatis_memakai_reviewer_aktual_bukan_yang_diganti(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'Lama');
        $p2 = $this->user('dosen', 'Baru');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);

        // Dosen diganti sebelum scheduler berjalan: dosen lama tidak boleh dikirimi.
        $ta->update(['pembimbing_1_id' => $p2->id]);

        $this->artisan('finalization:remind')->assertExitCode(0);

        Notification::assertNotSentTo($p1, FinalizationReviewRequested::class);
        Notification::assertSentToTimes($p2, FinalizationReviewRequested::class, 1);
        Notification::assertSentTo($p2, FinalizationReviewRequested::class, fn (FinalizationReviewRequested $n) => $n->finalization->id === $f->id);
        $this->assertNotNull($f->fresh()->abstrak_auto_reminded_at);
    }

    public function test_command_otomatis_nilai_dan_draf_berkas_lain_tidak_menggeser_jadwal(): void
    {
        Carbon::setTestNow('2026-04-01 08:00:00');
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => Carbon::parse('2026-04-01 08:00:00'),
            'keyword' => 'K',
            'keyword_status' => 'draft',
        ]);

        Carbon::setTestNow('2026-04-04 07:00:00'); // T0 + 71 jam
        $this->actingAs($p1)->post(route('finalization.nilai', $f), ['nilai' => 80])->assertSessionHas('success');
        $this->actingAs($ta->mahasiswa)->post(route('finalization.store', $ta), [
            'aksi' => 'draft',
            'keyword' => 'Kata kunci baru',
            'cover' => UploadedFile::fake()->create('cover-baru.pdf', 100, 'application/pdf'),
        ])->assertSessionHas('success');

        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-01 08:00:00'), $fresh->submittedAt('abstrak'));
        $this->assertSame('80', (string) $fresh->nilai);
        $this->assertSame('Kata kunci baru', $fresh->keyword);
        $this->assertSame('draft', $fresh->cover_status);
        $this->assertNotNull($fresh->cover_path);
        $this->assertSame('submitted', $fresh->abstrak_status);

        $this->artisan('finalization:remind')->assertExitCode(0);
        Notification::assertNotSentTo($p1, FinalizationReviewRequested::class);
        $this->assertNull($f->fresh()->abstrak_auto_reminded_at);

        Carbon::setTestNow('2026-04-04 08:00:00'); // T0 + 72 jam
        $this->artisan('finalization:remind')->assertExitCode(0);
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
        Notification::assertSentTo($p1, FinalizationReviewRequested::class, fn (FinalizationReviewRequested $n) => $n->items === ['abstrak']);
        $this->assertEquals(Carbon::parse('2026-04-01 08:00:00'), $f->fresh()->submittedAt('abstrak'));
        $this->assertEquals(Carbon::parse('2026-04-04 08:00:00'), $f->fresh()->abstrak_auto_reminded_at);
    }

    public function test_submit_ulang_rejected_menjadwalkan_ulang_pengingat_otomatis(): void
    {
        Carbon::setTestNow('2026-04-01 08:00:00');
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'abstrak' => 'Abstrak lama',
            'abstrak_status' => 'rejected',
            'abstrak_submitted_at' => now()->subHours(100),
            'abstrak_auto_reminded_at' => now()->subHours(30),
            'last_reminded_at' => now()->subHours(30),
        ]);

        // Kirim ulang versi baru: submitted_at & auto_reminded_at di-reset, last_reminded_at tidak.
        $this->actingAs($ta->mahasiswa)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN),
            'abstrak' => 'Abstrak revisi',
        ])->assertSessionHas('success');

        $fresh = $f->fresh();
        $this->assertSame('submitted', $fresh->abstrak_status);
        $this->assertEquals(Carbon::parse('2026-04-01 08:00:00'), $fresh->submittedAt('abstrak'));
        $this->assertNull($fresh->abstrak_auto_reminded_at);
        $this->assertEquals(Carbon::parse('2026-03-31 02:00:00'), $fresh->last_reminded_at);
        $this->assertCount(0, $this->reminderNotifications($p1));

        Carbon::setTestNow('2026-04-04 07:59:59'); // belum 72 jam
        $this->artisan('finalization:remind')->assertExitCode(0);
        $this->assertCount(0, $this->reminderNotifications($p1));

        Carbon::setTestNow('2026-04-04 08:00:00'); // tepat 72 jam
        $this->artisan('finalization:remind')->assertExitCode(0);
        $this->assertCount(1, $this->reminderNotifications($p1));
        $this->assertEquals(Carbon::parse('2026-04-04 08:00:00'), $f->fresh()->abstrak_auto_reminded_at);
    }

    public function test_command_otomatis_melewati_data_legacy_tanpa_submitted_at(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'abstrak' => 'Legacy',
            'abstrak_status' => 'submitted',
        ]);

        $this->artisan('finalization:remind')->assertExitCode(0);

        Notification::assertNotSentTo($p1, FinalizationReviewRequested::class);
        $this->assertNull($f->fresh()->last_reminded_at);
        $this->assertNull($f->fresh()->abstrak_auto_reminded_at);
    }

    public function test_schedule_list_menampilkan_finalization_remind_tiap_jam(): void
    {
        $this->artisan('schedule:list')
            ->assertSuccessful()
            ->expectsOutputToContain('finalization:remind');
    }

    // ---------------------------------------------------------------- Email & branding

    public function test_kelas_notifikasi_email_awal_dan_pengingat_berisi_isi_cta_dan_anchor(): void
    {
        $p1 = $this->user('dosen', 'Dr. Pembimbing');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, []);
        $url = route('finalization.review').'#finalisasi-'.$f->id;

        $initial = new FinalizationReviewRequested($f, ['abstrak', 'keyword'], false);
        $this->assertFalse($initial->reminder);
        $this->assertSame('Finalisasi menunggu persetujuan', $initial->subject);
        $this->assertSame($url, $initial->url);
        $this->assertSame(['database', 'mail'], $initial->channels);
        $mail = $initial->toMail($p1);
        $this->assertSame('clean-minimal', $mail->theme);
        $this->assertSame('Finalisasi menunggu persetujuan', $mail->subject);
        $this->assertSame('Periksa Berkas Finalisasi', $mail->actionText);
        $this->assertSame($url, $mail->actionUrl);
        $this->assertSame([], $mail->attachments);
        $html = (string) $mail->render();
        $this->assertStringContainsString($p1->name, $html);
        $this->assertStringContainsString($ta->mahasiswa->name, $html);
        $this->assertStringContainsString('Abstrak', $html);
        $this->assertStringContainsString('Kata kunci', $html);
        $this->assertStringContainsString('Periksa Berkas Finalisasi', $html);
        $this->assertStringContainsString($url, $html);
        $this->assertStringNotContainsString('Regards,', $html);

        $reminder = new FinalizationReviewRequested($f, ['abstrak'], true);
        $this->assertTrue($reminder->reminder);
        $this->assertSame('Periksa Berkas Finalisasi', $reminder->subject);
        $this->assertSame($url, $reminder->url);
        $this->assertSame(['database', 'mail'], $reminder->channels);
        $this->assertStringStartsWith('Pengingat:', $reminder->message);
        $this->assertStringContainsString($ta->mahasiswa->name, $reminder->message);
        $this->assertStringContainsString('Abstrak', $reminder->message);
        $rmail = $reminder->toMail($p1);
        $this->assertSame('clean-minimal', $rmail->theme);
        $this->assertSame('Periksa Berkas Finalisasi', $rmail->subject);
        $this->assertSame('Periksa Berkas Finalisasi', $rmail->actionText);
        $this->assertSame($url, $rmail->actionUrl);
        $this->assertSame([], $rmail->attachments);
        $rhtml = (string) $rmail->render();
        $this->assertStringContainsString($p1->name, $rhtml);
        $this->assertStringContainsString($ta->mahasiswa->name, $rhtml);
        $this->assertStringContainsString('Abstrak', $rhtml);
        $this->assertStringContainsString($url, $rhtml);
        $this->assertStringNotContainsString('Regards,', $rhtml);

        // Database payload tetap memuat identitas, item, dan tautan.
        $payload = $initial->toArray($p1);
        $this->assertSame($f->id, $payload['finalization_id']);
        $this->assertSame(['abstrak', 'keyword'], $payload['items']);
        $this->assertFalse($payload['reminder']);
        $this->assertSame($url, $payload['url']);
    }

    public function test_email_pengingat_memakai_tema_dan_branding_institusi_penerima(): void
    {
        $originalApp = config('app.name');
        $originalFrom = config('mail.from');
        try {
            $instA = Institution::create([
                'app_name' => 'Kampus Alpha',
                'institution_name' => 'Universitas Alpha',
                'email' => 'alpha@test.id',
                'mail_from_address' => 'no-reply@alpha.test',
                'mail_from_name' => 'Alpha Mail',
            ]);
            $instB = Institution::create([
                'app_name' => 'Kampus Beta',
                'institution_name' => 'Universitas Beta',
                'email' => 'beta@test.id',
                'mail_from_address' => 'no-reply@beta.test',
                'mail_from_name' => 'Beta Mail',
            ]);

            $pA = $this->user('dosen', 'Dosen Alpha', $instA->id);
            $pB = $this->user('dosen', 'Dosen Beta', $instB->id);
            $ta = $this->program(['pembimbing_1_id' => $pA->id], institutionId: $instA->id);
            $f = $this->finalization($ta, ['abstrak' => 'A', 'abstrak_status' => 'submitted']);
            $notification = new FinalizationReviewRequested($f, ['abstrak'], true);

            $expectations = [
                [$pA, $instA, 'Kampus Alpha', 'no-reply@alpha.test', 'Alpha Mail', 'Kampus Beta'],
                [$pB, $instB, 'Kampus Beta', 'no-reply@beta.test', 'Beta Mail', 'Kampus Alpha'],
            ];
            foreach ($expectations as [$dosen, $inst, $appName, $fromAddress, $fromName, $otherApp]) {
                Cache::forget('institution.by-id.'.$inst->id);
                $mail = $notification->toMail($dosen);
                $this->assertSame('clean-minimal', $mail->theme);
                $this->assertSame($appName, config('app.name'));
                $this->assertSame($fromAddress, config('mail.from.address'));
                $this->assertSame($fromName, config('mail.from.name'));
                $html = (string) $mail->render();
                $this->assertStringContainsString($appName, $html);
                $this->assertStringNotContainsString($otherApp, $html);
                $this->assertStringContainsString('Periksa Berkas Finalisasi', $html);
            }
        } finally {
            config(['app.name' => $originalApp, 'mail.from' => $originalFrom]);
        }
    }

    public function test_command_multi_institusi_mengirim_ke_reviewer_sesuai_program(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $originalApp = config('app.name');
        $originalFrom = config('mail.from');
        try {
            $instA = Institution::create([
                'app_name' => 'Kampus Alpha',
                'institution_name' => 'Universitas Alpha',
                'email' => 'alpha@test.id',
                'mail_from_address' => 'no-reply@alpha.test',
                'mail_from_name' => 'Alpha Mail',
            ]);
            $instB = Institution::create([
                'app_name' => 'Kampus Beta',
                'institution_name' => 'Universitas Beta',
                'email' => 'beta@test.id',
                'mail_from_address' => 'no-reply@beta.test',
                'mail_from_name' => 'Beta Mail',
            ]);
            $pA = $this->user('dosen', 'Dosen A', $instA->id);
            $pB = $this->user('dosen', 'Dosen B', $instB->id);
            $mhsA = $this->user('mahasiswa', 'Mhs A', $instA->id);
            $mhsB = $this->user('mahasiswa', 'Mhs B', $instB->id);
            $taA = $this->program(['pembimbing_1_id' => $pA->id], student: $mhsA, institutionId: $instA->id);
            $taB = $this->program(['pembimbing_1_id' => $pB->id], student: $mhsB, institutionId: $instB->id);
            $fA = $this->finalization($taA, [
                'abstrak' => 'A',
                'abstrak_status' => 'submitted',
                'abstrak_submitted_at' => now()->subHours(73),
            ]);
            $fB = $this->finalization($taB, [
                'keyword' => 'K',
                'keyword_status' => 'submitted',
                'keyword_submitted_at' => now()->subHours(73),
            ]);

            $this->artisan('finalization:remind')->assertExitCode(0);

            Notification::assertSentToTimes($pA, FinalizationReviewRequested::class, 1);
            Notification::assertSentToTimes($pB, FinalizationReviewRequested::class, 1);
            $notifA = Notification::sent($pA, FinalizationReviewRequested::class)->first();
            $notifB = Notification::sent($pB, FinalizationReviewRequested::class)->first();
            $this->assertSame($fA->id, $notifA->finalization->id);
            $this->assertSame(['abstrak'], $notifA->items);
            $this->assertSame($fB->id, $notifB->finalization->id);
            $this->assertSame(['keyword'], $notifB->items);

            Cache::forget('institution.by-id.'.$instA->id);
            $mailA = $notifA->toMail($pA);
            $this->assertSame('Kampus Alpha', config('app.name'));
            $this->assertSame('no-reply@alpha.test', config('mail.from.address'));
            $this->assertStringContainsString('Kampus Alpha', (string) $mailA->render());

            Cache::forget('institution.by-id.'.$instB->id);
            $mailB = $notifB->toMail($pB);
            $this->assertSame('Kampus Beta', config('app.name'));
            $this->assertSame('no-reply@beta.test', config('mail.from.address'));
            $this->assertStringContainsString('Kampus Beta', (string) $mailB->render());
        } finally {
            config(['app.name' => $originalApp, 'mail.from' => $originalFrom]);
        }
    }

    // ---------------------------------------------------------------- Revisi 1: kegagalan dispatch & subset per penerima

    public function test_revisi_manual_gagal_semua_tidak_menulis_cooldown_atau_auto_dan_memberi_pesan(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);
        $fake = $this->dispatcherFailingFor([$p1->id]);

        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.remind', $f))
            ->assertRedirect()
            ->assertSessionHasErrors('finalization');

        $this->assertStringContainsString('gagal', session('errors')->first('finalization'));
        $fresh = $f->fresh();
        $this->assertNull($fresh->last_reminded_at);
        $this->assertNull($fresh->abstrak_auto_reminded_at);
        Notification::assertNotSentTo($p1, FinalizationReviewRequested::class);
        $this->assertSame([$p1->id], $fake->attemptedIds);

        // Pemulihan: karena cooldown/auto tidak dikonsumsi saat 0 sukses, retry berhasil.
        $fake->failingIds = [];
        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.remind', $f))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->last_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->abstrak_auto_reminded_at);
    }

    public function test_revisi_manual_partial_sukses_menghitung_dispatch_nyata_dan_tanpa_duplikat(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
        ]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);
        $fake = $this->dispatcherFailingFor([$p2->id]);

        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.remind', $f))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertStringContainsString('1 dari 2', (string) session('success'));
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
        Notification::assertNotSentTo($p2, FinalizationReviewRequested::class);
        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->last_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->abstrak_auto_reminded_at);

        // Retry <24 jam ditolak; penerima sukses tidak dikirimi duplikat.
        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.remind', $f))
            ->assertSessionHasErrors('finalization');
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);

        // Otomatis berikutnya juga tidak mengirim ulang ke penerima yang sudah sukses.
        $fake->failingIds = [];
        Carbon::setTestNow('2026-04-06 10:00:00');
        $this->artisan('finalization:remind')->assertExitCode(0);
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
        Notification::assertNotSentTo($p2, FinalizationReviewRequested::class);
    }

    public function test_revisi_manual_subset_item_per_penerima_dan_tidak_menandai_item_tanpa_sukses(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
        ]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
            'keyword' => 'B',
            'keyword_status' => 'submitted',
            'keyword_submitted_at' => now()->subHours(80),
        ]);
        // Legacy: A sudah disetujui P1 saja; P1 hanya menunggu B, P2 menunggu A+B.
        FinalizationApproval::create([
            'finalization_id' => $f->id,
            'item' => 'abstrak',
            'pembimbing_id' => $p1->id,
            'status' => 'approved',
        ]);
        $fake = $this->dispatcherFailingFor([$p2->id]);

        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.remind', $f))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertStringContainsString('1 dari 2', (string) session('success'));
        Notification::assertSentTo($p1, FinalizationReviewRequested::class, fn (FinalizationReviewRequested $n) => $n->reminder === true
            && $n->items === ['keyword']);
        Notification::assertNotSentTo($p2, FinalizationReviewRequested::class);

        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->last_reminded_at);
        $this->assertNull($fresh->abstrak_auto_reminded_at, 'A due tidak punya penerima sukses (P2 gagal, P1 tidak menunggu A).');
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->keyword_auto_reminded_at);

        // Setelah cooldown lewat dan P2 pulih: hanya A yang dikirim ke P2; P1 tidak dikirimi ulang B.
        $fake->failingIds = [];
        Carbon::setTestNow('2026-04-06 10:00:00');
        $this->artisan('finalization:remind')->assertExitCode(0);

        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
        Notification::assertSentToTimes($p2, FinalizationReviewRequested::class, 1);
        Notification::assertSentTo($p2, FinalizationReviewRequested::class, fn (FinalizationReviewRequested $n) => $n->reminder === true
            && $n->items === ['abstrak']);
        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-06 10:00:00'), $fresh->abstrak_auto_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->keyword_auto_reminded_at);
    }

    public function test_revisi_command_gagal_total_tidak_konsumsi_cooldown_dan_program_berikutnya_tetap_jalan(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $taGagal = $this->program(['pembimbing_1_id' => $p1->id]);
        $fGagal = $this->finalization($taGagal, [
            'abstrak' => 'Gagal',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);
        $taOk = $this->program(['pembimbing_1_id' => $p2->id]);
        $fOk = $this->finalization($taOk, [
            'abstrak' => 'Ok',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);
        $fake = $this->dispatcherFailingFor([$p1->id]);
        Log::spy();

        $this->artisan('finalization:remind')
            ->assertExitCode(0)
            ->expectsOutputToContain('gagal');

        Notification::assertNotSentTo($p1, FinalizationReviewRequested::class);
        Notification::assertSentToTimes($p2, FinalizationReviewRequested::class, 1);
        $freshGagal = $fGagal->fresh();
        $this->assertNull($freshGagal->last_reminded_at);
        $this->assertNull($freshGagal->abstrak_auto_reminded_at);
        $freshOk = $fOk->fresh();
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $freshOk->last_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $freshOk->abstrak_auto_reminded_at);
        Log::shouldHaveReceived('warning')->atLeast()->once();

        // Program gagal dicoba lagi setelah pulih; program sukses tetap cooldown.
        $fake->failingIds = [];
        $this->artisan('finalization:remind')->assertExitCode(0);
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
        Notification::assertSentToTimes($p2, FinalizationReviewRequested::class, 1);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fGagal->fresh()->last_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fGagal->fresh()->abstrak_auto_reminded_at);
    }

    public function test_revisi_command_partial_sukses_menghitung_notifikasi_aktual_tanpa_duplikat(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $p2 = $this->user('dosen', 'P2');
        $ta = $this->program([
            'pembimbing_1_id' => $p1->id,
            'pembimbing_2_id' => $p2->id,
        ]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);
        $fake = $this->dispatcherFailingFor([$p2->id]);
        Log::spy();

        $this->assertSame(0, Artisan::call('finalization:remind'));
        $output = Artisan::output();
        $this->assertStringContainsString('1 program, 1 notifikasi', $output);
        $this->assertStringContainsString('gagal', $output);
        Log::shouldHaveReceived('warning')->atLeast()->once();

        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
        Notification::assertNotSentTo($p2, FinalizationReviewRequested::class);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $f->fresh()->abstrak_auto_reminded_at);

        // Setelah pulih, item sudah ditandai auto untuk penerima sukses: tidak ada kiriman ulang/duplikat.
        $fake->failingIds = [];
        Carbon::setTestNow('2026-04-06 11:00:00');
        $this->assertSame(0, Artisan::call('finalization:remind'));
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
        Notification::assertNotSentTo($p2, FinalizationReviewRequested::class);
    }

    public function test_revisi_command_tidak_menagih_item_due_yang_tidak_ditunggu_reviewer_legacy(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A legacy sudah diputuskan',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
            'keyword' => 'B belum diputuskan',
            'keyword_status' => 'submitted',
            'keyword_submitted_at' => now()->subHours(10),
        ]);
        FinalizationApproval::create([
            'finalization_id' => $f->id,
            'item' => 'abstrak',
            'pembimbing_id' => $p1->id,
            'status' => 'approved',
        ]);
        FinalizationApproval::create([
            'finalization_id' => $f->id,
            'item' => 'keyword',
            'pembimbing_id' => $p1->id,
            'status' => 'pending',
        ]);

        // Hanya A yang due; P1 hanya menunggu B => P1 tidak boleh ditagih A.
        $this->artisan('finalization:remind')->assertExitCode(0);
        Notification::assertNotSentTo($p1, FinalizationReviewRequested::class);
        $this->assertNull($f->fresh()->last_reminded_at);
        $this->assertNull($f->fresh()->abstrak_auto_reminded_at);

        // Manual: P1 hanya menerima B (subset itemsAwaiting), A yang due tidak ditandai karena tidak ada penerima sukses untuk A.
        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.remind', $f))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        Notification::assertSentToTimes($p1, FinalizationReviewRequested::class, 1);
        Notification::assertSentTo($p1, FinalizationReviewRequested::class, fn (FinalizationReviewRequested $n) => $n->reminder === true
            && $n->items === ['keyword']);
        $fresh = $f->fresh();
        $this->assertNull($fresh->abstrak_auto_reminded_at);
        $this->assertNull($fresh->keyword_auto_reminded_at);
    }

    // ---------------------------------------------------------------- G5 F3: pengiriman sinkron nyata

    public function test_revisi2_manual_gagal_kanal_sync_nyata_tidak_menulis_cooldown_atau_auto(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        config(['mail.default' => 'array']);
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);
        Queue::fake();
        $channels = $this->useRealChannels();
        $mailChannel = null;
        $channels->extend('mail', function ($container) use (&$mailChannel) {
            return $mailChannel = new class
            {
                public int $attempts = 0;

                public function send($notifiable, $notification): void
                {
                    $this->attempts++;
                    throw new \RuntimeException('Simulasi kegagalan SMTP pada kanal mail sinkron.');
                }
            };
        });

        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.remind', $f))
            ->assertRedirect()
            ->assertSessionHasErrors('finalization');

        $this->assertNotNull($mailChannel);
        $this->assertSame(1, $mailChannel->attempts, 'Kanal mail asli harus dieksekusi sinkron, bukan hanya di-enqueue.');
        $this->assertNull($f->fresh()->last_reminded_at);
        $this->assertNull($f->fresh()->abstrak_auto_reminded_at);
        $this->assertSame(0, $p1->notifications()->count());
        Queue::assertNotPushed(\Illuminate\Notifications\SendQueuedNotifications::class);
    }

    public function test_revisi2_command_gagal_kanal_sync_nyata_tidak_menandai_auto(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        config(['mail.default' => 'array']);
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);
        Queue::fake();
        $channels = $this->useRealChannels();
        $mailChannel = null;
        $channels->extend('mail', function ($container) use (&$mailChannel) {
            return $mailChannel = new class
            {
                public int $attempts = 0;

                public function send($notifiable, $notification): void
                {
                    $this->attempts++;
                    throw new \RuntimeException('Simulasi kegagalan SMTP pada kanal mail sinkron.');
                }
            };
        });

        $this->assertSame(0, Artisan::call('finalization:remind'));
        $output = Artisan::output();

        $this->assertNotNull($mailChannel);
        $this->assertSame(1, $mailChannel->attempts);
        $this->assertStringContainsString('0 program, 0 notifikasi', $output);
        $this->assertStringContainsString('gagal', $output);
        $this->assertNull($f->fresh()->last_reminded_at);
        $this->assertNull($f->fresh()->abstrak_auto_reminded_at);
        Queue::assertNotPushed(\Illuminate\Notifications\SendQueuedNotifications::class);
    }

    public function test_revisi2_sukses_kanal_sync_nyata_menulis_cooldown_dan_auto(): void
    {
        Carbon::setTestNow('2026-04-05 10:00:00');
        config(['mail.default' => 'array']);
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        $f = $this->finalization($ta, [
            'abstrak' => 'A',
            'abstrak_status' => 'submitted',
            'abstrak_submitted_at' => now()->subHours(80),
        ]);
        Queue::fake();
        $this->useRealChannels();

        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.remind', $f))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $fresh = $f->fresh();
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->last_reminded_at);
        $this->assertEquals(Carbon::parse('2026-04-05 10:00:00'), $fresh->abstrak_auto_reminded_at);
        $this->assertSame(1, $p1->notifications()->count());
        Queue::assertNotPushed(\Illuminate\Notifications\SendQueuedNotifications::class);
    }

    public function test_revisi2_kirim_awal_tetap_queue_tidak_berubah(): void
    {
        config(['mail.default' => 'array']);
        $p1 = $this->user('dosen', 'P1');
        $ta = $this->program(['pembimbing_1_id' => $p1->id]);
        Queue::fake();
        $this->useRealChannels();

        $this->actingAs($ta->mahasiswa)
            ->post(route('finalization.store', $ta), [
                'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN),
                'abstrak' => 'Abstrak awal',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        Queue::assertPushed(\Illuminate\Notifications\SendQueuedNotifications::class);
        $this->assertSame(0, $p1->notifications()->count());
    }
}
