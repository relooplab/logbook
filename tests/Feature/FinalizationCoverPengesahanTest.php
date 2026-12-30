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

        $this->assertStringContainsString('0 dari 4 disetujui', $html);
        $this->assertStringContainsString('Cover &amp; lembar pengesahan', $html);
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
            'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN), 'abstrak' => 'Isi abstrak', 'keyword' => 'TPA, metana',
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
            'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN), 'cover' => $this->pdf('cover.pdf'), 'pengesahan' => $this->pdf('pengesahan.pdf'),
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
        $this->assertStringContainsString('4 dari 5 disetujui', $html);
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
            'aksi' => 'kirim', 'pernyataan' => array_keys(\App\Models\ThesisFinalization::PERNYATAAN), 'pengesahan' => $this->pdf('pengesahan-baru.pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('submitted', $f->fresh()->pengesahan_status);
        $this->assertSame('pengesahan-baru.pdf', $f->fresh()->pengesahan_original_name);
    }

    public function test_kp_tetap_satu_berkas_dengan_penjelasan_kp(): void
    {
        $html = $this->page($this->program(['jenis' => MahasiswaTa::JENIS_KP, 'fase' => 'seminar_kp']));

        $this->assertStringContainsString('0 dari 1 disetujui', $html);
        $this->assertStringContainsString('Laporan KP final', $html);
        $this->assertStringNotContainsString('name="cover"', $html);
    }

    public function test_kirim_ditolak_server_bila_checklist_belum_lengkap(): void
    {
        $ta = $this->program();
        $kurang = array_diff(array_keys(ThesisFinalization::PERNYATAAN), ['bersih']);
        foreach ([[], ['pernyataan' => $kurang], ['pernyataan' => [['revisi']]]] as $extra) {
            $this->actingAs($this->student)->post(route('finalization.store', $ta), ['abstrak' => 'Isi'] + ['aksi' => 'kirim'] + $extra)
                ->assertSessionHasErrors('pernyataan');
        }
        $this->assertNull($ta->finalization()->first());
        Notification::assertNothingSent();
    }

    public function test_draf_tanpa_checklist_dan_waktu_pernyataan_terlihat_dosen(): void
    {
        $this->travelTo('2026-12-25 05:30:00');
        $ta = $this->program();
        $this->actingAs($this->student)->post(route('finalization.store', $ta), ['aksi' => 'draft', 'abstrak' => 'Isi'])->assertSessionHasNoErrors();
        $f = $ta->finalization()->firstOrFail();
        $this->assertNull($f->siap_jilid_at);
        $this->actingAs($this->dosen)->get(route('finalization.review'))->assertDontSee('Mahasiswa menyatakan siap dijilid');

        $kirim = ['aksi' => 'kirim', 'pernyataan' => array_keys(ThesisFinalization::PERNYATAAN)];
        $this->actingAs($this->student)->post(route('finalization.store', $ta), $kirim)->assertSessionHasNoErrors();
        $this->assertTrue($f->fresh()->siap_jilid_at->equalTo(now()));
        $this->actingAs($this->dosen)->get(route('finalization.review'))->assertSee('Mahasiswa menyatakan siap dijilid · 25 Des 2026');

        // Kirim ulang setelah ditolak: checklist diminta lagi dan waktunya diperbarui.
        $this->actingAs($this->dosen)->post(route('finalization.reject', [$f, 'abstrak']), ['alasan' => 'Masih draf mentah.'])->assertSessionHasNoErrors();
        $this->travel(1)->days();
        $this->actingAs($this->student)->post(route('finalization.store', $ta), ['aksi' => 'kirim'] + ['abstrak' => 'Isi final'])->assertSessionHasErrors('pernyataan');
        $this->actingAs($this->student)->post(route('finalization.store', $ta), $kirim + ['abstrak' => 'Isi final'])->assertSessionHasNoErrors();
        $this->assertTrue($f->fresh()->siap_jilid_at->equalTo(now()));
    }

    public function test_checklist_wajib_sama_untuk_ta_dan_kp(): void
    {
        $html = $this->page($this->program());
        $this->assertSame(4, substr_count($html, 'name="pernyataan[]"'));
        $this->assertMatchesRegularExpression('/value="draft" formnovalidate/', $html);

        $kp = $this->program(['jenis' => MahasiswaTa::JENIS_KP, 'fase' => 'seminar_kp']);
        $html = $this->page($kp);
        $this->assertSame(4, substr_count($html, 'name="pernyataan[]"'));
        $this->assertStringContainsString('Lembar pengesahan sudah ditandatangani lengkap', $html);

        $kirim = fn (array $pernyataan) => $this->actingAs($this->student)->post(route('finalization.store', $kp), [
            'aksi' => 'kirim', 'pernyataan' => $pernyataan, 'full_file' => $this->pdf('kp.pdf'),
        ]);
        $kirim(['revisi', 'bersih', 'siap_jilid'])->assertSessionHasErrors('pernyataan');
        $this->assertSame('draft', $kp->finalization()->first()->full_file_status);
        $kirim(array_keys(ThesisFinalization::PERNYATAAN))->assertSessionHasNoErrors();
        $this->assertSame('submitted', $kp->finalization()->first()->full_file_status);
    }

    public function test_batas_ukuran_cover_15_mb_dan_file_lengkap_75_mb(): void
    {
        $ta = $this->program();
        $html = $this->page($ta);
        $this->assertStringContainsString('Cover &amp; lembar pengesahan', $html);
        $this->assertStringContainsString('Naskah lengkap', $html);
        $this->assertStringContainsString('PDF · Maks. 15 MB', $html);
        $this->assertStringContainsString('PDF · Maks. 75 MB', $html);

        $kirim = fn (string $item, int $kb) => $this->actingAs($this->student)->post(route('finalization.store', $ta), [
            'aksi' => 'draft', $item => UploadedFile::fake()->create($item.'.pdf', $kb, 'application/pdf'),
        ]);
        $kirim('cover', 15 * 1024 + 1)->assertSessionHasErrors('cover');
        $kirim('full_file', 75 * 1024 + 1)->assertSessionHasErrors('full_file');
        $kirim('cover', 15 * 1024)->assertSessionHasNoErrors();
        $kirim('full_file', 75 * 1024)->assertSessionHasNoErrors();
    }
}
