<?php

namespace App\Http\Controllers;

use App\Models\FinalizationApproval;
use App\Models\FinalizationDecision;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Notifications\FinalizationReviewRequested;
use App\Services\StorageUsageService;
use App\Services\TaCompletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinalizationController extends Controller
{
    public function index(Request $request, MahasiswaTa $mahasiswaTa): View
    {
        abort_unless($mahasiswaTa->isMember($request->user()), 403);
        abort_unless($mahasiswaTa->status_ta === MahasiswaTa::STATUS_AKTIF, 403, 'Program belum aktif.');
        $finalization = $mahasiswaTa->finalization ?? $mahasiswaTa->finalization()->create([]);
        $finalization->load(['approvals.pembimbing', 'decisions.user']);
        $mahasiswaTa->loadMissing(['mahasiswa', 'pembimbing1', 'pembimbing2', 'penguji1', 'penguji2', 'selesaiOleh']);
        $finalization->setRelation('mahasiswaTa', $mahasiswaTa);
        return view('finalization.index', compact('mahasiswaTa', 'finalization'));
    }

    public function store(Request $request, MahasiswaTa $mahasiswaTa): RedirectResponse
    {
        $user = $request->user();
        abort_unless($mahasiswaTa->isMember($user), 403);
        abort_unless($mahasiswaTa->status_ta === MahasiswaTa::STATUS_AKTIF, 403, 'Program belum aktif.');

        $isKp = $mahasiswaTa->isKp();
        $preview = $mahasiswaTa->finalization()->first();
        $items = ($preview ?? new ThesisFinalization)->itemsFor($mahasiswaTa);

        $rules = [
            'aksi' => ['nullable', Rule::in(['draft', 'kirim'])],
            'pernyataan' => ['nullable', 'array'],
        ];
        if (! $isKp) {
            $rules['abstrak'] = ['nullable', 'string', 'max:5000'];
            $rules['keyword'] = ['nullable', 'string', 'max:255'];
        }
        foreach ($isKp ? ['full_file'] : ThesisFinalization::FILE_ITEMS as $item) {
            $rules[$item] = ['nullable', 'file', 'mimes:pdf', 'max:'.(ThesisFinalization::MAX_MB[$item] * 1024)];
        }

        $validated = $request->validate($rules);
        $aksi = $validated['aksi'] ?? 'draft';

        // Setelah program Selesai berkas terkunci: tidak ada penulisan (draf maupun
        // kirim) sampai program dibuka kembali lewat permintaan revisi. Melihat
        // halaman/berkas dan menyimpan nilai tetap seperti sebelumnya.
        if ($mahasiswaTa->isFinalFase()) {
            throw ValidationException::withMessages([
                'aksi' => 'Program sudah berstatus Selesai; berkas finalisasi tidak dapat disimpan atau dikirim lagi sampai program dibuka kembali untuk revisi.',
            ]);
        }

        // Formulir lama yang masih terbuka: jangan diam-diam membuang lembar pengesahan.
        if (! $isKp && ! in_array('pengesahan', $items, true) && $request->hasFile('pengesahan')) {
            throw ValidationException::withMessages([
                'cover' => 'Cover dan lembar pengesahan kini diunggah sebagai satu PDF. Muat ulang halaman, lalu unggah berkas gabungannya.',
            ]);
        }

        // Checklist siap dijilid wajib lengkap setiap kali mengirim (draf bebas).
        if ($aksi === 'kirim' && array_diff(
            array_keys(ThesisFinalization::PERNYATAAN),
            array_filter((array) ($validated['pernyataan'] ?? []), 'is_string')
        ) !== []) {
            throw ValidationException::withMessages([
                'pernyataan' => 'Centang semua pernyataan siap dijilid sebelum mengirim. Bila berkas belum final, gunakan Simpan draf.',
            ]);
        }

        $fileItems = array_values(array_filter($items, fn ($item) => in_array($item, ThesisFinalization::FILE_ITEMS, true)));
        $incoming = 0;
        foreach ($fileItems as $item) {
            if (! $request->hasFile($item)) {
                continue;
            }
            if (in_array($preview?->{$item.'_status'}, [ThesisFinalization::STATUS_SUBMITTED, ThesisFinalization::STATUS_APPROVED], true)) {
                continue;
            }
            $incoming += $request->file($item)->getSize();
        }

        $execute = function () use ($request, $user, $mahasiswaTa, $aksi) {
            $oldPaths = [];
            $newPaths = [];
            $result = ['finalization' => null, 'ta' => null, 'submitted' => []];

            try {
                DB::transaction(function () use ($request, $user, $mahasiswaTa, $aksi, &$oldPaths, &$newPaths, &$result) {
                    // Kunci F lalu TA, lalu baca ulang semuanya di dalam transaksi.
                    $taId = $mahasiswaTa->id;
                    $locked = ThesisFinalization::where('mahasiswa_ta_id', $taId)->lockForUpdate()->first();
                    if (! $locked) {
                        try {
                            $locked = ThesisFinalization::create(['mahasiswa_ta_id' => $taId]);
                        } catch (\Illuminate\Database\QueryException $e) {
                            $locked = ThesisFinalization::where('mahasiswa_ta_id', $taId)->lockForUpdate()->firstOrFail();
                        }
                    }
                    $taLocked = MahasiswaTa::whereKey($taId)->lockForUpdate()->firstOrFail();
                    $locked->setRelation('mahasiswaTa', $taLocked);

                    abort_unless($taLocked->isMember($user), 403);
                    abort_unless($taLocked->status_ta === MahasiswaTa::STATUS_AKTIF, 403, 'Program belum aktif.');

                    if ($taLocked->isFinalFase()) {
                        throw ValidationException::withMessages([
                            'aksi' => 'Program sudah berstatus Selesai; berkas finalisasi tidak dapat disimpan atau dikirim lagi sampai program dibuka kembali untuk revisi.',
                        ]);
                    }

                    $items = $locked->itemsFor($taLocked);
                    $editable = fn (string $item) => ! in_array(
                        $locked->{$item.'_status'},
                        [ThesisFinalization::STATUS_SUBMITTED, ThesisFinalization::STATUS_APPROVED],
                        true
                    );

                    $textItems = array_values(array_filter($items, fn ($item) => ! in_array($item, ThesisFinalization::FILE_ITEMS, true)));
                    $fileItems = array_values(array_filter($items, fn ($item) => in_array($item, ThesisFinalization::FILE_ITEMS, true)));

                    $textChanges = [];
                    foreach ($textItems as $item) {
                        if (! $editable($item) || ! $request->exists($item)) {
                            continue;
                        }
                        $value = $request->input($item);
                        if ($value === null) {
                            continue;
                        }
                        $value = (string) $value;
                        $current = (string) ($locked->{$item} ?? '');
                        if ($value !== $current) {
                            $textChanges[$item] = $value;
                        }
                    }

                    $fileChanges = [];
                    foreach ($fileItems as $item) {
                        if (! $editable($item) || ! $request->hasFile($item)) {
                            continue;
                        }
                        $fileChanges[$item] = $request->file($item);
                    }
                    $this->tolakBerkasSama($locked, $fileChanges);

                    $changedNow = array_fill_keys(array_keys($textChanges), true)
                        + array_fill_keys(array_keys($fileChanges), true);

                    $send = [];
                    if ($aksi === 'kirim') {
                        $send = array_values(array_filter($items, function ($item) use ($locked, $editable, $changedNow, $textChanges, $fileChanges) {
                            if (! $editable($item)) {
                                return false;
                            }
                            $status = $locked->{$item.'_status'} ?: ThesisFinalization::STATUS_DRAFT;
                            if (! in_array($status, [ThesisFinalization::STATUS_DRAFT, ThesisFinalization::STATUS_REJECTED], true)) {
                                return false;
                            }
                            $isFile = in_array($item, ThesisFinalization::FILE_ITEMS, true);
                            $filledNow = $isFile
                                ? (isset($fileChanges[$item]) || filled($locked->{$item.'_path'}))
                                : (array_key_exists($item, $textChanges) ? filled($textChanges[$item]) : filled($locked->{$item}));
                            if ($status === ThesisFinalization::STATUS_REJECTED) {
                                // Berkas ditolak hanya dikirim ulang bila sudah diperbaiki.
                                return isset($changedNow[$item]) && $filledNow;
                            }

                            return $filledNow;
                        }));
                        if ($send === []) {
                            throw ValidationException::withMessages(['aksi' => 'Belum ada berkas yang bisa dikirim.']);
                        }
                    }

                    $data = [];
                    foreach ($textChanges as $item => $value) {
                        $data[$item] = $value;
                        $data[$item.'_status'] = ThesisFinalization::STATUS_DRAFT;
                    }
                    foreach ($fileChanges as $item => $file) {
                        $oldPath = $locked->{$item.'_path'};
                        $path = $this->storePdf($file, $this->fileDir($item), $taLocked->id);
                        $newPaths[] = $path;
                        $data[$item.'_path'] = $path;
                        $data[$item.'_original_name'] = $this->safeOriginalName($file->getClientOriginalName(), $locked->itemLabel($item));
                        $data[$item.'_status'] = ThesisFinalization::STATUS_DRAFT;
                        if (filled($oldPath) && $oldPath !== $path) {
                            $oldPaths[] = $oldPath;
                        }
                        // PDF gabungan menggantikan lembar pengesahan terpisah dari data lama.
                        if ($item === 'cover' && $locked->hasLegacyPengesahan()) {
                            $oldPaths[] = $locked->pengesahan_path;
                            $data['pengesahan_path'] = null;
                            $data['pengesahan_original_name'] = null;
                        }
                    }

                    if ($send !== []) {
                        $now = now();
                        $data['siap_jilid_at'] = $now;
                        foreach ($send as $item) {
                            $data[$item.'_status'] = ThesisFinalization::STATUS_SUBMITTED;
                            $data[$item.'_submitted_at'] = $now;
                            $data[$item.'_auto_reminded_at'] = null;
                            $data[$item.'_approved_by_id'] = null;
                        }
                    }

                    if ($data !== []) {
                        $locked->update($data);
                    }

                    if ($send !== []) {
                        $reviewerIds = $locked->reviewers()->pluck('id')->map(fn ($id) => (int) $id)->all();
                        foreach ($send as $item) {
                            $query = FinalizationApproval::where('finalization_id', $locked->id)->where('item', $item);
                            if ($reviewerIds === []) {
                                $query->delete();
                            } else {
                                $query->whereNotIn('pembimbing_id', $reviewerIds)->delete();
                            }
                            foreach ($reviewerIds as $rid) {
                                FinalizationApproval::updateOrCreate(
                                    [
                                        'finalization_id' => $locked->id,
                                        'item' => $item,
                                        'pembimbing_id' => $rid,
                                    ],
                                    ['status' => 'pending', 'alasan' => null]
                                );
                            }
                        }
                    }

                    $result = ['finalization' => $locked, 'ta' => $taLocked, 'submitted' => $send];
                });
            } catch (\Throwable $e) {
                // Transaksi gagal: jangan tinggalkan berkas baru yatim; berkas lama utuh.
                foreach ($newPaths as $path) {
                    try {
                        Storage::disk('local')->delete($path);
                    } catch (\Throwable $ignored) {
                        // best effort
                    }
                }
                throw $e;
            }

            // Hapus berkas lama hanya sesudah commit berhasil.
            foreach ($oldPaths as $oldPath) {
                Storage::disk('local')->delete($oldPath);
            }

            return $result;
        };

        // Cek kuota target pembebanan (dosen pembimbing saat aktif, mahasiswa 100 MB saat pending).
        $dosen = $mahasiswaTa->storageChargeTarget();
        if ($dosen) {
            $result = app(StorageUsageService::class)->withUploadLock($dosen, $incoming, $execute);
        } else {
            $result = $execute();
        }

        if ($aksi === 'kirim') {
            $finalization = $result['finalization'];
            $ta = $result['ta'];
            $toSubmit = $result['submitted'];
            if ($finalization && $ta && $toSubmit !== []) {
                $ta->loadMissing(['mahasiswa', 'pembimbing1', 'pembimbing2', 'penguji1', 'penguji2']);
                $finalization->setRelation('mahasiswaTa', $ta);
                foreach ($finalization->reviewers() as $reviewer) {
                    $this->bestEffort(fn () => $reviewer->notify(new FinalizationReviewRequested($finalization, $toSubmit)));
                }
            }

            return back()->with('success', 'Finalisasi dikirim untuk persetujuan dosen.');
        }

        return back()->with('success', 'Draf finalisasi disimpan.');
    }

    /** Mahasiswa menarik satu berkas yang belum diputuskan dosen agar bisa diperbaiki. */
    public function withdrawItem(Request $request, ThesisFinalization $finalization, string $item): RedirectResponse
    {
        $user = $request->user();
        abort_unless($finalization->mahasiswaTa?->isMember($user), 403);
        $this->validateItem($finalization, $item);

        $locked = DB::transaction(function () use ($user, $finalization, $item) {
            $locked = ThesisFinalization::whereKey($finalization->id)->lockForUpdate()->firstOrFail();
            $ta = MahasiswaTa::whereKey($locked->mahasiswa_ta_id)->lockForUpdate()->firstOrFail();
            $locked->setRelation('mahasiswaTa', $ta);
            abort_unless($ta->isMember($user), 403);
            abort_unless($ta->status_ta === MahasiswaTa::STATUS_AKTIF, 403, 'Program belum aktif.');

            if ($ta->isFinalFase() || $locked->{$item.'_status'} !== ThesisFinalization::STATUS_SUBMITTED) {
                throw ValidationException::withMessages([
                    'aksi' => $locked->itemLabel($item).' tidak bisa ditarik karena sudah diputuskan dosen atau sudah ditarik sebelumnya.',
                ]);
            }

            $locked->approvals()->where('item', $item)->delete();
            $locked->fill([
                $item.'_status' => ThesisFinalization::STATUS_DRAFT,
                $item.'_submitted_at' => null,
                $item.'_auto_reminded_at' => null,
            ]);
            // Pernyataan siap dijilid gugur bila tidak ada lagi kiriman yang diwakilinya.
            if (collect($locked->items())->every(fn ($i) => ! in_array(
                $locked->{$i.'_status'},
                [ThesisFinalization::STATUS_SUBMITTED, ThesisFinalization::STATUS_APPROVED],
                true
            ))) {
                $locked->siap_jilid_at = null;
            }
            $locked->save();

            return $locked;
        });

        $label = $locked->itemLabel($item);
        $message = "{$user->name} menarik kembali {$label} untuk diperbaiki; belum perlu diperiksa sampai dikirim ulang.";
        foreach ($locked->reviewers() as $reviewer) {
            $this->bestEffort(fn () => $reviewer->notify(new ActivityNotification(
                $message,
                route('finalization.review').'#finalisasi-'.$locked->id,
                'Berkas finalisasi ditarik mahasiswa',
                ['database']
            )));
        }

        return redirect()->to(route('finalization.index', $locked->mahasiswa_ta_id).'#finalisasi-item-'.$item)
            ->with('success', $label.' ditarik. Perbaiki, lalu kirim lagi untuk disetujui.');
    }

    /**
     * Berkas PDF finalisasi (hanya untuk anggota program, pembimbing, penguji, admin).
     */
    public function file(Request $request, ThesisFinalization $finalization, string $item): StreamedResponse
    {
        if (! ($item === 'pengesahan' && $finalization->hasLegacyPengesahan())) {
            $this->validateItem($finalization, $item);
        }
        abort_unless(in_array($item, ThesisFinalization::FILE_ITEMS, true), 404, "Item '{$item}' bukan berkas.");

        $user = $request->user();
        $ta = $finalization->mahasiswaTa;
        $isMember = $ta && $ta->isMember($user);
        $isAdmin = $ta && $user->isAdmin()
            && ($user->isSystemAdmin() || $user->institution_id === null || $ta->institution_id === $user->institution_id);
        $isReviewer = $ta && $user->isDosen() && ($ta->isPembimbing($user) || $ta->isPenguji($user));
        abort_unless($isMember || $isReviewer || $isAdmin, 403);

        if ($finalization->isDraftHiddenFor($user, $item)) {
            abort(403, 'Berkas ini belum dikirim mahasiswa.');
        }

        $path = $finalization->{$item.'_path'};
        abort_unless(filled($path) && Storage::disk('local')->exists($path), 404, 'Berkas tidak ditemukan.');

        $name = $this->safeOriginalName($finalization->{$item.'_original_name'}, $finalization->itemLabel($item));

        return Storage::disk('local')->response($path, $name);
    }

    public function review(Request $request): View
    {
        $user = $request->user();
        $finalizations = ThesisFinalization::query()
            ->whereHas('mahasiswaTa', function ($q) use ($user) {
                $q->where('status_ta', MahasiswaTa::STATUS_AKTIF)
                    ->where(function ($w) use ($user) {
                        $w->where('pembimbing_1_id', $user->id)
                            ->orWhere('pembimbing_2_id', $user->id)
                            ->orWhere('penguji_1_id', $user->id)
                            ->orWhere('penguji_2_id', $user->id);
                    });
            })
            ->with([
                'approvals.pembimbing',
                'decisions.user',
                'mahasiswaTa.mahasiswa',
                'mahasiswaTa.selesaiOleh',
                'mahasiswaTa.pembimbing1',
                'mahasiswaTa.pembimbing2',
                'mahasiswaTa.penguji1',
                'mahasiswaTa.penguji2',
            ])
            ->get()
            ->sortBy(function (ThesisFinalization $f) use ($user) {
                $awaiting = $f->itemsAwaiting($user);

                return [empty($awaiting) ? 1 : 0, $f->updated_at?->getTimestamp() ?? 0];
            })
            ->values();

        return view('finalization.review', compact('finalizations', 'user'));
    }

    public function approveItem(Request $request, ThesisFinalization $finalization, string $item): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeReviewer($user, $finalization);
        $this->validateItem($finalization, $item);

        $becameApproved = false;
        $allApproved = false;

        DB::transaction(function () use ($request, $finalization, $item, &$becameApproved, &$allApproved) {
            $user = $request->user();
            $locked = ThesisFinalization::whereKey($finalization->id)->lockForUpdate()->firstOrFail();
            $ta = MahasiswaTa::whereKey($locked->mahasiswa_ta_id)->lockForUpdate()->first();
            $locked->setRelation('mahasiswaTa', $ta);
            $this->authorizeReviewer($user, $locked, $ta);
            $this->ensureSubmitted($locked, $item);
            $this->ensureVersi($request, $locked, $item);

            if ($locked->approvals()
                ->where('item', $item)
                ->where('pembimbing_id', $user->id)
                ->whereIn('status', [ThesisFinalization::STATUS_APPROVED, ThesisFinalization::STATUS_REJECTED])
                ->exists()) {
                throw ValidationException::withMessages([
                    'item' => $finalization->itemLabel($item).' sudah Anda putuskan.',
                ]);
            }

            FinalizationApproval::where('finalization_id', $locked->id)
                ->where('item', $item)
                ->where('pembimbing_id', '!=', $user->id)
                ->delete();
            $this->getApproval($locked, $item, $user->id)->update(['status' => 'approved', 'alasan' => null]);

            $now = now();
            $data = [
                $item.'_status' => ThesisFinalization::STATUS_APPROVED,
                $item.'_approved_by_id' => $user->id,
            ];
            if (! $locked->{$item.'_first_approved_at'}) {
                $data[$item.'_first_approved_at'] = $now;
            }
            $locked->update($data);

            FinalizationDecision::create([
                'finalization_id' => $locked->id,
                'item' => $item,
                'user_id' => $user->id,
                'pelaku_nama' => $user->name,
                'action' => FinalizationDecision::ACTION_APPROVED,
                'alasan' => null,
            ]);

            $this->maybeUnlockMilestone($locked, $user);
            $becameApproved = true;
            $allApproved = $locked->allItemsApproved();
        });

        if ($becameApproved && ! $allApproved) {
            $ta = $finalization->mahasiswaTa;
            if ($ta) {
                $label = $finalization->itemLabel($item);
                $this->notifyStudents(
                    $ta,
                    "{$label} disetujui {$request->user()->name}.",
                    route('finalization.index', $ta),
                    'Berkas finalisasi disetujui',
                    ['database']
                );
            }
        }

        return back()->with('success', $finalization->itemLabel($item).' disetujui.');
    }

    public function approveAll(Request $request, ThesisFinalization $finalization): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeReviewer($user, $finalization);

        $newlyApproved = [];
        $allApproved = false;

        DB::transaction(function () use ($request, $finalization, $user, &$newlyApproved, &$allApproved) {
            $locked = ThesisFinalization::whereKey($finalization->id)->lockForUpdate()->firstOrFail();
            $ta = MahasiswaTa::whereKey($locked->mahasiswa_ta_id)->lockForUpdate()->first();
            $locked->setRelation('mahasiswaTa', $ta);
            $this->authorizeReviewer($user, $locked, $ta);
            $locked->load('approvals');
            $awaiting = $locked->itemsAwaiting($user);
            foreach ($awaiting as $item) {
                $this->ensureVersi($request, $locked, $item);
            }

            $now = now();
            foreach ($awaiting as $item) {
                if ($locked->{$item.'_status'} !== ThesisFinalization::STATUS_SUBMITTED) {
                    continue;
                }
                FinalizationApproval::where('finalization_id', $locked->id)
                    ->where('item', $item)
                    ->where('pembimbing_id', '!=', $user->id)
                    ->delete();
                $this->getApproval($locked, $item, $user->id)->update(['status' => 'approved', 'alasan' => null]);

                $data = [
                    $item.'_status' => ThesisFinalization::STATUS_APPROVED,
                    $item.'_approved_by_id' => $user->id,
                ];
                if (! $locked->{$item.'_first_approved_at'}) {
                    $data[$item.'_first_approved_at'] = $now;
                }
                $locked->update($data);

                FinalizationDecision::create([
                    'finalization_id' => $locked->id,
                    'item' => $item,
                    'user_id' => $user->id,
                    'pelaku_nama' => $user->name,
                    'action' => FinalizationDecision::ACTION_APPROVED,
                    'alasan' => null,
                ]);
                $newlyApproved[] = $item;
            }

            if ($newlyApproved !== []) {
                $this->maybeUnlockMilestone($locked, $user);
            }

            $allApproved = $locked->allItemsApproved();
        });

        if (! $allApproved && $newlyApproved !== []) {
            $ta = $finalization->mahasiswaTa;
            if ($ta) {
                foreach ($newlyApproved as $item) {
                    $label = $finalization->itemLabel($item);
                    $this->notifyStudents(
                        $ta,
                        "{$label} disetujui {$user->name}.",
                        route('finalization.index', $ta),
                        'Berkas finalisasi disetujui',
                        ['database']
                    );
                }
            }
        }

        $total = count($newlyApproved);

        return back()->with('success', $total > 0
            ? "{$total} berkas disetujui."
            : 'Tidak ada berkas yang menunggu persetujuan Anda.');
    }

    public function rejectItem(Request $request, ThesisFinalization $finalization, string $item): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeReviewer($user, $finalization);
        $this->validateItem($finalization, $item);

        $this->trimReasonInput($request);
        // Alasan penolakan wajib diisi (5–1000 karakter, tanpa spasi kosong saja).
        $validated = $request->validate([
            'alasan' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $user, $finalization, $item, $validated) {
            $locked = ThesisFinalization::whereKey($finalization->id)->lockForUpdate()->firstOrFail();
            $ta = MahasiswaTa::whereKey($locked->mahasiswa_ta_id)->lockForUpdate()->first();
            $locked->setRelation('mahasiswaTa', $ta);
            $this->authorizeReviewer($user, $locked, $ta);
            $this->ensureSubmitted($locked, $item);
            $this->ensureVersi($request, $locked, $item);

            // Satu keputusan per versi: hanya penolak yang tercatat sebagai keputusan
            // berjalan; riwayat permanen disimpan di finalization_decisions.
            FinalizationApproval::where('finalization_id', $locked->id)
                ->where('item', $item)
                ->delete();
            FinalizationApproval::create([
                'finalization_id' => $locked->id,
                'item' => $item,
                'pembimbing_id' => $user->id,
                'status' => ThesisFinalization::STATUS_REJECTED,
                'alasan' => $validated['alasan'],
            ]);
            $locked->update([
                $item.'_status' => ThesisFinalization::STATUS_REJECTED,
                $item.'_approved_by_id' => null,
            ]);

            FinalizationDecision::create([
                'finalization_id' => $locked->id,
                'item' => $item,
                'user_id' => $user->id,
                'pelaku_nama' => $user->name,
                'action' => FinalizationDecision::ACTION_REJECTED,
                'alasan' => $validated['alasan'],
                'berkas_sha256' => $locked->fileHash($item),
            ]);
        });

        $ta = $finalization->mahasiswaTa;
        if ($ta) {
            $label = $finalization->itemLabel($item);
            $this->notifyStudents(
                $ta,
                "{$user->name} meminta perbaikan {$label}: {$validated['alasan']}",
                route('finalization.index', $ta),
                'Berkas finalisasi perlu diperbaiki'
            );
        }

        return back()->with('success', 'Permintaan perbaikan '.$finalization->itemLabel($item).' dikirim.');
    }

    /**
     * Pemberi persetujuan menarik persetujuannya sendiri. Berkas kembali menunggu
     * keputusan semua dosen terkait; mahasiswa tidak perlu mengirim ulang. Bila
     * program sudah Selesai, status itu ikut dibatalkan dalam transaksi yang sama.
     */
    public function withdrawApproval(Request $request, ThesisFinalization $finalization, string $item): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeReviewer($user, $finalization);
        $this->validateItem($finalization, $item);

        [$locked, $ta, $reopened] = DB::transaction(function () use ($user, $finalization, $item) {
            $locked = ThesisFinalization::whereKey($finalization->id)->lockForUpdate()->firstOrFail();
            $ta = MahasiswaTa::whereKey($locked->mahasiswa_ta_id)->lockForUpdate()->firstOrFail();
            $locked->setRelation('mahasiswaTa', $ta);
            $this->authorizeReviewer($user, $locked, $ta);

            if (! $locked->canWithdrawApproval($user, $item)) {
                $label = $locked->itemLabel($item);
                throw ValidationException::withMessages([
                    'item' => $locked->{$item.'_status'} === ThesisFinalization::STATUS_APPROVED
                        ? "Persetujuan {$label} hanya dapat ditarik oleh dosen yang memberikannya."
                        : "{$label} sudah tidak berstatus Disetujui, jadi tidak ada persetujuan yang ditarik.",
                ]);
            }

            $locked->approvals()->where('item', $item)->delete();
            foreach ($locked->reviewers() as $reviewer) {
                $this->getApproval($locked, $item, (int) $reviewer->id);
            }
            $locked->update([
                $item.'_status' => ThesisFinalization::STATUS_SUBMITTED,
                $item.'_approved_by_id' => null,
                // Kiriman lama: jangan langsung memicu pengingat otomatis H+3.
                $item.'_auto_reminded_at' => now(),
            ]);

            FinalizationDecision::create([
                'finalization_id' => $locked->id,
                'item' => $item,
                'user_id' => $user->id,
                'pelaku_nama' => $user->name,
                'action' => FinalizationDecision::ACTION_APPROVAL_WITHDRAWN,
                'alasan' => null,
            ]);

            $reopened = $ta->isFinalFase()
                && app(TaCompletionService::class)->revert($ta, $user, 'Persetujuan '.$locked->itemLabel($item).' ditarik.', false);
            if ($reopened) {
                $ta->update(['revisi_dibuka_at' => now()]);
            }

            return [$locked, $ta, $reopened];
        });

        $label = $locked->itemLabel($item);
        $message = "{$user->name} menarik persetujuan {$label}. Berkas kembali menunggu keputusan dosen; Anda belum perlu mengirim ulang.";
        if ($reopened) {
            $message .= ' Status Selesai ikut dibatalkan; program kembali ke tahap '.$ta->faseLabel().'.';
        }
        $this->notifyStudents(
            $ta,
            $message,
            route('finalization.index', $ta),
            'Persetujuan berkas finalisasi ditarik',
            $reopened ? ['database', 'mail'] : ['database']
        );

        return back()->with('success', "Persetujuan {$label} ditarik. Berkas kembali menunggu keputusan.");
    }

    public function unlockItem(Request $request, ThesisFinalization $finalization, string $item): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeReviewer($user, $finalization);
        $this->validateItem($finalization, $item);
        $label = $finalization->itemLabel($item);

        $this->trimReasonInput($request);
        $validated = $request->validate([
            'alasan' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $taProgram = null;
        $reopened = false;

        DB::transaction(function () use ($user, $finalization, $item, $label, $validated, &$taProgram, &$reopened) {
            $locked = ThesisFinalization::whereKey($finalization->id)->lockForUpdate()->firstOrFail();
            $ta = MahasiswaTa::whereKey($locked->mahasiswa_ta_id)->lockForUpdate()->first();
            abort_unless($ta && $ta->status_ta === MahasiswaTa::STATUS_AKTIF, 403, 'Program tidak aktif.');
            $locked->setRelation('mahasiswaTa', $ta);
            $this->authorizeReviewer($user, $locked, $ta);

            if (! $locked->canReopen($user, $item)) {
                $reason = 'Permintaan revisi '.$label.' tidak diizinkan.';
                if ($locked->{$item.'_status'} !== ThesisFinalization::STATUS_APPROVED) {
                    $reason = $label.' belum disetujui, jadi tidak bisa diminta revisi.';
                } elseif (! $locked->{$item.'_first_approved_at'}) {
                    $reason = 'Tanggal persetujuan pertama '.mb_strtolower($label).' tidak tersedia; permintaan revisi tidak dibuka.';
                } elseif ((int) ($locked->{$item.'_approved_by_id'} ?? 0) === (int) $user->id) {
                    $reason = 'Anda pemberi persetujuan '.mb_strtolower($label).'; dosen lain yang dapat meminta revisi.';
                } else {
                    $reason = 'Jendela permintaan revisi '.mb_strtolower($label).' sudah ditutup.';
                }
                throw ValidationException::withMessages(['item' => $reason]);
            }

            FinalizationApproval::where('finalization_id', $locked->id)
                ->where('item', $item)
                ->delete();
            FinalizationApproval::create([
                'finalization_id' => $locked->id,
                'item' => $item,
                'pembimbing_id' => $user->id,
                'status' => ThesisFinalization::STATUS_REJECTED,
                'alasan' => $validated['alasan'],
            ]);
            $locked->update([
                $item.'_status' => ThesisFinalization::STATUS_REJECTED,
                $item.'_approved_by_id' => null,
            ]);

            FinalizationDecision::create([
                'finalization_id' => $locked->id,
                'item' => $item,
                'user_id' => $user->id,
                'pelaku_nama' => $user->name,
                'action' => FinalizationDecision::ACTION_REVISION_REQUESTED,
                'alasan' => $validated['alasan'],
                'berkas_sha256' => $locked->fileHash($item),
            ]);

            // Bila program sudah ditutup (otomatis maupun manual), buka kembali fase
            // dalam transaksi yang sama lewat service (audit log tetap tercatat,
            // notifikasi internal ditekan agar hanya ada satu notifikasi mahasiswa).
            if ($ta->isFinalFase()) {
                $reopened = app(TaCompletionService::class)->revert($ta, $user, $validated['alasan'], false);
                if ($reopened) {
                    // Penanda eksplisit buka-kembali dari fase akhir; dibersihkan saat Selesai lagi.
                    $ta->update(['revisi_dibuka_at' => now()]);
                }
                $taProgram = $ta;
            } else {
                $taProgram = $ta;
            }
        });

        if ($taProgram) {
            $taProgram->loadMissing(['mahasiswa', 'members']);
            $message = "{$user->name} meminta revisi {$label} finalisasi: {$validated['alasan']}";
            if ($reopened) {
                $message .= ' Status Selesai ikut dibatalkan; program kembali ke tahap '.$taProgram->faseLabel().'.';
            }
            $this->notifyStudents(
                $taProgram,
                $message,
                route('finalization.index', $taProgram),
                'Permintaan revisi berkas finalisasi',
                ['database', 'mail']
            );
        }

        return back()->with('success', $label.' dibuka untuk diperbaiki.');
    }

    private function validateItem(ThesisFinalization $finalization, string $item): void
    {
        abort_unless(in_array($item, $finalization->items(), true), 404, "Item '{$item}' tidak dikenal.");
    }

    private function trimReasonInput(Request $request): void
    {
        $raw = $request->input('alasan');
        if (is_string($raw)) {
            $request->merge(['alasan' => trim($raw)]);
        }
    }

    /** Nama berkas asli yang aman untuk Content-Disposition (tanpa garis miring/karakter kontrol). */
    private function safeOriginalName(?string $name, string $label): string
    {
        $name = basename(str_replace('\\', '/', (string) $name));
        $name = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $name), " .");
        if ($name === '' || ! str_contains($name, '.')) {
            return \Illuminate\Support\Str::slug($label, '_').'.pdf';
        }

        return $name;
    }

    public function inputNilai(Request $request, ThesisFinalization $finalization): RedirectResponse
    {
        $this->authorizePembimbing($request->user(), $finalization);
        $validated = $request->validate(['nilai' => ['required', 'numeric', 'min:0', 'max:100']]);
        $finalization->update(['nilai' => $validated['nilai']]);
        return back()->with('success', 'Nilai berhasil disimpan.');
    }

    private function authorizeReviewer(User $user, ThesisFinalization $finalization, ?MahasiswaTa $ta = null): void
    {
        $ta ??= $finalization->mahasiswaTa()->first() ?? $finalization->mahasiswaTa;
        $ids = $ta ? array_map('intval', array_filter([
            $ta->pembimbing_1_id,
            $ta->pembimbing_2_id,
            $ta->penguji_1_id,
            $ta->penguji_2_id,
        ])) : [];
        abort_unless(
            $ta
                && $user->isDosen()
                && $ta->status_ta === MahasiswaTa::STATUS_AKTIF
                && in_array((int) $user->id, $ids, true),
            403,
            'Hanya dosen terkait program aktif yang dapat memutuskan finalisasi.'
        );
    }

    private function authorizePembimbing($user, ThesisFinalization $finalization): void
    {
        $ta = $finalization->mahasiswaTa()->first() ?? $finalization->mahasiswaTa;
        $ids = $ta ? array_map('intval', array_filter([$ta->pembimbing_1_id, $ta->pembimbing_2_id])) : [];
        abort_unless(
            $ta
                && $user instanceof User
                && $user->isDosen()
                && $ta->status_ta === MahasiswaTa::STATUS_AKTIF
                && in_array((int) $user->id, $ids, true),
            403,
            'Hanya pembimbing program aktif yang dapat mengisi nilai.'
        );
    }

    private function getApproval(ThesisFinalization $finalization, string $item, int $pid): FinalizationApproval
    {
        return FinalizationApproval::firstOrCreate(
            ['finalization_id' => $finalization->id, 'item' => $item, 'pembimbing_id' => $pid],
            ['status' => 'pending']
        );
    }

    private function storePdf($file, string $dir, int $taId): string
    {
        return $file->storeAs('finalization/'.$taId.'/'.$dir, \Illuminate\Support\Str::uuid().'.pdf', 'local');
    }

    private function fileDir(string $item): string
    {
        return match ($item) {
            'cover' => 'cover',
            'pengesahan' => 'pengesahan',
            'full_file' => 'full',
            default => $item,
        };
    }

    /**
     * Kirim notifikasi ke pemilik program dan seluruh anggotanya.
     *
     * @param  array<int, string>  $channels
     */
    private function notifyStudents(MahasiswaTa $ta, string $message, string $url, string $subject, array $channels = ['database', 'mail']): void
    {
        $ta->loadMissing(['mahasiswa', 'members']);
        $students = collect([$ta->mahasiswa])->merge($ta->members)->filter()->unique('id');
        foreach ($students as $student) {
            $this->bestEffort(fn () => $student->notify(new ActivityNotification($message, $url, $subject, $channels)));
        }
    }

    private function maybeUnlockMilestone(ThesisFinalization $finalization, ?\App\Models\User $approver = null): void
    {
        if ($finalization->allItemsApproved()) {
            $ta = $finalization->mahasiswaTa;
            // Fase akhir terbuka otomatis dari fase sebelum akhir (TA: sidang, KP: seminar_kp),
            // atau dari tahap penyelesaian mana pun (bahan sidang dikirim lebih awal).
            $completion = app(TaCompletionService::class);
            if ($ta && $completion->canAutoComplete($ta)) {
                $completion->markSelesai($ta, $approver, MahasiswaTa::SELESAI_FINALISASI);
            }
        }
    }

    /**
     * Tolak unggahan yang isinya sama persis dengan versi yang pernah ditolak,
     * meskipun nama berkasnya berbeda.
     *
     * @param  array<string, \Illuminate\Http\UploadedFile>  $files
     */
    private function tolakBerkasSama(ThesisFinalization $finalization, array $files): void
    {
        $errors = [];
        foreach ($files as $item => $file) {
            $hash = ThesisFinalization::hashFile((string) $file->getRealPath());
            if ($hash === null) {
                continue;
            }
            $sama = $finalization->decisions()->where('item', $item)->where('berkas_sha256', $hash)->exists()
                // Penolakan sebelum sidik jari dicatat: bandingkan dengan berkas yang masih tersimpan.
                || ($finalization->{$item.'_status'} === ThesisFinalization::STATUS_REJECTED
                    && $finalization->fileHash($item) === $hash);
            if ($sama) {
                $errors[$item] = $finalization->itemLabel($item).': isi berkas ini sama persis dengan versi yang sudah diminta diperbaiki dosen, walaupun namanya mungkin berbeda. Buka berkasnya, pastikan versi terbaru, lalu unggah lagi.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Halaman dosen yang sudah usang tidak boleh memutuskan versi yang belum dilihat. */
    private function ensureVersi(Request $request, ThesisFinalization $finalization, string $item): void
    {
        $versi = $request->input('versi');
        if (is_array($versi) && (string) ($versi[$item] ?? '') !== $finalization->versiKiriman($item)) {
            throw ValidationException::withMessages([
                'item' => $finalization->itemLabel($item).' sudah diganti mahasiswa sejak halaman ini dibuka. Periksa versi terbarunya, lalu putuskan lagi.',
            ]);
        }
    }

    /** Persetujuan/penolakan hanya untuk item yang sudah dikirim mahasiswa. */
    private function ensureSubmitted(ThesisFinalization $finalization, string $item): void
    {
        if ($finalization->mahasiswaTa?->isFinalFase()) {
            throw ValidationException::withMessages([
                'item' => 'Program sudah berstatus Selesai; berkas finalisasi tidak dapat diputuskan lagi.',
            ]);
        }
        if ($finalization->{$item.'_status'} !== ThesisFinalization::STATUS_SUBMITTED) {
            throw ValidationException::withMessages([
                'item' => $finalization->itemLabel($item).' belum dikirim mahasiswa atau sudah diputuskan.',
            ]);
        }
    }
}
