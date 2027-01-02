<?php

namespace Tests\Feature;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\User;
use App\Support\Logbook\ReviewWorkspacePresenter;
use App\Support\Logbook\StudentWorkspacePresenter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * UI anotasi PDF layar penuh: kontrak presentasi tambahan (nama berkas,
 * URL ekspor) dan regresi ekspor PDF bertanda (FPDF margin protected).
 */
class UiAnnotationRoomTest extends TestCase
{
    use DatabaseTransactions;

    private User $mhs;

    private User $dosen;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        Storage::fake('local');
        foreach (['admin', 'dosen', 'mahasiswa'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $suffix = substr(md5(uniqid('', true)), 0, 8);
        $this->mhs = User::create([
            'name' => 'Mhs UI Anotasi',
            'email' => "ui-anotasi-mhs-{$suffix}@test.com",
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nim' => 'UI'.$suffix,
        ]);
        $this->mhs->assignRole('mahasiswa');
        $this->dosen = User::create([
            'name' => 'Dosen UI Anotasi',
            'email' => "ui-anotasi-dosen-{$suffix}@test.com",
            'password' => bcrypt('password'),
            'registration_status' => 'active',
            'nidn' => 'UI'.$suffix,
        ]);
        $this->dosen->assignRole('dosen');
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'pembimbing_1_id' => $this->dosen->id,
            'judul_ta' => 'UI Anotasi',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'fase' => 'proposal',
            'target_sesi' => 7,
        ]);
    }

    private function makeEntry(string $name, int $fileVersion = 1, string $status = LogbookEntry::STATUS_DRAFT, ?int $parentId = null): LogbookEntry
    {
        $path = 'lampiran/'.$fileVersion.'/'.$name;
        $pdf = Pdf::loadHTML('<h1>Dokumen UI Anotasi</h1><p>Tabel hasil uji.</p>')->output();
        Storage::disk('local')->put($path, $pdf);

        return LogbookEntry::create([
            'mahasiswa_ta_id' => $this->ta->id,
            'dosen_id' => $this->dosen->id,
            'jenis' => $parentId ? LogbookEntry::JENIS_REVISI : LogbookEntry::JENIS_LOGBOOK,
            'sesi_ke' => $parentId ? null : 1,
            'parent_entry_id' => $parentId,
            'tanggal_bimbingan' => now()->toDateString(),
            'tanggal_pengiriman' => $parentId ? now()->toDateString() : null,
            'topik' => 'Topik '.$name,
            'progres_kendala' => 'Ringkasan.',
            'status' => $status,
            'submitted_at' => $status === LogbookEntry::STATUS_SUBMITTED ? now() : null,
            'lampiran_path' => $path,
            'lampiran_original_name' => $name,
            'file_version' => $fileVersion,
            'content_version' => 1,
        ]);
    }

    public function test_student_presenter_menyertakan_nama_berkas_untuk_header_room(): void
    {
        $entry = $this->makeEntry('Draf-Layar-Penuh.pdf');
        $config = app(StudentWorkspacePresenter::class)->configFor($entry->fresh(), $this->mhs);

        $this->assertSame('Draf-Layar-Penuh.pdf', $config['display']['fileName']);
        $this->assertSame('Logbook', $config['display']['title']);
        $this->assertSame('logbook', $config['mode']);
        $this->assertTrue($config['hasFile']);
        $this->assertArrayNotHasKey('display', $config['entry']);
    }

    public function test_review_presenter_menambah_url_burn_dan_nama_berkas_dokumen(): void
    {
        $parent = $this->makeEntry('TSS-v1.pdf', 1, LogbookEntry::STATUS_SUBMITTED);
        $revisi = $this->makeEntry('TSS-v2.pdf', 1, LogbookEntry::STATUS_SUBMITTED, $parent->id);
        $config = app(ReviewWorkspacePresenter::class)->config($revisi->fresh(), $this->dosen, 'detail');

        $this->assertStringContainsString('/pdf/burn', $config['urls']['burn']);
        $this->assertStringContainsString('__TYPE__', $config['urls']['burn']);
        $docs = collect($config['projection']['documents'])->keyBy('entry_id');
        $this->assertSame('TSS-v2.pdf', $docs[$revisi->id]['file_name']);
        $this->assertSame('TSS-v1.pdf', $docs[$parent->id]['file_name']);
    }

    public function test_burn_pdf_dengan_anotasi_area_mengembalikan_pdf_valid(): void
    {
        $entry = $this->makeEntry('Burn-UI.pdf');
        $entry->comments()->create([
            'user_id' => $this->mhs->id,
            'file_type' => PdfComment::FILE_TYPE_DRAFT,
            'page_number' => 1,
            'comment' => 'Komentar sintetis untuk ekspor bertanda.',
            'pos_x' => 0.1,
            'pos_y' => 0.2,
            'x2' => 0.5,
            'y2' => 0.3,
            'resolution_status' => PdfComment::STATUS_OPEN,
            'is_resolved' => false,
        ]);

        $response = $this->actingAs($this->mhs)->get(route('logbook.pdf.burn', $entry));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertGreaterThan(1000, strlen($response->getContent()));
    }
}
