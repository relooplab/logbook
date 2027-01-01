<?php

namespace Tests\Feature;

use App\Models\FinalizationDecision;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Dosen menarik persetujuan berkas finalisasi yang pernah diberikannya. */
class FinalizationWithdrawApprovalTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $p1;

    private User $u1;

    private MahasiswaTa $ta;

    private ThesisFinalization $f;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->mhs = $this->user('mahasiswa', 'Mhs');
        $this->p1 = $this->user('dosen', 'Dr. P1');
        $this->u1 = $this->user('dosen', 'Dr. U1');
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id, 'jenis' => 'ta', 'fase' => 'sidang', 'status_ta' => 'aktif',
            'pembimbing_1_id' => $this->p1->id, 'penguji_1_id' => $this->u1->id,
        ]);
        $this->f = $this->ta->finalization()->create([
            'abstrak' => 'A', 'abstrak_status' => 'submitted', 'abstrak_submitted_at' => now()->subDays(5),
            'keyword' => 'K', 'keyword_status' => 'approved',
            'cover_path' => 'c.pdf', 'cover_status' => 'approved',
            'full_file_path' => 'f.pdf', 'full_file_status' => 'approved',
        ]);
    }

    private function user(string $role, string $name): User
    {
        $user = User::create(['name' => $name, 'email' => uniqid($role).'@example.test', 'password' => bcrypt('password'), 'registration_status' => 'verified']);
        $user->assignRole($role);

        return $user;
    }

    private function tarik(User $user, string $item = 'abstrak'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user)->post(route('finalization.withdraw-approval', [$this->f, $item]));
    }

    public function test_tarik_persetujuan_setelah_selesai_membuka_program_dan_berkas_bisa_diputuskan_lagi(): void
    {
        $this->actingAs($this->p1)->post(route('finalization.approve', [$this->f, 'abstrak']))->assertSessionHasNoErrors();
        $this->assertTrue($this->ta->fresh()->isFinalFase());
        $this->actingAs($this->p1)->get(route('finalization.review'))->assertOk()
            ->assertSee(route('finalization.withdraw-approval', [$this->f, 'abstrak']), false)
            ->assertSee('Status Selesai ikut dibatalkan');

        $this->tarik($this->p1)->assertSessionHasNoErrors()->assertSessionHas('success');

        $f = $this->f->fresh();
        $ta = $this->ta->fresh();
        $this->assertSame('submitted', $f->abstrak_status);
        $this->assertNull($f->abstrak_approved_by_id);
        $this->assertSame('approved', $f->cover_status);
        $this->assertSame('sidang', $ta->fase);
        $this->assertNull($ta->selesai_at);
        $this->assertTrue($ta->inCompletionStage());
        foreach ([$this->p1, $this->u1] as $dosen) {
            $this->assertSame(['abstrak'], $f->itemsAwaiting($dosen));
        }
        $this->assertSame(
            [FinalizationDecision::ACTION_APPROVED, FinalizationDecision::ACTION_APPROVAL_WITHDRAWN],
            $f->decisions()->orderBy('id')->pluck('action')->all()
        );
        Notification::assertSentTo($this->mhs, ActivityNotification::class, fn ($n) => str_contains($n->message, 'menarik persetujuan Abstrak')
            && str_contains($n->message, 'Status Selesai ikut dibatalkan') && $n->channels === ['database', 'mail']);
        $this->actingAs($this->mhs)->get(route('finalization.index', $this->ta))->assertOk()
            ->assertSee('Persetujuan ditarik')->assertSee('Tarik kiriman');
        $this->artisan('finalization:remind')->assertExitCode(0);
        Notification::assertNotSentTo($this->p1, \App\Notifications\FinalizationReviewRequested::class);

        // Dosen yang sama dapat meminta perbaikan, atau dosen lain menyetujui kembali.
        $this->actingAs($this->u1)->post(route('finalization.approve', [$this->f, 'abstrak']))->assertSessionHasNoErrors();
        $this->assertTrue($this->ta->fresh()->isFinalFase());
        $this->tarik($this->u1)->assertSessionHasNoErrors();
        $this->actingAs($this->p1)->post(route('finalization.reject', [$this->f, 'abstrak']), ['alasan' => 'Isi abstrak keliru.'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $this->f->fresh()->abstrak_status);
    }

    public function test_hanya_pemberi_persetujuan_yang_dapat_menarik(): void
    {
        $this->actingAs($this->p1)->post(route('finalization.approve', [$this->f, 'abstrak']))->assertSessionHasNoErrors();

        $this->tarik($this->u1)->assertSessionHasErrors('item');
        $this->tarik($this->mhs)->assertForbidden();
        $this->tarik($this->user('dosen', 'Luar'))->assertForbidden();
        $this->tarik($this->p1, 'nilai')->assertNotFound();
        $this->assertSame('approved', $this->f->fresh()->abstrak_status);
        $this->actingAs($this->u1)->get(route('finalization.review'))->assertDontSee('tarik-persetujuan', false);

        // Klik ganda: yang kedua ditolak tanpa mencatat riwayat baru.
        $this->tarik($this->p1)->assertSessionHasNoErrors();
        $this->tarik($this->p1)->assertSessionHasErrors('item');
        $this->assertSame(2, $this->f->decisions()->count());

        $this->actingAs($this->p1)->post(route('finalization.approve', [$this->f, 'abstrak']));
        $this->ta->fresh()->update(['status_ta' => 'nonaktif']);
        $this->tarik($this->p1)->assertForbidden();
    }

    public function test_program_belum_selesai_hanya_mengirim_notifikasi_aplikasi(): void
    {
        $this->f->update(['keyword_status' => 'submitted']);
        $this->actingAs($this->p1)->post(route('finalization.approve', [$this->f, 'abstrak']));
        $this->tarik($this->p1)->assertSessionHasNoErrors();

        $this->assertSame('sidang', $this->ta->fresh()->fase);
        $this->assertNull($this->ta->fresh()->revisi_dibuka_at);
        Notification::assertSentTo($this->mhs, ActivityNotification::class, fn ($n) => str_contains($n->message, 'menarik persetujuan')
            && ! str_contains($n->message, 'Selesai') && $n->channels === ['database']);
    }
}
