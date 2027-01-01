<?php

namespace App\Services;

use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\PdfComment;
use App\Models\SeminarAnnotation;
use App\Models\SeminarAnnotationFile;
use App\Models\SeminarSubmission;
use App\Models\User;
use App\Services\Logbook\ReviewDecisionService;
use App\Services\Logbook\ReviewRoundService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Anotasi pribadi dosen pada materi seminar dan jembatannya ke sistem revisi.
 */
class SeminarAnnotationService
{
    public function __construct(
        private StorageUsageService $storage,
        private ReviewDecisionService $decisions,
        private ReviewRoundService $rounds,
    ) {}

    /**
     * Hanya pembimbing/penguji program yang sudah punya akses. Admin tidak:
     * catatan ini milik pribadi dosen.
     */
    public function canAnnotate(User $user, SeminarSubmission $submission): bool
    {
        $ta = $submission->mahasiswaTa;

        return $ta !== null
            && $user->isDosen()
            && ($ta->isPembimbing($user) || $ta->isPenguji($user))
            && $ta->dosenHasGrantedAccess();
    }

    public function hasPdfMateri(SeminarSubmission $submission): bool
    {
        return filled($submission->materi_path)
            && $submission->isMateriPdf()
            && Storage::disk('local')->exists($submission->materi_path);
    }

    /** Salinan versi materi yang berlaku saat ini (dibuat bila belum ada). */
    public function currentSnapshot(SeminarSubmission $submission): ?SeminarAnnotationFile
    {
        if (! $this->hasPdfMateri($submission)) {
            return null;
        }

        $disk = Storage::disk('local');
        $hash = hash_file('sha256', $disk->path($submission->materi_path));
        $path = 'seminar-annotations/'.$submission->mahasiswa_ta_id.'/'.$submission->id.'/'.$hash.'.pdf';

        if (! $disk->exists($path)) {
            $disk->copy($submission->materi_path, $path);
        }

        $file = SeminarAnnotationFile::createOrFirst(
            ['seminar_submission_id' => $submission->id, 'sha256' => $hash],
            [
                'path' => $path,
                'original_name' => $submission->materi_original_name,
                'size' => $disk->size($path),
            ],
        );

        $this->pruneUnusedSnapshots($submission, $file);

        return $file;
    }

    /**
     * Versi lama tanpa catatan dibuang agar tidak memakan kuota. Jeda sehari
     * supaya tab dosen lain yang masih terbuka pada versi itu tetap bisa
     * menyimpan.
     */
    private function pruneUnusedSnapshots(SeminarSubmission $submission, SeminarAnnotationFile $current): void
    {
        SeminarAnnotationFile::where('seminar_submission_id', $submission->id)
            ->whereKeyNot($current->id)
            ->whereDoesntHave('annotations')
            ->where('created_at', '<', now()->subDay())
            ->get()
            ->each(function (SeminarAnnotationFile $file) {
                Storage::disk('local')->delete($file->path);
                $file->delete();
            });
    }

    /** Versi lama yang berisi catatan milik dosen ini, terbaru dulu. */
    public function olderVersionsFor(User $user, SeminarSubmission $submission, ?SeminarAnnotationFile $current): Collection
    {
        return SeminarAnnotationFile::where('seminar_submission_id', $submission->id)
            ->when($current, fn ($q) => $q->whereKeyNot($current->id))
            ->whereHas('annotations', fn ($q) => $q->where('user_id', $user->id))
            ->withCount(['annotations as own_notes_count' => fn ($q) => $q->where('user_id', $user->id)])
            ->latest('id')
            ->get();
    }

    /** @return Collection<int,SeminarAnnotation> */
    public function notesFor(User $user, SeminarAnnotationFile $file): Collection
    {
        return SeminarAnnotation::where('seminar_annotation_file_id', $file->id)
            ->where('user_id', $user->id)
            ->orderBy('page_number')
            ->orderBy('pos_y')
            ->orderBy('pos_x')
            ->orderBy('id')
            ->get();
    }

