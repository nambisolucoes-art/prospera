<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Acessos\Application\Context\AccountContext;
use App\Domains\Acessos\Application\Context\EffectivePermissions;
use App\Domains\Acessos\Application\Context\OrganizationContext;
use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Auditoria\Application\Actions\AuditContext;
use App\Domains\Auditoria\Application\Actions\AuditLog;
use App\Domains\Institucional\Application\Context\HoursResolver;
use App\Domains\Institucional\Application\Context\ProfileResolver;
use App\Domains\Institucional\Application\Queries\Profile\ProfileLogoUsage;
use App\Domains\Midia\Domain\Contracts\ImageInspector;
use App\Domains\Midia\Domain\Contracts\ImageVariantFactory;
use App\Domains\Midia\Domain\Contracts\MediaPipelineProbe;
use App\Domains\Midia\Domain\Contracts\MediaStorage;
use App\Domains\Midia\Infrastructure\Imaging\GdImageInspector;
use App\Domains\Midia\Infrastructure\Imaging\GdVariantFactory;
use App\Domains\Midia\Infrastructure\Storage\DiskMediaStorage;
use App\Domains\Midia\Infrastructure\Storage\NullMediaPipelineProbe;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->tag(ProfileLogoUsage::class, 'media.usage');
        $this->app->scoped(AuditContext::class);
        $this->app->scoped(AccountContext::class);
        $this->app->scoped(EffectivePermissions::class);
        $this->app->scoped(OrganizationContext::class);
        $this->app->scoped(ProfileResolver::class);
        $this->app->scoped(HoursResolver::class);
        $this->app->bind(MediaStorage::class, DiskMediaStorage::class);
        $this->app->bind(ImageInspector::class, GdImageInspector::class);
        $this->app->bind(ImageVariantFactory::class, GdVariantFactory::class);
        $this->app->bind(MediaPipelineProbe::class, NullMediaPipelineProbe::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        RateLimiter::for('account-invitations-view', fn (Request $request) => Limit::perMinute(20)
            ->by('invitation-view:'.$request->user()->id));
        RateLimiter::for('account-invitations-accept', fn (Request $request) => Limit::perMinute(10)
            ->by('invitation-accept:'.$request->user()->id));

        foreach ([Login::class => 'login', Logout::class => 'logout'] as $event => $action) {
            Event::listen($event, function ($event) use ($action) {
                if (request()->routeIs('saas.accounts.inspection.start', 'inspection.end')) {
                    return;
                }
                $user = $event->user;
                if (! $user instanceof User) {
                    return;
                }
                $context = app(AuditContext::class);
                if ($context->actorId === null) {
                    $context->actorId = $user->id;
                    $context->actorName = $user->name;
                    $context->context = $user->is_saas_admin ? 'platform' : 'account';
                }
                AuditLog::record(
                    'user',
                    $user->id,
                    app(AccountContext::class)->linkedId($user) ?? $user->auditAccountId(),
                    $action,
                    $user->name,
                );
            });
        }

        Gate::define('access-saas', fn (User $user): bool => $user->is_saas_admin === true);
        Gate::before(function (User $user, string $ability, array $arguments): ?bool {
            if (! preg_match('/^(account|platform|self)\\.[a-z][a-z0-9-]*\\.[a-z][a-z0-9-]*$/', $ability)) {
                return null;
            }

            $node = $arguments[0] ?? null;

            if ($node !== null && ! $node instanceof AccessNode) {
                return false;
            }

            return app(EffectivePermissions::class)->allows($user, $ability, $node);
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
