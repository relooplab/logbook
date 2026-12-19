<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Support\ReleaseVersion;
use Illuminate\View\View;

/**
 * Halaman publik Kebijakan Privasi.
 */
class PrivacyController extends Controller
{
    public function index(): View
    {
        try {
            $institution = Institution::active();
        } catch (\Throwable $e) {
            $institution = null;
        }

        return view('privacy', [
            'appName' => $institution?->app_name ?: config('app.name'),
            'adminContactEmail' => $institution?->admin_contact_email,
            'version' => ReleaseVersion::get(),
            'privacyContact' => config('app.privacy_contact') ?: config('mail.from.address'),
        ]);
    }
}
