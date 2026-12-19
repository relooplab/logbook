<?php

namespace Tests\Feature\GoogleDrive;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

/**
 * Server Google Drive palsu (Http::fake) untuk tes sinkronisasi: mencatat semua
 * request dan menyimpan state item (nama, parent) agar alur createFolder,
 * rename, move, exists, upload, dan updateContent teruji tanpa jaringan.
 */
class FakeGoogleDrive
{
    /** @var list<array<string, mixed>> */
    public array $requests = [];

    /** @var array<string, array{name:string,parents:array<int,string>,kind:string}> */
    public array $items = [];

    public int $sequence = 0;

    public bool $deleted = false;

    /** @var list<string> nama berkas yang unggahannya dibuat gagal 500 */
    public array $failUploadNames = [];

    /** @var list<string> nama berkas yang unggahannya melempar ConnectionException */
    public array $failConnectionNames = [];

    /** @var array<string, array{status:int, headers?:array<string,string>, body?:array<string,mixed>}> */
    public array $uploadFailures = [];

    public function install(): self
    {
        $fake = $this;

        Http::fake([
            'https://www.googleapis.com/drive/v3/files*' => fn (ClientRequest $request) => $fake->handleApi($request),
            'https://www.googleapis.com/upload/drive/v3/files*' => fn (ClientRequest $request) => $fake->handleUpload($request),
            'https://oauth2.googleapis.com/*' => fn () => Http::response(['error' => 'invalid_grant'], 400),
        ]);

        return $this;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function writes(): array
    {
        return array_values(array_filter(
            $this->requests,
            fn (array $r) => in_array($r['method'], ['createFolder', 'rename', 'move', 'upload', 'updateContent', 'delete'], true)
        ));
    }

    public function countOf(string $method): int
    {
        return count(array_filter($this->requests, fn (array $r) => $r['method'] === $method));
    }

    public function resetLog(): void
    {
        $this->requests = [];
    }

    /**
     * Hapus item dari Drive palsu (simulasi user menghapus item di Drive).
     */
    public function deleteItem(string $id, bool $withDescendants = true): void
    {
        unset($this->items[$id]);

        if (! $withDescendants) {
            return;
        }

        foreach ($this->items as $itemId => $item) {
            if (in_array($id, $item['parents'], true)) {
                $this->deleteItem($itemId, true);
            }
        }
    }

    public function handleApi(ClientRequest $request)
    {
        $method = $request->method();
        $url = $request->url();
        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $id = $this->idFromPath($path);

        if ($method === 'POST') {
            $parents = array_values((array) ($request['parents'] ?? []));
            $name = (string) ($request['name'] ?? '');
            $appProperties = (array) ($request['appProperties'] ?? []);

            if ($parents !== [] && ! isset($this->items[$parents[0]])) {
                $this->requests[] = ['method' => 'createFolder', 'id' => null, 'name' => $name, 'parents' => $parents];

                return $this->notFound();
            }

            $newId = 'fld-'.(++$this->sequence);
            $this->items[$newId] = ['name' => $name, 'parents' => $parents, 'kind' => 'folder', 'appProperties' => $appProperties];
            $this->requests[] = ['method' => 'createFolder', 'id' => $newId, 'name' => $name, 'parents' => $parents, 'appProperties' => $appProperties];

            return Http::response(['id' => $newId], 200);
        }

        if ($method === 'GET') {
            if ($id === null && isset($query['q'])) {
                $this->requests[] = ['method' => 'list', 'q' => (string) $query['q']];
                $value = null;
                if (preg_match("/value='([^']+)'/", (string) $query['q'], $m)) {
                    $value = $m[1];
                }
                $files = [];
                if ($value !== null) {
                    foreach ($this->items as $itemId => $item) {
                        if (($item['appProperties']['logbook_key'] ?? null) === $value) {
                            $files[] = ['id' => $itemId];
                        }
                    }
                }

                return Http::response(['files' => $files], 200);
            }

            $this->requests[] = ['method' => 'exists', 'id' => $id];

            if ($id === null || ! isset($this->items[$id])) {
                return $this->notFound();
            }

            return Http::response(['id' => $id, 'trashed' => false], 200);
        }

        if ($method === 'PATCH') {
            if (isset($query['addParents'])) {
                $newParent = explode(',', (string) $query['addParents'])[0];
                $oldParent = (string) ($query['removeParents'] ?? '');
                $this->requests[] = ['method' => 'move', 'id' => $id, 'from' => $oldParent, 'to' => $newParent];

                if ($id === null || ! isset($this->items[$id])) {
                    return $this->notFound();
                }

                if (! isset($this->items[$newParent])) {
                    return $this->notFound();
                }

                $this->items[$id]['parents'] = [$newParent];

                return Http::response(['id' => $id], 200);
            }

            $name = (string) ($request['name'] ?? '');
            $this->requests[] = ['method' => 'rename', 'id' => $id, 'name' => $name];

            if ($id === null || ! isset($this->items[$id])) {
                return $this->notFound();
            }

            $this->items[$id]['name'] = $name;

            return Http::response(['id' => $id], 200);
        }

        if ($method === 'DELETE') {
            $this->deleted = true;
            $this->requests[] = ['method' => 'delete', 'id' => $id];

            return Http::response('', 204);
        }

        $this->requests[] = ['method' => strtolower($method), 'id' => $id, 'url' => $url];

        return Http::response(['id' => $id ?? 'unknown'], 200);
    }

    public function handleUpload(ClientRequest $request)
    {
        $method = $request->method();
        $url = $request->url();
        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $id = $this->idFromPath($path);

        if ($method === 'POST') {
            $parts = collect($request->data())->keyBy('name');
            $metadata = json_decode((string) ($parts['metadata']['contents'] ?? '{}'), true) ?: [];
            $name = (string) ($metadata['name'] ?? '');
            $parents = array_values((array) ($metadata['parents'] ?? []));
            $appProperties = (array) ($metadata['appProperties'] ?? []);

            if (in_array($name, $this->failConnectionNames, true)) {
                $this->requests[] = ['method' => 'uploadConnectionError', 'id' => null, 'name' => $name, 'parents' => $parents];

                throw new ConnectionException('simulasi koneksi terputus saat unggah '.$name);
            }

            if (isset($this->uploadFailures[$name])) {
                $failure = $this->uploadFailures[$name];
                $this->requests[] = ['method' => 'uploadFailed', 'id' => null, 'name' => $name, 'parents' => $parents, 'status' => $failure['status']];

                return Http::response(
                    $failure['body'] ?? ['error' => ['code' => $failure['status'], 'status' => 'ERROR']],
                    $failure['status'],
                    $failure['headers'] ?? []
                );
            }

            if (in_array($name, $this->failUploadNames, true)) {
                $this->requests[] = ['method' => 'uploadFailed', 'id' => null, 'name' => $name, 'parents' => $parents, 'status' => 500];

                return Http::response(['error' => ['code' => 500, 'status' => 'INTERNAL']], 500);
            }

            if ($parents === [] || ! isset($this->items[$parents[0]])) {
                $this->requests[] = ['method' => 'uploadMissing', 'id' => null, 'name' => $name, 'parents' => $parents, 'status' => 404];

                return $this->notFound();
            }

            $newId = 'file-'.(++$this->sequence);
            $this->items[$newId] = ['name' => $name, 'parents' => $parents, 'kind' => 'file', 'appProperties' => $appProperties];
            $this->requests[] = ['method' => 'upload', 'id' => $newId, 'name' => $name, 'parents' => $parents, 'appProperties' => $appProperties];

            return Http::response(['id' => $newId], 200);
        }

        if ($method === 'PATCH' && str_contains((string) ($query['uploadType'] ?? ''), 'resumable')) {
            $this->requests[] = ['method' => 'updateContentInit', 'id' => $id];

            return Http::response('', 200, ['Location' => 'https://upload.example.test/session/'.$id]);
        }

        if ($method === 'PATCH') {
            $this->requests[] = ['method' => 'updateContent', 'id' => $id];

            if ($id === null || ! isset($this->items[$id])) {
                return $this->notFound();
            }

            return Http::response(['id' => $id], 200);
        }

        $this->requests[] = ['method' => strtolower($method), 'id' => $id, 'url' => $url];

        return Http::response(['id' => $id ?? 'unknown'], 200);
    }

    private function idFromPath(string $path): ?string
    {
        if (preg_match('#/files/([^/]+)$#', $path, $matches)) {
            return rawurldecode($matches[1]);
        }

        return null;
    }

    private function notFound()
    {
        return Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND']], 404);
    }
}
