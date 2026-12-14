<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Support\Petunjuk;
use App\Support\ReleaseVersion;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman Petunjuk penggunaan. Isi dibatasi per peran: mahasiswa melihat
 * panduan Umum + Mahasiswa, dosen melihat Umum + Dosen, admin melihat semua.
 */
class PetunjukController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('petunjuk.index', [
            'nav' => Petunjuk::navFor($user),
            'introHtml' => Petunjuk::render(Petunjuk::parse()['intro'], $user),
            'firstSteps' => Petunjuk::firstSteps($user),
            'current' => null,
        ]);
    }

    /**
     * Topik publik (A1) untuk tamu. User yang sudah login & lolos verifikasi
     * email melihat versi dalam aplikasi (dengan sidebar topik perannya).
     */
    public function publicTopic(Request $request): View
    {
        $topic = Petunjuk::PUBLIC_TOPICS[0];
        $user = $request->user();

        if ($user && $this->passesEmailVerification($user)) {
            return $this->show($request, $topic);
        }

        try {
            $institution = Institution::active();
        } catch (\Throwable $e) {
            $institution = null;
        }
        $data = Petunjuk::topic($topic);

        return view('petunjuk.public', [
            'topic' => $data,
            'html' => Petunjuk::render($data['body'], null),
            'appName' => $institution?->app_name ?: config('app.name'),
            'adminContactEmail' => $institution?->admin_contact_email,
            'version' => ReleaseVersion::get(),
        ]);
    }

    /** Sama dengan gate EnsureEmailVerified: belum verifikasi -> tampilan publik. */
    private function passesEmailVerification($user): bool
    {
        return ! config('app.enforce_email_verification')
            || ! Institution::emailVerificationRequiredNow()
            || $user->hasVerifiedEmail();
    }

    public function show(Request $request, string $topic): View
    {
        $user = $request->user();
        $topic = strtolower($topic);

        // Topik di luar peran user diperlakukan seperti tidak ada.
        abort_unless(Petunjuk::canView($user, $topic), 404);

        $data = Petunjuk::topic($topic);
        $codes = Petunjuk::topicCodesFor($user);
        $pos = array_search($topic, $codes, true);
        $nav = Petunjuk::navFor($user);
        $groupTitle = collect($nav)->firstWhere('key', $data['group'])['title'] ?? '';

        return view('petunjuk.show', [
            'nav' => $nav,
            'topic' => $data,
            'groupTitle' => $groupTitle,
            'html' => Petunjuk::render($data['body'], $user),
            'prev' => $pos > 0 ? Petunjuk::topic($codes[$pos - 1]) : null,
            'next' => $pos < count($codes) - 1 ? Petunjuk::topic($codes[$pos + 1]) : null,
            'current' => $topic,
        ]);
    }
}
