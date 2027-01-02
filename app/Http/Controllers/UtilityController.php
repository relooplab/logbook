<?php

namespace App\Http\Controllers;

use App\Imports\MahasiswaImport;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\User;
use App\Models\WorkspaceFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class UtilityController extends Controller
{
    /**
     * Global search (Cmd+K): mahasiswa, entry, file workspace.
     */
    public function globalSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        $user = $request->user();

        if ($q === '') {
            return response()->json(['users' => [], 'entries' => [], 'files' => []]);
        }

        // Mahasiswa & dosen — hanya yang punya hubungan langsung dengan pencari.
        $users = User::where(function ($w) use ($q) {
            $w->where('name', 'like', "%{$q}%")
                ->orWhere('nim', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%");
        })
        ->with('roles')
        ->get(['id', 'name', 'nim'])
        ->filter(fn ($u) => $user->isAdmin() || $user->id === $u->id || $user->hasDirectRelation($u)
            || ($user->isDosen() && $u->isMahasiswa() && $u->allPrograms()->get()
                ->contains(fn (MahasiswaTa $program) => $program->isPembimbing($user) || $program->isPenguji($user))))
        ->take(8)
        ->values();

        // Entry logbook — hanya dari TA yang terhubung dengan pencari.
        $entriesQuery = LogbookEntry::where(function ($w) use ($q) {
            $w->where('topik', 'like', "%{$q}%")
                ->orWhere('progres_kendala', 'like', "%{$q}%")
                ->orWhereHas('mahasiswaTa.mahasiswa', fn ($m) => $m->where('name', 'like', "%{$q}%"));
        })
        ->with('mahasiswaTa.mahasiswa');

        if ($user->isDosen() && ! $user->isAdmin()) {
            $entriesQuery->excludeUnsentDrafts();
        }

        $entries = $entriesQuery
        ->get()
        ->filter(function ($e) use ($user) {
            if ($user->isAdmin()) {
                return true;
            }
            $ta = $e->mahasiswaTa;
            if (!$ta) {
                return false;
            }
            // Mahasiswa pemilik/anggota TA.
            if ($ta->isMember($user)) {
                return true;
            }
            // Draf belum dikirim tidak boleh muncul untuk dosen.
            if ($user->isDosen() && $e->isUnsentDraft()) {
                return false;
            }
            // Dosen pembimbing/penguji.
            if ($user->isDosen() && ($ta->isPembimbing($user) || $ta->isPenguji($user))) {
                return true;
            }
            // Dosen lain yang punya hubungan langsung dengan dosen terkait TA.
            if ($user->isDosen()) {
                foreach ($ta->allDosenIds() as $dosenId) {
                    if ($dosen = User::find($dosenId)) {
                        if ($user->hasDirectRelation($dosen)) {
                            return true;
                        }
                    }
                }
            }
            return false;
        })
        ->take(8)
        ->values();

        // File workspace — hanya dari TA yang terhubung dengan pencari.
        $files = WorkspaceFile::where(function ($w) use ($q) {
            $w->where('original_name', 'like', "%{$q}%")
                ->orWhere('description', 'like', "%{$q}%");
        })
        ->with('mahasiswaTa.mahasiswa')
        ->get()
        ->filter(function ($f) use ($user) {
            if ($user->isAdmin()) {
                return true;
            }
            // File workspace pribadi dosen.
            if ($f->user_id) {
                return $f->user_id === $user->id;
            }
            $ta = $f->mahasiswaTa;
            if (!$ta) {
                return false;
            }
            if ($ta->isMember($user)) {
                return true;
            }
            if ($user->isDosen() && ($ta->isPembimbing($user) || $ta->isPenguji($user))) {
                return true;
            }
            if ($user->isDosen()) {
                foreach ($ta->allDosenIds() as $dosenId) {
                    if ($dosen = User::find($dosenId)) {
                        if ($user->hasDirectRelation($dosen)) {
                            return true;
                        }
                    }
                }
            }
            return false;
        })
        ->take(8)
        ->values();

        return response()->json([
            'users' => $users->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'nim' => $u->nim,
                'url' => $this->searchUserUrl($u, $user),
            ]),
            'entries' => $entries->map(fn ($e) => [
                'id' => $e->id,
                'title' => $e->topik ?: ('Revisi '.$e->mahasiswaTa?->mahasiswa?->name),
                'student' => $e->mahasiswaTa?->mahasiswa?->name,
                'url' => route('logbook.show', $e),
            ]),
            'files' => $files->map(fn ($f) => [
                'id' => $f->id,
                'name' => $f->original_name,
                'student' => $f->mahasiswaTa?->mahasiswa?->name,
                'url' => $f->canPreview() ? route('workspace.preview', $f) : route('workspace.download', $f),
            ]),
        ]);
    }

    private function searchUserUrl(User $result, User $viewer): string
    {
        if ($result->isMahasiswa()) {
            $program = $result->allPrograms()
                ->orderByRaw("CASE WHEN jenis = 'ta' THEN 0 ELSE 1 END")
                ->orderByRaw("CASE WHEN status_ta = 'aktif' THEN 0 ELSE 1 END")
                ->orderByDesc('id')
                ->get()
                ->first(function (MahasiswaTa $program) use ($viewer) {
                    if ($viewer->isAdmin()) {
                        return $viewer->isSystemAdmin() || $viewer->institution_id === null
                            || $program->institution_id === $viewer->institution_id;
                    }

                    return ($viewer->isDosen() && ($program->isPembimbing($viewer) || $program->isPenguji($viewer)))
                        || ($viewer->isMahasiswa() && $program->isMember($viewer));
                });

            if ($program) {
                return route($program->isKp() ? 'mahasiswa-kp.show' : 'mahasiswa-ta.show', $program);
            }
        }

        return route('profile.show', $result);
    }

    /**
     * Import mahasiswa via Excel (admin).
     */
    public function importMahasiswa(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin(), 403, 'Hanya admin yang dapat melakukan import mahasiswa.');

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
            'pembimbing_default' => ['nullable', 'integer', 'min:1', function ($attr, $value, $fail) {
                if ((int) $value > 0 && ! \App\Models\User::role('dosen')->where('registration_status', 'active')->whereKey((int) $value)->exists()) {
                    $fail('Pembimbing default harus dosen aktif.');
                }
            }],
        ]);

        $defaultPembimbing = $request->filled('pembimbing_default')
            ? (int) $request->input('pembimbing_default')
            : User::role('dosen')->where('registration_status', 'active')->orderBy('name')->value('id');

        if ($defaultPembimbing === null) {
            return back()->with('error', 'Belum ada dosen aktif untuk dijadikan pembimbing default. Isi kolom pembimbing1_nidn di berkas atau tambahkan dosen aktif terlebih dahulu.')->withInput();
        }

        $targetSesi = (int) $request->input('target_sesi', 7);

        $import = new MahasiswaImport($defaultPembimbing, $targetSesi);
        Excel::import($import, $request->file('file'));

        \App\Support\Audit::log('Admin import mahasiswa', [
            'file' => $request->file('file')?->getClientOriginalName(),
            'pembimbing_default' => $defaultPembimbing,
            'errors' => count($import->errors),
        ]);

        if (!empty($import->errors)) {
            return back()
                ->with('success', 'Import mahasiswa selesai (sebagian baris dilewati).')
                ->with('import_errors', $import->errors);
        }

        return back()->with('success', 'Import mahasiswa selesai.');
    }
}
