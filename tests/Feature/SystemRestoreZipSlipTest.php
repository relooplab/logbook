<?php

namespace Tests\Feature;

use App\Services\Backup\RestoreValidationException;
use App\Services\SystemRestoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use ReflectionMethod;
use Tests\TestCase;
use ZipArchive;

/**
 * CAN-012: extractZip() harus menolak entri ZIP yang keluar dari direktori
 * tujuan (zip slip) sebelum mengekstrak apapun. extractZip dipanggil langsung
 * via Reflection agar tidak menjalankan restore() penuh (terlalu destruktif).
 */
class SystemRestoreZipSlipTest extends TestCase
{
    use DatabaseTransactions;

    private ?string $tmpRoot = null;

    private ?string $destDir = null;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->tmpRoot = storage_path('framework/restore-tmp/uji-'.uniqid());
        $this->destDir = $this->tmpRoot.'/extract';
        File::ensureDirectoryExists($this->destDir);
    }

    protected function tearDown(): void
    {
        if ($this->destDir !== null) {
            foreach ([dirname($this->destDir).'/evil.txt', dirname($this->destDir, 2).'/evil.txt'] as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        }

        if ($this->tmpRoot !== null) {
            File::deleteDirectory($this->tmpRoot);
        }

        parent::tearDown();
    }

    /**
     * @param  array<string,string>  $entries
     */
    private function makeZip(string $name, array $entries): string
    {
        $path = $this->tmpRoot.'/'.$name;
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        foreach ($entries as $entry => $content) {
            $this->assertTrue($zip->addFromString($entry, $content), 'Gagal menambah entri: '.$entry);
        }

        $zip->close();

        return $path;
    }

    private function invokeExtractZip(string $zipPath, string $destDir): void
    {
        $service = app(SystemRestoreService::class);
        $method = new ReflectionMethod($service, 'extractZip');
        $method->setAccessible(true);
        $method->invoke($service, $zipPath, $destDir);
    }

    private function assertDitolak(string $zipPath): void
    {
        try {
            $this->invokeExtractZip($zipPath, $this->destDir);
            $this->fail('extractZip seharusnya melempar RestoreValidationException.');
        } catch (RestoreValidationException $e) {
            $this->assertStringContainsString('tidak aman', $e->getMessage());
        }
    }

    public function test_menolak_entri_traversal_dua_level_dan_tidak_mengekstrak_apapun(): void
    {
        $zipPath = $this->makeZip('traversal-dua-level.zip', [
            'database.sql' => '-- dump',
            'manifest.json' => '{"is_full":true}',
            '../../evil.txt' => 'jahat',
        ]);

        $this->assertDitolak($zipPath);

        $this->assertFileDoesNotExist(dirname($this->destDir).'/evil.txt');
        $this->assertFileDoesNotExist(dirname($this->destDir, 2).'/evil.txt');
        $this->assertCount(0, File::allFiles($this->destDir));
    }

    public function test_menolak_entri_traversal_bersarang(): void
    {
        $zipPath = $this->makeZip('traversal-bersarang.zip', [
            'database.sql' => '-- dump',
            'manifest.json' => '{"is_full":true}',
            'storage/../../evil.txt' => 'jahat',
        ]);

        $this->assertDitolak($zipPath);

        $this->assertFileDoesNotExist(dirname($this->destDir).'/evil.txt');
        $this->assertFileDoesNotExist(dirname($this->destDir, 2).'/evil.txt');
        $this->assertCount(0, File::allFiles($this->destDir));
    }

    public function test_menolak_entri_path_absolut(): void
    {
        $zipPath = $this->makeZip('absolut.zip', [
            'database.sql' => '-- dump',
            'manifest.json' => '{"is_full":true}',
            '/tmp/evil-cansp.txt' => 'jahat',
        ]);

        $this->assertDitolak($zipPath);
        $this->assertCount(0, File::allFiles($this->destDir));
    }

    public function test_menolak_entri_drive_letter(): void
    {
        foreach (['C:\\evil.txt', 'C:/evil.txt'] as $index => $entry) {
            $zipPath = $this->makeZip('drive-'.$index.'.zip', [
                'database.sql' => '-- dump',
                'manifest.json' => '{"is_full":true}',
                $entry => 'jahat',
            ]);

            $this->assertDitolak($zipPath);
            $this->assertCount(0, File::allFiles($this->destDir));
        }
    }

    public function test_zip_normal_berhasil_diekstrak(): void
    {
        $zipPath = $this->makeZip('normal.zip', [
            'database.sql' => '-- dump',
            'manifest.json' => '{"is_full":true}',
            'storage/app/contoh.txt' => 'halo dunia',
        ]);

        $this->invokeExtractZip($zipPath, $this->destDir);

        $contoh = $this->destDir.'/storage/app/contoh.txt';
        $this->assertFileExists($contoh);
        $this->assertSame('halo dunia', file_get_contents($contoh));
        $this->assertFileExists($this->destDir.'/database.sql');
        $this->assertFileExists($this->destDir.'/manifest.json');
    }
}
