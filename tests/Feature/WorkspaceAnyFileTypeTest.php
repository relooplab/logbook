<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\MahasiswaTa;
use App\Models\SeminarSubmission;
use App\Models\User;
use App\Models\WorkspaceFile;
use App\Support\UploadedFileSafety;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Workspace menerima semua jenis berkas dengan mitigasi ala Google Drive:
 * penyimpanan pasif, MIME dari isi, unduhan attachment + nosniff + CSP
 * sandbox, pratinjau terbatas (PDF/gambar raster/teks terverifikasi),
 * label risiko, dan header keamanan aplikasi.
 */
class WorkspaceAnyFileTypeTest extends TestCase
{
    use DatabaseTransactions;

    private const PNG_1PX = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private User $mhs;

    private User $dosen;

    private MahasiswaTa $ta;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        foreach (['mahasiswa', 'dosen'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $this->mhs = $this->account('mahasiswa', 'Mhs AnyFile');
        $this->dosen = $this->account('dosen', 'Dosen AnyFile');
        $this->ta = MahasiswaTa::create([
            'user_id' => $this->mhs->id,
            'jenis' => MahasiswaTa::JENIS_TA,
            'fase' => 'proposal',
            'status_ta' => MahasiswaTa::STATUS_AKTIF,
            'target_sesi' => 7,
            'judul_ta' => 'Judul AnyFile '.uniqid(),
            'pembimbing_1_id' => $this->dosen->id,
        ]);
    }

    private function account(string $role, string $name): User
    {
        $suffix = uniqid();
        $user = User::create([
            'name' => $name.' '.$suffix, 'email' => $suffix.'@anyfile.test',
            'password' => bcrypt('password'), 'registration_status' => 'active',
            'nim' => $role === 'mahasiswa' ? 'ANY'.$suffix : null,
            'whatsapp' => '6281234567890',
        ]);
        $user->assignRole($role);

        return $user;
    }

    /** UploadedFile "nyata" (bukan fake) supaya MIME dideteksi dari isi via finfo. */
    private function realUpload(string $name, string $content, string $clientMime): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'anyfile');
        file_put_contents($tmp, $content);

