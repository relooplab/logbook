<?php

namespace App\Providers;

use App\Mail\LogbookMailMessage;
use App\Models\Institution;
use App\Models\LogbookEntry;
use App\Models\MahasiswaTa;
use App\Models\ThesisFinalization;
use App\Models\WorkspaceFile;
use App\Observers\LogbookEntryObserver;
use App\Observers\ThesisFinalizationDriveObserver;
use App\Observers\WorkspaceFileDriveObserver;
use App\Policies\LogbookEntryPolicy;
use App\Policies\MahasiswaTaPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Tanggal tampil berbahasa Indonesia ("18 Des", "2 jam yang lalu")
        // walau APP_LOCALE=en. Berjalan setelah provider Carbon yang
        // menyamakan locale Carbon dengan APP_LOCALE.
        Date::setLocale(config('app.date_locale', 'id'));

        // Daftarkan policy secara eksplisit agar tidak bergantung pada
        // auto-discovery.
        Gate::policy(LogbookEntry::class, LogbookEntryPolicy::class);
        Gate::policy(MahasiswaTa::class, MahasiswaTaPolicy::class);

        // Invalidate cache health indicator saat entry berubah.
        LogbookEntry::observe(LogbookEntryObserver::class);

        // Pemicu sinkronisasi backup Google Drive (workspace & finalisasi).
        WorkspaceFile::observe(WorkspaceFileDriveObserver::class);
        ThesisFinalization::observe(ThesisFinalizationDriveObserver::class);

        // Paksa skema https bila diakses via reverse-proxy HTTPS.
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        // Email reset kata sandi dalam Bahasa Indonesia (bawaan Laravel berbahasa Inggris).
        ResetPassword::toMailUsing(function (object $notifiable, string $token): MailMessage {
            Institution::forUser($notifiable)->applyToConfig();
            $url = route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()]);
            $expire = config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

            return (new LogbookMailMessage)
                ->theme('clean-minimal')
                ->category('Akun')
                ->title('Atur ulang kata sandi')
                ->subject('Atur Ulang Kata Sandi')
                ->greeting('Halo, '.$notifiable->name)
                ->line('Anda menerima email ini karena ada permintaan atur ulang kata sandi untuk akun Anda.')
                ->action('Atur Ulang Kata Sandi', $url)
                ->line("Tautan ini berlaku selama {$expire} menit.")
                ->line('Jika Anda tidak meminta atur ulang kata sandi, abaikan email ini. Kata sandi Anda tidak berubah.');
        });

        // Terapkan profil institusi (brand dinamis) saat boot.
        try {
            Institution::active()->applyToConfig();
        } catch (\Throwable $e) {
            // tabel belum ada (mis. saat migrate fresh) — abaikan.
        }
    }
}
