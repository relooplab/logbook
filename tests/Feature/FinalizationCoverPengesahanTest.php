<?php

namespace Tests\Feature;

use App\Models\FinalizationApproval;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Cover dan lembar pengesahan diunggah sebagai satu PDF (4 berkas TA), dengan
 * penjelasan singkat per berkas. Data lama dengan pengesahan terpisah tetap 5 berkas.
 */
class FinalizationCoverPengesahanTest extends TestCase
{
    use DatabaseTransactions;

    private User $student;

    private User $dosen;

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

    private function program(array $attrs = []): MahasiswaTa
    {
        return MahasiswaTa::create(array_merge([
            'user_id' => $this->student->id, 'jenis' => MahasiswaTa::JENIS_TA, 'fase' => 'sidang',
            'status_ta' => MahasiswaTa::STATUS_AKTIF, 'pembimbing_1_id' => $this->dosen->id,
        ], $attrs));
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->create($name, 50, 'application/pdf');
    }

    private function page(MahasiswaTa $ta): string
    {
        return $this->actingAs($this->student)->get(route('finalization.index', $ta))->assertOk()->getContent();
    }

    public function test_form_ta_baru_punya_empat_berkas_dengan_penjelasan(): void
    {
        $html = $this->page($this->program());

        $this->assertStringContainsString('0 dari 4 berkas disetujui', $html);
        $this->assertStringContainsString('Cover &amp; lembar pengesahan (PDF)', $html);
        $this->assertStringNotContainsString('name="pengesahan"', $html);
        $this->assertSame(4, substr_count($html, 'data-final-help'));
        foreach (['abstrak', 'keyword', 'cover', 'full_file'] as $item) {
            $this->assertStringContainsString('id="finalisasi-help-'.$item.'"', $html);
            $this->assertStringContainsString('aria-describedby="finalisasi-help-'.$item.'"', $html);
        }
        $this->assertStringContainsString('lembar pengesahan yang sudah ditandatangani', $html);
        $this->assertStringContainsString('siap dijilid (camera-ready)', $html);
        $this->assertStringNotContainsString('Cukup satu keputusan', $html);
        $this->assertStringNotContainsString('termasuk perbaikan pasca-sidang', $html);
    }

    public function test_empat_persetujuan_membuat_ta_selesai(): void
    {
        $ta = $this->program();
        $this->actingAs($this->student)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'abstrak' => 'Isi abstrak', 'keyword' => 'TPA, metana',
            'cover' => $this->pdf('cover-pengesahan.pdf'), 'full_file' => $this->pdf('naskah.pdf'),
        ])->assertSessionHasNoErrors();
        $f = $ta->finalization()->firstOrFail();

        $this->actingAs($this->dosen)->get(route('finalization.review'))->assertOk()
            ->assertSee('Cover & lembar pengesahan (PDF)')->assertSee('0 dari 4 berkas disetujui');
        $this->actingAs($this->dosen)->post(route('finalization.approve', [$f, 'pengesahan']))->assertNotFound();
        foreach (['abstrak', 'keyword', 'cover'] as $item) {
            $this->actingAs($this->dosen)->post(route('finalization.approve', [$f, $item]))->assertSessionHasNoErrors();
        }
        $this->assertSame('sidang', $ta->fresh()->fase);
        $this->actingAs($this->dosen)->post(route('finalization.approve', [$f, 'full_file']))->assertSessionHasNoErrors();
        $this->assertSame('achievement', $ta->fresh()->fase);
        // Setelah Selesai, ajakan mengunggah tidak lagi relevan.
        $this->assertStringNotContainsString('data-final-intro', $this->page($ta->fresh()));
    }

    public function test_formulir_lama_dengan_pengesahan_terpisah_ditolak_dengan_petunjuk(): void
    {
        $ta = $this->program();
        $this->actingAs($this->student)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'cover' => $this->pdf('cover.pdf'), 'pengesahan' => $this->pdf('pengesahan.pdf'),
        ])->assertSessionHasErrors('cover');

        $this->assertNull($ta->finalization()->first()?->cover_path);
    }

    public function test_data_lama_tetap_lima_berkas_dan_bisa_diputuskan(): void
    {
        $ta = $this->program();
        $attrs = ['abstrak' => 'Isi', 'keyword' => 'Kata'];
        foreach (ThesisFinalization::ITEMS_TA_TERPISAH as $item) {
            $attrs[$item.'_status'] = $item === 'pengesahan' ? 'submitted' : 'approved';
            if (in_array($item, ThesisFinalization::FILE_ITEMS, true)) {
                $attrs[$item.'_path'] = 'finalization/x/'.$item.'.pdf';
            }
        }
        $f = $ta->finalization()->create($attrs);
        FinalizationApproval::create(['finalization_id' => $f->id, 'item' => 'pengesahan', 'pembimbing_id' => $this->dosen->id, 'status' => 'pending']);

        $html = $this->page($ta);
        $this->assertStringContainsString('4 dari 5 berkas disetujui', $html);
        $this->assertStringNotContainsString('Cover &amp; lembar pengesahan', $html);
        $this->assertSame('Cover', $f->itemLabel('cover'));
        $this->assertSame(['pengesahan'], $f->fresh()->itemsAwaiting($this->dosen));

        $this->actingAs($this->dosen)->post(route('finalization.approve', [$f, 'pengesahan']))->assertSessionHasNoErrors();
        $this->assertSame('achievement', $ta->fresh()->fase);
    }

    public function test_data_lama_yang_ditolak_tetap_mengunggah_pengesahan_terpisah(): void
    {
        $ta = $this->program();
        $f = $ta->finalization()->create([
            'cover_path' => 'f/c.pdf', 'cover_status' => 'approved',
            'pengesahan_path' => 'f/p.pdf', 'pengesahan_status' => 'rejected',
        ]);
        $this->assertStringContainsString('name="pengesahan"', $this->page($ta));

        $this->actingAs($this->student)->post(route('finalization.store', $ta), [
            'aksi' => 'kirim', 'pengesahan' => $this->pdf('pengesahan-baru.pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('submitted', $f->fresh()->pengesahan_status);
        $this->assertSame('pengesahan-baru.pdf', $f->fresh()->pengesahan_original_name);
    }

    public function test_kp_tetap_satu_berkas_dengan_penjelasan_kp(): void
    {
        $html = $this->page($this->program(['jenis' => MahasiswaTa::JENIS_KP, 'fase' => 'seminar_kp']));

        $this->assertStringContainsString('0 dari 1 berkas disetujui', $html);
        $this->assertStringContainsString('Laporan KP final', $html);
        $this->assertStringNotContainsString('name="cover"', $html);
    }
}
