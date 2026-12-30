<?php

namespace Tests\Unit;

use App\Support\Logbook\ViewerReturnTo;
use Illuminate\Http\Request;
use Tests\TestCase;

class ViewerReturnToTest extends TestCase
{
    public function test_resolves_exact_create_revisi_origin(): void
    {
        $request = Request::create('/logbook/63/pdf/viewer', 'GET', [
            'return_to' => '/logbook/create-revisi?draft_id=64&program=ta&step=1',
        ]);

        $result = ViewerReturnTo::resolve($request);

        $this->assertNotNull($result);
        $this->assertSame('Kembali ke Kirim Perbaikan', $result['label']);
        $parts = parse_url($result['url']);
        $this->assertSame('/logbook/create-revisi', $parts['path']);
        parse_str($parts['query'] ?? '', $query);
        $this->assertSame('64', $query['draft_id'] ?? null);
        $this->assertSame('ta', $query['program'] ?? null);
        $this->assertSame('1', $query['step'] ?? null);
    }

    public function test_resolves_create_logbook_and_edit_origins(): void
    {
        $create = ViewerReturnTo::resolve(Request::create('/logbook/1/pdf/viewer', 'GET', [
            'return_to' => '/logbook/create?draft_id=9&program=ta&step=2',
        ]));
        $this->assertNotNull($create);
        $this->assertSame('Kembali ke Tambah Logbook', $create['label']);
        $this->assertStringContainsString('/logbook/create?draft_id=9', $create['url']);

        $edit = ViewerReturnTo::resolve(Request::create('/logbook/62/pdf/viewer', 'GET', [
            'return_to' => '/logbook/62/edit',
        ]));
        $this->assertNotNull($edit);
        $this->assertSame('Kembali ke Edit Entri', $edit['label']);
        $this->assertStringEndsWith('/logbook/62/edit', $edit['url']);
    }

    public function test_rejects_external_and_unknown_origins(): void
    {
        foreach ([
            'https://evil.example/logbook/create-revisi',
            '//evil.example/logbook/create-revisi',
            '/logout',
            '/logbook/63/pdf/viewer?return_to=/logbook/create-revisi',
            '/logbook/create-revisi?draft_id=abc&program=ta&step=1',
            '/logbook/create-revisi?draft_id=64&program=ta&step=9',
        ] as $returnTo) {
            $request = Request::create('/logbook/63/pdf/viewer', 'GET', ['return_to' => $returnTo]);
            $this->assertNull(ViewerReturnTo::resolve($request), $returnTo);
        }
    }

    public function test_origin_path_keeps_path_and_query(): void
    {
        $request = Request::create('/logbook/create-revisi?draft_id=64&program=ta&step=1');

        $this->assertSame('/logbook/create-revisi?draft_id=64&program=ta&step=1', ViewerReturnTo::originPath($request));
    }

    public function test_resolves_autopull_origin_flag(): void
    {
        $result = ViewerReturnTo::resolve(Request::create('/logbook/1/pdf/viewer', 'GET', [
            'return_to' => '/logbook/create?draft_id=9&program=ta&step=3&autopull=1',
        ]));

        $this->assertNotNull($result);
        $this->assertStringContainsString('autopull=1', $result['url']);
    }
}
