<?php

namespace App\Http\Controllers;

use App\Models\MahasiswaTa;
use App\Models\SeminarAnnotation;
use App\Models\SeminarAnnotationFile;
use App\Models\SeminarSubmission;
use App\Models\User;
use App\Services\Pdf\AnnotatedPdfExporter;
use App\Services\SeminarAnnotationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SeminarAnnotationController extends Controller
{
    private const MAX_PAYLOAD_BYTES = 60000;

    public function __construct(private SeminarAnnotationService $service) {}

    public function show(Request $request, SeminarSubmission $submission): View|RedirectResponse
    {
        $user = $request->user();
        $ta = $submission->mahasiswaTa;
        $assigned = $user->isDosen() && $ta && ($ta->isPembimbing($user) || $ta->isPenguji($user));
        abort_unless($assigned, 403);
        if (! $ta->dosenHasGrantedAccess()) {
            return redirect()->route('approval.index')
                ->with('warning', 'Mahasiswa ini belum disetujui. Setujui programnya untuk mengakses materinya.');
        }

        $current = $this->service->currentSnapshot($submission);
        $older = $this->service->olderVersionsFor($user, $submission, $current);
        $requested = $request->integer('berkas');
        $file = $requested
            ? collect([$current])->merge($older)->filter()->firstWhere('id', $requested)
            : ($current ?? $older->first());
        abort_unless($file, 404, 'Materi PDF untuk dianotasi tidak tersedia.');

        $submission->markReadBy($user);
        $submission->loadMissing('mahasiswaTa.mahasiswa');

        $versions = collect([$current])->filter()
            ->map(fn (SeminarAnnotationFile $f) => $this->versionItem($submission, $f, 'Versi terbaru', $file))
            ->merge($older->map(fn (SeminarAnnotationFile $f) => $this->versionItem(
                $submission,
                $f,
                'Versi lama '.$f->created_at?->translatedFormat('d M Y').' · '.$f->own_notes_count.' catatan',
                $file,
            )))
            ->values();

        $answer = $this->service->answerAwaitingReview($user, $submission);
        $isCurrent = $current !== null && $current->id === $file->id;

        // Id 0 diganti id catatan di sisi klien.
        $noteUrl = Str::replaceLast('/0', '/{id}', route('seminar-annotation.update', [$submission, $file, 0]));

        // Bentuknya mengikuti PDF_VIEWER_DATA viewer logbook (PdfViewerApp).
        $config = [
            'title' => $submission->jenisLabel(),
            'fileName' => $file->original_name ?: 'materi.pdf',
            'entryId' => $file->id,
            'csrf' => csrf_token(),
            'currentUserId' => $user->id,
            'canReview' => true,
            'canReply' => false,
            'canDiscuss' => false,
            'returnUrl' => route('seminar-submission.show', $submission),
            'draftUrl' => route('seminar-annotation.pdf', [$submission, $file]),
            'commentsUrl' => route('seminar-annotation.notes', [$submission, $file]),
            'storeUrl' => route('seminar-annotation.store', [$submission, $file]),
            'updateUrl' => $noteUrl,
            'deleteUrl' => $noteUrl,
            'burnUrl' => route('seminar-annotation.export', [$submission, $file]),
            'seminar' => [
                'studentName' => $ta->mahasiswa?->name,
                'sendUrl' => route('seminar-annotation.send', [$submission, $file]),
                'sendBlockedReason' => $this->sendBlockedReason($ta),
                'answerUrl' => $answer ? route('logbook.show', $answer) : null,
                'hasNewerVersion' => $current !== null && ! $isCurrent,
                'currentUrl' => route('seminar-annotation.show', $submission),
                'versions' => $versions,
            ],
        ];

        return view('seminar-submission.annotate', compact('submission', 'config'));
    }

    public function pdf(Request $request, SeminarSubmission $submission, SeminarAnnotationFile $file): StreamedResponse
    {
        $this->authorizeReadableFile($request->user(), $submission, $file);

        return Storage::disk('local')->response($file->path, 'materi.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-transform',
        ]);
    }

    public function notes(Request $request, SeminarSubmission $submission, SeminarAnnotationFile $file): JsonResponse
    {
        $user = $request->user();
        $this->authorizeReadableFile($user, $submission, $file);

        return response()
            ->json($this->service->notesFor($user, $file)->map(fn ($note) => $this->noteItem($note, $user))->values())
            ->header('Cache-Control', 'private, no-store');
    }

    /** PDF berisi catatan milik dosen ini (termasuk yang belum dikirim). */
    public function export(Request $request, SeminarSubmission $submission, SeminarAnnotationFile $file, AnnotatedPdfExporter $exporter): Response
    {
        $user = $request->user();
        $this->authorizeReadableFile($user, $submission, $file);
        $notes = $this->service->notesFor($user, $file);
        abort_if($notes->isEmpty(), 404, 'Belum ada catatan pada versi materi ini.');

        $student = $submission->mahasiswaTa->mahasiswa;
        $output = $exporter->render(
            Storage::disk('local')->path($file->path),
            $notes->map(fn (SeminarAnnotation $note) => [
                'page' => (int) $note->page_number,
                'x1' => (float) $note->pos_x,
                'y1' => (float) $note->pos_y,
                'x2' => (float) $note->x2,
                'y2' => (float) $note->y2,
                'name' => $user->name,
                'comment' => (string) $note->comment,
                'status' => $note->isSent() ? 'Terkirim' : 'Pribadi',
                'color' => $note->isSent() ? [217, 119, 6] : [220, 38, 38],
            ]),
            'Catatan '.$submission->jenisLabel().' - '.$student?->name,
        );

        return response($output, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="catatan-'.Str::slug($student?->nim ?: 'mahasiswa').'-'.now()->format('Ymd').'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function store(Request $request, SeminarSubmission $submission, SeminarAnnotationFile $file): JsonResponse
    {
        $this->authorizeFile($request->user(), $submission, $file);

        $data = $request->validate([
            'payload' => ['required', 'array'],
            'comment' => ['required', 'string', 'max:2000'],
        ]);
        abort_if(strlen((string) json_encode($data['payload'])) > self::MAX_PAYLOAD_BYTES, 422, 'Area seleksi terlalu besar.');

        $note = $this->service->createNote($request->user(), $file, $data['payload'], $data['comment']);

        return response()->json($this->noteItem($note, $request->user()), 201);
    }

    public function update(Request $request, SeminarSubmission $submission, SeminarAnnotationFile $file, SeminarAnnotation $annotation): JsonResponse
    {
        $this->authorizeNote($request->user(), $submission, $file, $annotation);
        $data = $request->validate(['comment' => ['required', 'string', 'max:2000']]);

        return response()->json($this->noteItem($this->service->updateNote($annotation, $data['comment']), $request->user()));
    }

    public function destroy(Request $request, SeminarSubmission $submission, SeminarAnnotationFile $file, SeminarAnnotation $annotation): JsonResponse
    {
        $this->authorizeNote($request->user(), $submission, $file, $annotation);
        $this->service->deleteNote($annotation);

        return response()->json(['ok' => true]);
    }

    public function send(Request $request, SeminarSubmission $submission, SeminarAnnotationFile $file): JsonResponse
    {
        $this->authorizeFile($request->user(), $submission, $file);
        $data = $request->validate([
            'note_ids' => ['required', 'array', 'min:1', 'max:200'],
            'note_ids.*' => ['integer'],
            'message' => ['nullable', 'string', 'max:2000'],
        ], [
            'note_ids.required' => 'Pilih minimal satu catatan untuk dikirim.',
        ]);

        if ($reason = $this->sendBlockedReason($submission->mahasiswaTa)) {
            abort(403, $reason);
        }

        $entry = $this->service->sendForRevision(
            $request->user(),
            $submission,
            $file,
            $data['note_ids'],
            (string) ($data['message'] ?? ''),
        );

        return response()->json([
            'ok' => true,
            'entry_url' => route('logbook.show', $entry),
            'notes' => $this->service->notesFor($request->user(), $file)->map(fn ($note) => $this->noteItem($note, $request->user()))->values(),
        ]);
    }

    private function sendBlockedReason(MahasiswaTa $ta): ?string
    {
        return $ta->status_ta === MahasiswaTa::STATUS_AKTIF
            ? null
            : 'Program mahasiswa tidak aktif, revisi tidak dapat diminta.';
    }

    private function authorizeFile(User $user, SeminarSubmission $submission, SeminarAnnotationFile $file): void
    {
        abort_unless($this->service->canAnnotate($user, $submission), 403);
        abort_unless($file->seminar_submission_id === $submission->id, 404);
    }

    /** Versi yang berlaku, atau versi lama yang berisi catatan dosen ini. */
    private function authorizeReadableFile(User $user, SeminarSubmission $submission, SeminarAnnotationFile $file): void
    {
        $this->authorizeFile($user, $submission, $file);
        abort_unless(
            $this->service->currentSnapshot($submission)?->id === $file->id
                || $file->annotations()->where('user_id', $user->id)->exists(),
            404
        );
        abort_unless(Storage::disk('local')->exists($file->path), 404);
    }

    private function authorizeNote(User $user, SeminarSubmission $submission, SeminarAnnotationFile $file, SeminarAnnotation $note): void
    {
        $this->authorizeFile($user, $submission, $file);
        // 404, bukan 403: keberadaan catatan dosen lain tidak boleh terungkap.
        abort_unless($note->seminar_annotation_file_id === $file->id && $note->user_id === $user->id, 404);
    }

    private function versionItem(SeminarSubmission $submission, SeminarAnnotationFile $file, string $label, SeminarAnnotationFile $active): array
    {
        return [
            'id' => $file->id,
            'label' => $label,
            'active' => $file->id === $active->id,
            'url' => route('seminar-annotation.show', ['submission' => $submission, 'berkas' => $file->id]),
        ];
    }

    /** Catatan selalu milik $user; bentuknya sama dengan komentar viewer logbook. */
    private function noteItem(SeminarAnnotation $note, User $user): array
    {
        return [
            'id' => $note->id,
            'is_dosen' => true,
            'user' => ['id' => $user->id, 'name' => $user->name],
            'created_at' => $note->created_at?->toIso8601String(),
            'resolution_status' => $note->isSent() ? 'resolved' : 'open',
            'payload' => $note->payload,
            'comment' => $note->comment,
            'page' => $note->page_number,
            'sent' => $note->isSent(),
            'entry_url' => $note->sent_entry_id ? route('logbook.show', $note->sent_entry_id) : null,
        ];
    }
}