    public function createNote(User $user, SeminarAnnotationFile $file, array $payload, string $comment): SeminarAnnotation
    {
        $geometry = (new PdfComment(['payload' => $payload]))->geometryFromPayload();
        $valid = $geometry !== null
            && $geometry['page'] >= 1
            && collect([$geometry['x1'], $geometry['y1'], $geometry['x2'], $geometry['y2']])
                ->every(fn (float $v) => $v >= 0 && $v <= 1);
        if (! $valid) {
            throw ValidationException::withMessages(['payload' => 'Lokasi catatan pada halaman tidak terbaca.']);
        }

        return SeminarAnnotation::create([
            'seminar_annotation_file_id' => $file->id,
            'seminar_submission_id' => $file->seminar_submission_id,
            'user_id' => $user->id,
            'page_number' => $geometry['page'],
            'pos_x' => $geometry['x1'],
            'pos_y' => $geometry['y1'],
            'x2' => $geometry['x2'],
            'y2' => $geometry['y2'],
            'comment' => $comment,
            'payload' => $this->withText($payload, $comment),
        ]);
    }

    public function updateNote(SeminarAnnotation $note, string $comment): SeminarAnnotation
    {
        $this->assertNotSent($note);
        $note->update([
            'comment' => $comment,
            'payload' => $this->withText((array) $note->payload, $comment),
        ]);

        return $note;
    }

    public function deleteNote(SeminarAnnotation $note): void
    {
        $this->assertNotSent($note);
        $note->delete();
    }

    private function assertNotSent(SeminarAnnotation $note): void
    {
        if ($note->isSent()) {
            throw ValidationException::withMessages(['comment' => 'Catatan yang sudah dikirim tidak dapat diubah atau dihapus.']);
        }
    }

    private function withText(array $payload, string $comment): array
    {
        $body = is_array($payload['body'][0] ?? null) ? $payload['body'][0] : ['type' => 'TextualBody', 'purpose' => 'commenting'];
        $body['value'] = $comment;
        $payload['body'] = [$body];

        return $payload;
    }

    /**
     * Jawaban mahasiswa atas revisi seminar dari dosen ini yang masih menunggu
     * review. Selama ada, catatan baru diberikan lewat review jawaban itu.
     */
    public function answerAwaitingReview(User $dosen, SeminarSubmission $submission): ?LogbookEntry
    {
        return LogbookEntry::where('seminar_submission_id', $submission->id)
            ->where('dosen_id', $dosen->id)
            ->whereNotNull('parent_entry_id')
            ->where('status', LogbookEntry::STATUS_SUBMITTED)
            ->excludeUnsentDrafts()
            ->latest('id')
            ->first();
    }

