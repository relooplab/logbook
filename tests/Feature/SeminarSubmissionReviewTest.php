<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Arah C "Periksa Dulu" pada halaman pengajuan seminar:
 * form dua kolom + panel ringkasan hidup + bottom sheet ponsel.
 */
class SeminarSubmissionReviewTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->mhs = User::create([
            'name' => 'Mhs Review',
            'email' => 'mhs-review-'.uniqid().'@t.test',
            'password' => bcrypt('password'),
            'nim' => 'NIM'.substr(md5(uniqid()), 0, 8),
            'whatsapp' => '6281234567890',
            'registration_status' => 'active',
        ]);
        $this->mhs->assignRole('mahasiswa');

        $this->dosen = User::create([
            'name' => 'Dosen Review',
            'email' => 'dosen-review-'.uniqid().'@t.test',
            'password' => bcrypt('password'),
            'nidn' => 'NIDN'.substr(md5(uniqid()), 0, 10),
            'registration_status' => 'active',
        ]);
        $this->dosen->assignRole('dosen');

        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'target_sesi' => 7,
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'seminar_hasil',
        ]);
    }

    public function test_create_menampilkan_kerangka_periksa_dulu_dan_semua_field_existing(): void
    {
        $response = $this->actingAs($this->mhs)->get(route('seminar-submission.create', $this->ta));

        $response->assertOk()
            ->assertSee('data-review-root', false)
            ->assertSee('seminar-review', false)
            ->assertSee('data-review-panel', false)
            ->assertSee('data-review-sheet', false)
            ->assertSee('data-review-open', false)
            ->assertSee('data-review-close', false)
            ->assertSee('data-review-status', false)
            ->assertSee('data-review-submit', false)
            ->assertSee('data-review-leave', false)
            ->assertSee('Ringkasan pengajuan')
            ->assertSee('Belum Dikirim')
            ->assertSee('Info Mahasiswa')
            ->assertSee('Kirim Pengajuan')
            ->assertSee('Batal')
            ->assertSee('id="seminar-review-sheet" data-review-sheet', false)
            ->assertSee('form="seminar-form"', false)
            ->assertDontSee('Diteruskan kepada')
            // field existing dengan name/id yang sama
            ->assertSee('name="jenis" id="jenis"', false)
            ->assertSee('name="tanggal" id="tanggal"', false)
            ->assertSee('name="waktu" id="waktu"', false)
            ->assertSee('mt-5 grid gap-4 sm:grid-cols-2 seminar-review-schedule-fields', false)
            ->assertSee('name="lokasi" id="lokasi"', false)
            ->assertSee('name="meeting_link" id="meeting_link"', false)
            ->assertSee('name="undangan" id="undangan"', false)
            ->assertSee('name="undangan_kepada[]"', false)
            ->assertSee('name="materi_source"', false)
            ->assertSee('name="materi_upload" id="materi_upload"', false)
            ->assertSee('name="materi_workspace_id" id="materi_workspace_id"', false)
            ->assertSee('name="dokumen_tambahan[]" id="dokumen_tambahan"', false)
            ->assertSee('name="tautan[]"', false)
            ->assertSee('name="catatan_keterangan" id="catatan_keterangan"', false);
    }

    public function test_ringkasan_awal_memakai_nilai_old_yang_tersimpan(): void
    {
        $jenis = SeminarSubmission::JENIS_SEMINAR_HASIL;
        $labelJenis = SeminarSubmission::jenisOptionsFor($this->ta)[$jenis];

        $response = $this->actingAs($this->mhs)
            ->withSession([
                '_old_input' => [
                    'jenis' => $jenis,
                    'tanggal' => '2027-01-14',
                    'waktu' => '09:00',
                    'lokasi' => 'Gedung A, Ruang Sidang 2',
                    'catatan_keterangan' => 'Mohon disiapkan proyektor.',
                    'undangan_kepada' => ['pembimbing_1'],
                    'tautan' => ['https://example.com/data'],
                ],
            ])
            ->get(route('seminar-submission.create', $this->ta));

        $response->assertOk()
            ->assertSee('data-review-value="jenis"', false)
            ->assertSee('data-review-value="jadwal"', false)
            ->assertSee('data-review-value="undangan"', false)
            ->assertSee('data-review-value="materi"', false)
            ->assertSee('data-review-value="tambahan"', false)
            ->assertSee('data-review-value="catatan"', false)
            ->assertSee($labelJenis)
            ->assertSee('14 Jan 2027')
            ->assertSee('09.00 WIB')
            ->assertSee('Gedung A, Ruang Sidang 2')
            ->assertSee('Mohon disiapkan proyektor')
            ->assertSee('1 penerima')
            ->assertSee('0 file · 1 tautan');
    }

    public function test_post_kosong_ditolak_dan_halaman_error_menampilkan_ringkasan_error(): void
    {
        $url = route('seminar-submission.create', $this->ta);

        $response = $this->actingAs($this->mhs)->from($url)
            ->post(route('seminar-submission.store', $this->ta), []);

        $response->assertRedirect($url);
        $response->assertSessionHasErrors(['tanggal', 'waktu', 'undangan', 'undangan_kepada']);

        $this->assertSame(0, SeminarSubmission::where('mahasiswa_ta_id', $this->ta->id)->count());

        $page = $this->actingAs($this->mhs)->get($url);

        $page->assertOk()
            ->assertSee('data-review-errors', false)
            ->assertSee('role="alert"', false)
            ->assertSee('Periksa kembali pengajuan Anda')
            ->assertSee('data-review-error-link', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="tanggal-error"', false)
            ->assertSee('id="tanggal-error"', false);
    }

    public function test_form_mempertahankan_struktur_upload_tambahan_tautan_toggle_dan_catatan_penting(): void
    {
        Institution::query()->update(['seminar_hardcopy_note' => 'Bawa hardcopy saat jadwal seminar.']);
        Cache::flush();

        $response = $this->actingAs($this->mhs)->get(route('seminar-submission.create', $this->ta));

        $response->assertOk()
            ->assertSee('form-workspace-grid', false)
            ->assertSee('id="seminar-form"', false)
            ->assertSee('toggleMateriSource', false)
            ->assertSee('data-upload="undangan"', false)
            ->assertSee('data-upload="materi_upload"', false)
            ->assertSee('data-multi-upload="dokumen_tambahan"', false)
            ->assertSee('data-tautan-list', false)
            ->assertSee('Catatan Penting')
            ->assertSee('Bawa hardcopy saat jadwal seminar.');
    }

    private function payloadValidDasar(): array
    {
        return [
            'tanggal' => now()->addWeek()->toDateString(),
            'waktu' => '09:00',
            'undangan' => UploadedFile::fake()->create('undangan.pdf', 100, 'application/pdf'),
            'undangan_kepada' => ['pembimbing_1'],
            'materi_upload' => UploadedFile::fake()->create('materi.pdf', 100, 'application/pdf'),
        ];
    }

    public function test_error_materi_upload_mode_workspace_mengarah_ke_kontrol_workspace_dan_id_unik(): void
    {
        $url = route('seminar-submission.create', $this->ta);
        $payload = $this->payloadValidDasar();
        unset($payload['materi_upload']);
        $payload['materi_source'] = 'workspace';
        $payload['materi_workspace_id'] = '';

        $response = $this->actingAs($this->mhs)->from($url)
            ->post(route('seminar-submission.store', $this->ta), $payload);

        $response->assertRedirect($url);
        $response->assertSessionHasErrors('materi_upload');

        $page = $this->actingAs($this->mhs)->get($url);

        $page->assertOk()
            ->assertSee('data-review-error-link="materi_workspace_id"', false)
            ->assertSee('href="#materi_workspace_id" data-review-error-link="materi_workspace_id"', false)
            ->assertSee('href="#materi_workspace_id" class="seminar-review-jump" data-review-jump="materi"', false)
            ->assertSee('id="materi_upload-error"', false);

        $html = $page->getContent();
        $this->assertSame(1, substr_count($html, 'id="materi_upload-error"'));
        $this->assertMatchesRegularExpression(
            '/<select name="materi_workspace_id" id="materi_workspace_id" class="form-control"(?![^>]*\bdisabled\b)[^>]*>/',
            $html
        );

        $xp = $this->xpath($html);
        $uploadError = $xp->query('//*[@id="materi_upload-error"]');
        $this->assertSame(1, $uploadError->length);
        $this->assertSame('p', $uploadError->item(0)->nodeName);

        $workspaceSelect = $xp->query('//select[@id="materi_workspace_id"]');
        $this->assertSame(1, $workspaceSelect->length);
        $this->assertSame('true', $workspaceSelect->item(0)->getAttribute('aria-invalid'));
        $workspaceDescribedBy = preg_split('/\s+/', trim($workspaceSelect->item(0)->getAttribute('aria-describedby')));
        $this->assertContains('materi_upload-error', $workspaceDescribedBy);
        $this->assertSame(1, $xp->query('//a[@data-review-error-link="materi_workspace_id" and @href="#materi_workspace_id"]')->length);
    }

    public function test_error_dokumen_tambahan_dan_tautan_mengaitkan_aria_dan_id_unik(): void
    {
        $url = route('seminar-submission.create', $this->ta);
        $payload = $this->payloadValidDasar();
        $payload['dokumen_tambahan'] = [
            UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->create('b.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->create('c.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->create('d.exe', 10, 'application/x-msdownload'),
        ];
        $payload['tautan'] = ['bukan-url'];

        $response = $this->actingAs($this->mhs)->from($url)
            ->post(route('seminar-submission.store', $this->ta), $payload);

        $response->assertRedirect($url);
        $response->assertSessionHasErrors(['dokumen_tambahan', 'dokumen_tambahan.3', 'tautan.0']);

        $page = $this->actingAs($this->mhs)->get($url);

        $page->assertOk()
            ->assertSee('aria-invalid="true" aria-describedby="tautan-items-error" data-review-error-keys="tautan.*"', false)
            ->assertSee('tautan-items-error', false)
            ->assertSee('dokumen_tambahan-error', false)
            ->assertSee('dokumen_tambahan-files-error', false)
            ->assertSee('value="bukan-url"', false)
            ->assertSee('0 file · 1 tautan');

        $xp = $this->xpath($page->getContent());
        foreach (['dokumen_tambahan-error', 'dokumen_tambahan-files-error', 'tautan-items-error'] as $id) {
            $errorNodes = $xp->query('//*[@id="'.$id.'"]');
            $this->assertSame(1, $errorNodes->length, 'Elemen error #'.$id.' harus dirender tepat sekali.');
            $this->assertSame('p', $errorNodes->item(0)->nodeName);
        }

        $multiInput = $xp->query('//input[@id="dokumen_tambahan"]');
        $this->assertSame(1, $multiInput->length);
        $this->assertSame('true', $multiInput->item(0)->getAttribute('aria-invalid'));
        $multiDescribedBy = preg_split('/\s+/', trim($multiInput->item(0)->getAttribute('aria-describedby')));
        $this->assertContains('dokumen_tambahan-error', $multiDescribedBy);
        $this->assertContains('dokumen_tambahan-files-error', $multiDescribedBy);

        $tautanList = $xp->query('//*[@id="tautan-list"]');
        $this->assertSame(1, $tautanList->length);
        $this->assertSame('true', $tautanList->item(0)->getAttribute('aria-invalid'));
        $tautanDescribedBy = preg_split('/\s+/', trim($tautanList->item(0)->getAttribute('aria-describedby')));
        $this->assertContains('tautan-items-error', $tautanDescribedBy);
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new \DOMXPath($document);
    }
}
