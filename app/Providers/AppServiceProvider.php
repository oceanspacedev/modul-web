<?php

namespace App\Providers;

use App\Models\Document;
use App\Models\LearningModuleItem;
use App\Models\User;
use App\Models\Video;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Queue\Events\WorkerStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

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
        Paginator::useBootstrapFour();

        $this->configureModels();
        $this->configureRateLimiting();
        $this->configureAuthorization();
        $this->configureViews();
        $this->configureQueueWorkers();

        Password::defaults(fn () => Password::min(8));
    }

    /**
     * Surface N+1 queries outside production without breaking pages.
     */
    protected function configureModels(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        // Materi Modul Belajar disimpan sebagai "video" / "document", bukan nama class.
        Relation::morphMap([
            LearningModuleItem::TYPE_VIDEO => Video::class,
            LearningModuleItem::TYPE_DOCUMENT => Document::class,
        ]);

        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation) {
            Log::warning('Lazy loaded ['.$relation.'] on model ['.$model::class.'].');
        });
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        // Password login: per account and per IP, answered with a normal form error.
        RateLimiter::for('login', function (Request $request) {
            $username = Str::lower((string) $request->input('username'));
            $tooManyAttempts = fn () => back()
                ->withInput($request->only('username'))
                ->with('error', 'Terlalu banyak percobaan login. Silakan coba lagi dalam 1 menit.');

            return [
                Limit::perMinute(5)->by('login:'.$username.'|'.$request->ip())->response($tooManyAttempts),
                Limit::perMinute(20)->by('login-ip:'.$request->ip())->response($tooManyAttempts),
            ];
        });

        // Sending OTPs costs a WhatsApp message; the controller also enforces a 60s cooldown per account.
        RateLimiter::for('otp-request', fn (Request $request) => Limit::perMinute(10)->by('otp-request:'.$request->ip()));

        // Verifying is keyed by account too, so rotating IPs cannot brute-force a 6-digit code.
        RateLimiter::for('otp-verify', function (Request $request) {
            $username = Str::lower((string) $request->input('username'));

            return [
                Limit::perMinute(5)->by('otp-verify:'.$username),
                Limit::perMinute(20)->by('otp-verify-ip:'.$request->ip()),
            ];
        });

        // Form Permintaan Dokumen publik: kirim dan lacak dibatasi per IP.
        RateLimiter::for('document-request', fn (Request $request) => Limit::perMinutes(10, 20)->by('document-request:'.$request->ip()));
        // API helpdesk: satu klien (server helpdesk), dibatasi per alamat IP.
        RateLimiter::for('helpdesk-api', fn (Request $request) => Limit::perMinute(120)->by('helpdesk-api:'.$request->ip()));
        // HP sales sering berbagi satu alamat IP operator, jadi batasnya longgar.
        RateLimiter::for('app-videos', fn (Request $request) => Limit::perMinute(600)->by('app-videos:'.$request->ip()));
        RateLimiter::for('document-request-track', fn (Request $request) => Limit::perMinute(60)->by('document-request-track:'.$request->ip()));

        // The participant portal polls its status every 5 seconds.
        RateLimiter::for('portal', fn (Request $request) => Limit::perMinute(120)->by('portal:'.$request->route('token').'|'.$request->ip()));
    }

    /**
     * Opsi "memory" worker (per supervisor di config/horizon.php, atau --memory pada queue:work) menjadi batas memori
     * PHP worker itu, apa pun memory_limit CLI di server. Tanpa ini Horizon hanya me-restart worker di antara job,
     * dan job berat mati lebih awal di server yang memory_limit CLI-nya kecil.
     */
    protected function configureQueueWorkers(): void
    {
        Event::listen(function (WorkerStarting $event) {
            if ($event->workerOptions->memory > 0) {
                ini_set('memory_limit', $event->workerOptions->memory.'M');
            }
        });
    }

    /**
     * Data notifikasi untuk lonceng di topbar dan badge di sidebar (sekali query per request).
     */
    protected function configureViews(): void
    {
        View::composer(['layout.header', 'layout.sidebarnav'], function ($view) {
            $user = auth()->user();
            if (! $user) {
                return;
            }

            $user->loadMissing('roles');

            $attributes = request()->attributes;
            if (! $attributes->has('notification-summary')) {
                $attributes->set('notification-summary', [
                    'unreadNotificationCount' => $user->unreadNotifications()->count(),
                    'latestNotifications' => $user->notifications()->limit(5)->get(),
                ]);
            }

            $view->with($attributes->get('notification-summary'));
        });
    }

    /**
     * Configure application-wide authorization rules.
     */
    protected function configureAuthorization(): void
    {
        // Super Admin melewati setiap pengecekan hak akses (padanan super_admin di filament-shield).
        Gate::before(fn (User $user) => $user->isAdministrator() ? true : null);

        // Dashboard memuat bagian pelatihan (View:Dashboard) dan/atau bagian OD Report (Access:OdReport).
        Gate::define('open-dashboard', fn (User $user) => $user->canAny(['View:Dashboard', 'Access:OdReport']));

        // Log Viewer (/log-viewer) exposes stack traces and request data, so administrators only.
        Gate::define('viewLogViewer', fn (User $user) => $user->isAdministrator());
        Gate::define('manage-ai-settings', fn (User $user) => $user->isAdministrator());
        Gate::define('manage-helpdesk-settings', fn (User $user) => $user->isAdministrator());
    }
}