    /**
     * Terbitkan catatan terpilih sebagai satu permintaan revisi. Entri revisi
     * dibuat lalu diputuskan lewat jalur review yang sudah ada, sehingga
     * mahasiswa menjawabnya di halaman Revisi seperti biasa.
     *
     * @param  array<int,int>  $noteIds
     */
    public function sendForRevision(
        User $dosen,
        SeminarSubmission $submission,
        SeminarAnnotationFile $file,
        array $noteIds,
        string $message = '',
    ): LogbookEntry {
        $disk = Storage::disk('local');
        $noteIds = array_values(array_unique(array_map('intval', $noteIds)));
        $copied = null;

        try {
            return DB::transaction(function () use ($dosen, $submission, $file, $noteIds, $message, $disk, &$copied) {
                $ta = MahasiswaTa::whereKey($submission->mahasiswa_ta_id)->lockForUpdate()->firstOrFail();

                if ($answer = $this->answerAwaitingReview($dosen, $submission)) {
                    throw ValidationException::withMessages([
                        'note_ids' => 'Jawaban mahasiswa (entri #'.$answer->id.') sedang menunggu review Anda. Sampaikan catatan tambahan di sana.',
                    ]);
                }

                $notes = SeminarAnnotation::where('seminar_annotation_file_id', $file->id)
                    ->where('user_id', $dosen->id)
                    ->whereNull('sent_at')
                    ->whereIn('id', $noteIds)
                    ->orderBy('page_number')->orderBy('pos_y')->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                if ($notes->isEmpty() || $notes->count() !== count($noteIds)) {
                    throw ValidationException::withMessages([
                        'note_ids' => 'Sebagian catatan sudah terkirim atau terhapus. Muat ulang halaman lalu pilih lagi.',
                    ]);
                }
                if (! $disk->exists($file->path)) {
                    throw ValidationException::withMessages(['note_ids' => 'Berkas materi untuk catatan ini tidak ditemukan.']);
                }

                $entry = LogbookEntry::create([
                    'mahasiswa_ta_id' => $ta->id,
                    'seminar_submission_id' => $submission->id,
                    'dosen_id' => $dosen->id,
                    'jenis' => LogbookEntry::JENIS_REVISI,
                    'topik' => Str::limit('Catatan '.$submission->jenisLabel(), 250),
                    'tanggal_pengiriman' => now()->toDateString(),
                    'status' => LogbookEntry::STATUS_SUBMITTED,
                    'submitted_at' => now(),
                    'content_version' => 1,
                    'file_version' => 1,
                ]);

                $size = (int) $disk->size($file->path);
                $attach = function () use ($entry, $file, $disk, $size, &$copied) {
                    $path = 'lampiran/'.$entry->id.'/'.Str::uuid().'.pdf';
                    $disk->copy($file->path, $path);
                    $copied = $path;
                    $entry->update([
                        'lampiran_path' => $path,
                        'lampiran_original_name' => $file->original_name ?: 'materi.pdf',
                        'lampiran_size' => $size,
                    ]);
                };
                if ($target = $ta->storageChargeTarget()) {
                    $this->storage->withUploadLock($target, $size, $attach);
                } else {
                    $attach();
                }

                foreach ($notes as $note) {
                    $payload = (array) $note->payload;
                    $payload['target']['source'] = 'urn:logbook-ta:entry:'.$entry->id.':'.PdfComment::FILE_TYPE_DRAFT;
                    PdfComment::create([
                        'logbook_entry_id' => $entry->id,
                        'user_id' => $dosen->id,
                        'file_type' => PdfComment::FILE_TYPE_DRAFT,
                        'page_number' => $note->page_number,
                        'pos_x' => $note->pos_x,
                        'pos_y' => $note->pos_y,
                        'x2' => $note->x2,
                        'y2' => $note->y2,
                        'comment' => $note->comment,
                        'payload' => $payload,
                        'file_version' => 1,
                        'resolution_status' => PdfComment::STATUS_OPEN,
                        'published_at' => null,
                    ]);
                    $note->update(['sent_at' => now(), 'sent_entry_id' => $entry->id]);
                }

                // Terakhir: keputusan revisi mengirim notifikasi, jadi semua
                // penulisan lain harus sudah berhasil sebelum ini.
                $entry->setRelation('mahasiswaTa', $ta);
                $outcome = $this->decisions->requestRevisi($entry, $dosen, [
                    'feedback_dosen' => trim($message),
                    'review_token' => $this->rounds->token($entry),
                ]);
                if (($outcome['result'] ?? null) !== ReviewDecisionService::RESULT_OK) {
                    throw ValidationException::withMessages([
                        'note_ids' => $outcome['message'] ?? 'Permintaan revisi gagal dibuat.',
                    ]);
                }

                return $outcome['entry'];
            });
        } catch (\Throwable $e) {
            if ($copied) {
                $disk->delete($copied);
            }
            throw $e;
        }
    }
}