        return new UploadedFile($tmp, $name, $clientMime, null, true);
    }

    private function uploadToWorkspace(UploadedFile $file): WorkspaceFile
    {
        $this->actingAs($this->mhs)->post(route('workspace.store', $this->ta), [
            'files' => [$file],
            'bab' => 'Lampiran',
        ])->assertSessionHasNoErrors();

        return WorkspaceFile::where('mahasiswa_ta_id', $this->ta->id)->latest('id')->firstOrFail();
    }

    private function assertPassiveAttachment($response, string $expectedName): void
    {
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/octet-stream');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString($expectedName, (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
        $response->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
    }

    public function test_program_files_are_accepted_and_stored_passively(): void
    {
        foreach (['aplikasi-kp.apk', 'setup.exe', 'deploy.sh', 'arsip.zip', 'model.dwg'] as $name) {
            $file = $this->uploadToWorkspace(UploadedFile::fake()->createWithContent($name, 'PK binary '.$name));

            $this->assertSame($name, $file->original_name);
            $this->assertStringStartsWith('workspace/'.$this->ta->id.'/', $file->path);
            $this->assertSame('', pathinfo($file->path, PATHINFO_EXTENSION), 'Berkas disimpan tanpa ekstensi.');
            Storage::disk('local')->assertExists($file->path);
        }
    }

    public function test_mime_type_comes_from_content_not_client_claim(): void
    {
        $file = $this->uploadToWorkspace($this->realUpload(
            'nilai.pdf',
            '<html><body><script>alert(document.cookie)</script></body></html>',
            'application/pdf'
        ));

        $this->assertSame('text/html', $file->mime_type);
    }

    public function test_download_is_always_passive_attachment(): void
    {
        $file = $this->uploadToWorkspace(UploadedFile::fake()->createWithContent('serangan.html', '<script>alert(1)</script>'));

        $response = $this->actingAs($this->dosen)->get(route('workspace.download', $file));

        $this->assertPassiveAttachment($response, 'serangan.html');
    }

    public function test_active_content_is_never_previewed_inline(): void
    {
        $html = $this->uploadToWorkspace(UploadedFile::fake()->createWithContent('halaman.html', '<script>alert(1)</script>'));
        $svg = $this->uploadToWorkspace(UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'));

        foreach ([$html, $svg] as $file) {
            $this->assertFalse($file->canPreview());
            $this->assertPassiveAttachment($this->actingAs($this->dosen)->get(route('workspace.preview', $file)), $file->original_name);
        }
    }

    public function test_fake_pdf_falls_back_to_download(): void
    {
        $file = $this->uploadToWorkspace($this->realUpload('bab1.pdf', '<html><script>alert(1)</script></html>', 'application/pdf'));
        // Meski tercatat .pdf, isi bukan PDF → tidak disajikan inline.
        $file->update(['mime_type' => 'application/pdf']);

        $this->assertPassiveAttachment($this->actingAs($this->dosen)->get(route('workspace.preview', $file)), 'bab1.pdf');
    }

    public function test_real_pdf_image_and_text_are_previewed_inline_with_nosniff(): void
    {
        $pdf = $this->uploadToWorkspace($this->realUpload('bab2.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF", 'application/pdf'));
        $png = $this->uploadToWorkspace($this->realUpload('grafik.png', base64_decode(self::PNG_1PX), 'image/png'));
        $txt = $this->uploadToWorkspace($this->realUpload('script.py', "print('halo')\n", 'text/x-python'));

        $cases = [
            [$pdf, 'application/pdf'],
            [$png, 'image/png'],
            [$txt, 'text/plain; charset=UTF-8'],
        ];

        foreach ($cases as [$file, $contentType]) {
            $this->assertTrue($file->canPreview());
            $response = $this->actingAs($this->dosen)->get(route('workspace.preview', $file));
            $response->assertOk();
            $response->assertHeader('Content-Type', $contentType);
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));
        }

        // Gambar & teks tetap dalam CSP sandbox; PDF tanpa sandbox (penampil PDF browser).
        $this->assertStringContainsString('sandbox', (string) $this->actingAs($this->dosen)->get(route('workspace.preview', $txt))->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('sandbox', (string) $this->actingAs($this->dosen)->get(route('workspace.preview', $pdf))->headers->get('Content-Security-Policy'));
    }

    public function test_bidi_and_control_characters_are_removed_from_names(): void
    {
        $trick = "tugas\u{202E}fdp.exe";
        $file = $this->uploadToWorkspace(UploadedFile::fake()->createWithContent($trick, 'MZ'));

        $this->assertSame('tugasfdp.exe', $file->original_name);
        $this->assertTrue($file->isRisky());
        $this->assertSame('exe', $file->extension());

        $this->assertSame('laporan akhir.pdf', UploadedFileSafety::cleanName("lapo\u{200B}ran\u{0007} akhir.pdf"));
        $this->assertSame('berkas', UploadedFileSafety::cleanName("\u{202E}\u{200F}"));
        $this->assertSame('x.txt', UploadedFileSafety::cleanName('../../etc/x.txt'));
    }

    public function test_risky_files_show_label_and_download_confirmation(): void
    {
        $apk = $this->uploadToWorkspace(UploadedFile::fake()->createWithContent('aplikasi.apk', 'PK'));
        $macro = $this->uploadToWorkspace(UploadedFile::fake()->createWithContent('rekap.xlsm', 'PK'));
        $safe = $this->uploadToWorkspace(UploadedFile::fake()->createWithContent('data.csv', "a,b\n1,2\n"));

        $this->assertTrue($apk->isRisky());
        $this->assertTrue($macro->isRisky());
        $this->assertFalse($safe->isRisky());

        $this->actingAs($this->dosen)->get(route('workspace.index', $this->ta))
            ->assertOk()
            ->assertSee('Berisiko · .apk')
            ->assertSee('Berisiko · .xlsm')
            ->assertDontSee('Berisiko · .csv')
            ->assertSee('return confirm(', false);

        // Zona unggah (hanya untuk yang boleh mengunggah) menjelaskan kebijakan baru.
        $this->actingAs($this->mhs)->get(route('workspace.index', $this->ta))
            ->assertOk()
            ->assertSee('Semua jenis file')
            ->assertDontSee('accept=".pdf,.doc,.docx,.xls,.xlsx"', false);
    }

    public function test_chat_upload_accepts_any_type(): void
    {
        $thread = Conversation::create([
            'user_one_id' => min($this->mhs->id, $this->dosen->id),
            'user_two_id' => max($this->mhs->id, $this->dosen->id),
            'mahasiswa_ta_id' => $this->ta->id,
        ]);

        $this->actingAs($this->mhs)->post(route('chat.store', $thread), [
            'files' => [UploadedFile::fake()->createWithContent('kode-sumber.zip', 'PK zip')],
        ])->assertSessionHasNoErrors()->assertRedirect(route('chat.show', $thread));

        $file = WorkspaceFile::where('mahasiswa_ta_id', $this->ta->id)->latest('id')->firstOrFail();
        $this->assertSame('kode-sumber.zip', $file->original_name);
        $this->assertSame('', pathinfo($file->path, PATHINFO_EXTENSION));
    }

    public function test_personal_workspace_stores_passively(): void
    {
        $this->actingAs($this->dosen)->post(route('workspace.personal-store'), [
            'files' => [UploadedFile::fake()->createWithContent('instalasi.msi', 'MSI')],
            'bab' => 'Perangkat',
        ])->assertSessionHasNoErrors();

        $file = WorkspaceFile::where('user_id', $this->dosen->id)->latest('id')->firstOrFail();
        $this->assertSame('instalasi.msi', $file->original_name);
        $this->assertSame('', pathinfo($file->path, PATHINFO_EXTENSION));
        $this->assertTrue($file->isRisky());

        $this->assertPassiveAttachment($this->actingAs($this->dosen)->get(route('workspace.download', $file)), 'instalasi.msi');
    }

    public function test_seminar_materi_from_workspace_must_match_institution_types(): void
    {
        $exe = $this->uploadToWorkspace(UploadedFile::fake()->createWithContent('materi.exe', 'MZ'));
        $pdf = $this->uploadToWorkspace(UploadedFile::fake()->createWithContent('materi.pdf', '%PDF-1.4 materi'));

        $payload = fn (WorkspaceFile $f) => [
            'tanggal' => now()->addWeek()->toDateString(),
            'waktu' => '09:00',
            'undangan' => UploadedFile::fake()->create('undangan.pdf', 100, 'application/pdf'),
            'undangan_kepada' => ['pembimbing_1'],
            'materi_workspace_id' => $f->id,
        ];

        $this->actingAs($this->mhs)->from(route('seminar-submission.create', $this->ta))
            ->post(route('seminar-submission.store', $this->ta), $payload($exe))
            ->assertSessionHasErrors('materi_workspace_id');
        $this->assertSame(0, SeminarSubmission::where('mahasiswa_ta_id', $this->ta->id)->count());

        // Picker materi tidak menawarkan berkas yang jenisnya tidak diizinkan.
        $this->actingAs($this->mhs)->get(route('seminar-submission.create', $this->ta))
            ->assertOk()
            ->assertSee('materi.pdf')
            ->assertDontSee('materi.exe');

        $this->actingAs($this->mhs)->post(route('seminar-submission.store', $this->ta), $payload($pdf))
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertSame(1, SeminarSubmission::where('mahasiswa_ta_id', $this->ta->id)->count());
    }

    public function test_application_sends_security_headers(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_hsts_only_when_https(): void
    {
        $this->get('/login')->assertHeaderMissing('Strict-Transport-Security');

        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=15552000');
    }
}
