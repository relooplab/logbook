<?php

namespace Tests\Feature;

use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Tarik kiriman, tolak berkas yang sama, info unggah, dan penjaga versi dosen. */
class FinalizationWithdrawTest extends TestCase
{
    use DatabaseTransactions;

    private User $student;

    private User $dosen;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Notification::fake();
        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->student = $this->user('mahasiswa');
        $this->dosen = $this->user('dosen');
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->student->id, 'jenis' => MahasiswaTa::JENIS_KP, 'fase' => 'seminar_kp',
            'status_ta' => MahasiswaTa::STATUS_AKTIF, 'pembimbing_1_id' => $this->dosen->id,
        ]);
    }

    private function user(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role).' Uji', 'email' => uniqid($role).'@example.test',
            'password' => bcrypt('password'), 'registration_status' => 'verified',
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function kirim(string $isi, string $nama = 'laporan.pdf')
    {
        return $this->actingAs($this->student)->from(route('finalization.index', $this->ta))
            ->post(route('finalization.store', $this->ta), [
                'aksi' => 'kirim',
                'pernyataan' => array_keys(ThesisFinalization::pernyataanFor($this->ta)),
                'full_file' => UploadedFile::fake()->createWithContent($nama, "%PDF-1.4\n".$isi),
            ]);
    }

    private function final(): ThesisFinalization
    {
        return ThesisFinalization::where('mahasiswa_ta_id', $this->ta->id)->firstOrFail();
    }

    private function tarik(?User $user = null)
    {
        return $this->actingAs($user ?? $this->student)->post(route('finalization.withdraw', [$this->final(), 'full_file']));
    }

    public function test_tarik_mengembalikan_ke_draf_lalu_bisa_diganti(): void
    {
        $this->kirim('salah')->assertSessionHasNoErrors();
        $this->get(route('finalization.index', $this->ta))->assertOk()
            ->assertSee('Tarik kiriman')->assertSee('data-final-file-info', false)->assertDontSee('name="full_file"', false);

        $this->tarik()->assertSessionHasNoErrors()->assertRedirect();
        $f = $this->final();
        $this->assertSame('draft', $f->full_file_status);
        $this->assertNull($f->full_file_submitted_at);
        $this->assertNull($f->siap_jilid_at);
        $this->assertSame(0, $f->approvals()->count());
        $this->assertSame([], $f->itemsAwaiting($this->dosen));
        Notification::assertSentTo($this->dosen, ActivityNotification::class, fn ($n) => $n->via($this->dosen) === ['database']);
        $this->get(route('finalization.index', $this->ta))->assertSee('name="full_file"', false)->assertDontSee('data-final-withdraw', false);

        $this->kirim('benar', 'baru.pdf')->assertSessionHasNoErrors();
        $this->assertSame('submitted', $this->final()->full_file_status);
        $this->assertSame('baru.pdf', $this->final()->full_file_original_name);
        $this->assertCount(1, Storage::disk('local')->allFiles('finalization'));
    }

    public function test_tidak_bisa_ditarik_orang_lain_atau_setelah_diputuskan(): void
    {
        $this->kirim('a');
        $this->tarik($this->user('mahasiswa'))->assertForbidden();
        $this->tarik($this->dosen)->assertForbidden();
        $this->assertSame('submitted', $this->final()->full_file_status);

        $this->actingAs($this->dosen)->post(route('finalization.reject', [$this->final(), 'full_file']), ['alasan' => 'belum lengkap']);
        $this->tarik()->assertSessionHasErrors('aksi');
        $this->assertSame('rejected', $this->final()->full_file_status);
    }

    public function test_berkas_yang_sama_dengan_versi_ditolak_tidak_diterima(): void
    {
        $this->kirim('versi 1');
        $this->actingAs($this->dosen)->post(route('finalization.reject', [$this->final(), 'full_file']), ['alasan' => 'belum lengkap']);

        $this->kirim('versi 1', 'nama-lain.pdf')->assertSessionHasErrors('full_file');
        $this->assertSame('rejected', $this->final()->full_file_status);

        // Tarik lalu unggah versi lama yang pernah ditolak juga tidak lolos.
        $this->kirim('versi 2')->assertSessionHasNoErrors();
        $this->tarik();
        $this->kirim('versi 1')->assertSessionHasErrors('full_file');
        $this->assertSame('draft', $this->final()->full_file_status);
    }

    public function test_penolakan_lama_tanpa_sidik_jari_tetap_terdeteksi(): void
    {
        $this->kirim('versi 1');
        $this->actingAs($this->dosen)->post(route('finalization.reject', [$this->final(), 'full_file']), ['alasan' => 'belum lengkap']);
        $this->final()->decisions()->update(['berkas_sha256' => null]);

        $this->kirim('versi 1', 'nama-lain.pdf')->assertSessionHasErrors('full_file');
        $this->kirim('versi 2')->assertSessionHasNoErrors();
    }

    public function test_halaman_dosen_usang_tidak_memutuskan_versi_baru(): void
    {
        $this->kirim('salah');
        $usang = ['full_file' => $this->final()->versiKiriman('full_file')];
        $this->actingAs($this->dosen)->get(route('finalization.review'))->assertSee('name="versi[full_file]" value="'.$usang['full_file'].'"', false);
        $this->tarik();
        $this->travel(2)->minutes();
        $this->kirim('benar');

        foreach (['approve', 'reject'] as $aksi) {
            $this->actingAs($this->dosen)->post(route('finalization.'.$aksi, [$this->final(), 'full_file']), ['versi' => $usang, 'alasan' => 'belum lengkap'])
                ->assertSessionHasErrors('item');
        }
        $this->post(route('finalization.approve-all', $this->final()), ['versi' => $usang])->assertSessionHasErrors('item');
        $this->assertSame('submitted', $this->final()->full_file_status);

        $this->post(route('finalization.approve', [$this->final(), 'full_file']), ['versi' => ['full_file' => $this->final()->versiKiriman('full_file')]])
            ->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->final()->full_file_status);
    }
}
