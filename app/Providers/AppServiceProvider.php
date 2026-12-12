<?php

namespace App\Providers;

use App\Http\Middleware\TouchMemberPresence;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\ActivitySeries;
use App\Models\ActivityType;
use App\Models\ActivityUser;
use App\Models\Discussion;
use App\Models\DiscussionPost;
use App\Models\EntityLink;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Feedback;
use App\Models\Group;
use App\Models\Organization;
use App\Models\Place;
use App\Models\Slot;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserRequest;
use App\Observers\ActivityObserver;
use App\Observers\ActivityProposalObserver;
use App\Observers\ActivityUserObserver;
use App\Observers\SlotObserver;
use App\Services\ActivityFamiliarityService;
use App\Support\Console\GenerateVapidKeysCommand;
use App\Support\Media\SimpleResponsiveImageGenerator;
use App\View\Components\Collapse;
use App\View\Components\Editor;
use App\View\Components\Modal;
use App\View\Components\Popover;
use App\View\Components\Tab;
use App\View\Components\ThemeToggle;
use App\View\Components\Toast;
use App\View\Composers\SeoComposer;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use NotificationChannels\WebPush\VapidKeysGenerateCommand;
use SocialiteProviders\Discord\Provider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use Spatie\MediaLibrary\ResponsiveImages\ResponsiveImageGenerator;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    #[\Override]
    public function register(): void
    {
        if ($this->app->environment('local') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }

        $this->app->singleton(ImageManager::class, function (): ImageManager {
            return new ImageManager(new Driver);
        });

        $this->app->singleton(ActivityFamiliarityService::class);
        $this->app->singleton(TouchMemberPresence::class);

        $this->app->bind(ResponsiveImageGenerator::class, SimpleResponsiveImageGenerator::class);

        $this->app->bind(
            VapidKeysGenerateCommand::class,
            GenerateVapidKeysCommand::class,
        );

        parent::register();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $trustedProxies = config('app.trusted_proxies');

        if (filled($trustedProxies)) {
            TrustProxies::at(
                $trustedProxies === '*'
                    ? '*'
                    : array_map(trim(...), explode(',', (string) $trustedProxies)),
            );
        }

        Gate::define('viewPulse', fn (User $user): bool => $user->is_admin === true);

        if ($this->app->environment('production')) {
            $appUrl = (string) config('app.url');

            if (str_starts_with($appUrl, 'https://')) {
                URL::forceScheme('https');
            }
        }

        // Let published Livewire pagination views override package defaults (theme-aware styles).
        View::prependNamespace('livewire', resource_path('views/vendor/livewire'));

        View::composer(['layouts.app', 'layouts.guest', 'welcome'], SeoComposer::class);

        // Do not add defer to Livewire's script tag. wire:navigate hashes body
        // scripts to skip re-execution; browsers re-serialize boolean defer
        // differently than the server HTML, the hash misses, and a second
        // livewire.min.js overwrites window.Livewire with an empty registry.
        // @entangle then throws "Cannot read properties of undefined (reading 'entangle')".

        Vite::usePreloadTagAttributes(function (?string $src, string $url, ?array $chunk, ?array $manifest): array|false {
            if (str_ends_with($url, '.css')) {
                return false;
            }

            if (($chunk['isDynamicEntry'] ?? false) === true) {
                return false;
            }

            if (str_ends_with($url, '.js') && ! ($chunk['isEntry'] ?? false)) {
                return false;
            }

            return [];
        });

        // Keep polymorphic type strings compact and stable across apps/packages.
        Relation::morphMap([
            'activity' => Activity::class,
            'event' => Event::class,
            'event_series' => EventSeries::class,
            'activity_series' => ActivitySeries::class,
            'organization' => Organization::class,
            'group' => Group::class,
            'place' => Place::class,
            'user' => User::class,
            'activity_type' => ActivityType::class,
            'activity_proposal' => ActivityProposal::class,
            'tag' => Tag::class,
            'user_request' => UserRequest::class,
            'feedback' => Feedback::class,
            'entity_link' => EntityLink::class,
            'discussion' => Discussion::class,
            'discussion_post' => DiscussionPost::class,
        ]);

        // Ensure Carbon uses the current app locale for translated month/day names.
        Carbon::setLocale(app()->getLocale());

        Activity::observe(ActivityObserver::class);
        ActivityProposal::observe(ActivityProposalObserver::class);
        ActivityUser::observe(ActivityUserObserver::class);
        Slot::observe(SlotObserver::class);

        $this->app->booted(static function (): void {
            Blade::component('editor', Editor::class);
            Blade::component('theme-toggle', ThemeToggle::class);
            Blade::component('modal', Modal::class);
            Blade::component('tab', Tab::class);
            Blade::component('collapse', Collapse::class);
            Blade::component('popover', Popover::class);
            Blade::component('toast', Toast::class);

            // Livewire's @entangle compiles to window.Livewire.find(id), which is
            // undefined when Alpine inits before the component is registered (SPA
            // navigate) or after a second Livewire bundle replaced the registry.
            // $wire.entangle uses the Alpine magic bound to the closest component.
            Blade::directive('entangle', static function (string $expression): string {
                return <<<EOT
                <?php if ((object) ({$expression}) instanceof \Livewire\WireDirective) : ?>\$wire.entangle('{{ {$expression}->value() }}'){{ {$expression}->hasModifier('live') ? '.live' : '' }}<?php else : ?>\$wire.entangle('{{ {$expression} }}')<?php endif; ?>
                EOT;
            });
        });

        Blade::if('canModifyEntity', static function (mixed $entity): bool {
            if (! $entity instanceof Model) {
                return false;
            }
            $user = auth()->user();

            return $user !== null && $user->canModifyEntity($entity);
        });

        // Listeners under app/Listeners are auto-discovered via handle() type-hints.
        // Do not also Event::listen() them here — that double-fires (e.g. LogSentEmail).
        EventFacade::listen(function (SocialiteWasCalled $event): void {
            $event->extendSocialite('discord', Provider::class);
        });

        RateLimiter::for('registration', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('password.request', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('oauth', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip());
        });

        RateLimiter::for('participation', function (Request $request) {
            $userId = $request->user()?->id ?? $request->ip();
            $activity = $request->route('activity');
            $activityId = is_object($activity) ? $activity->getKey() : $activity;

            return Limit::perMinute(
                (int) config('notification_throttle.participation_mutations_per_minute', 3)
            )->by("participation:{$userId}:{$activityId}");
        });

        RateLimiter::for('admin-custom-email', function (): Limit {
            return Limit::perMinute(
                max(1, (int) config('admin_custom_email.sends_per_minute', 30)),
            );
        });

        RateLimiter::for('feedback-upload', function (Request $request) {
            return Limit::perMinutes(
                max(1, (int) config('feedback.upload_decay_minutes', 1)),
                max(1, (int) config('feedback.upload_max_attempts', 30)),
            )->by((string) $request->ip());
        });

        RateLimiter::for('lifecycle', function (Request $request) {
            $userId = $request->user()?->id ?? $request->ip();
            $activity = $request->route('activity');
            $event = $request->route('event');

            if (is_object($activity)) {
                $key = "lifecycle:activity:{$userId}:{$activity->getKey()}";
            } elseif (is_object($event)) {
                $key = "lifecycle:event:{$userId}:{$event->getKey()}";
            } else {
                $key = "lifecycle:unknown:{$userId}";
            }

            return Limit::perMinute(
                (int) config('notification_throttle.lifecycle_mutations_per_minute', 1)
            )->by($key);
        });

        Password::defaults(function (): Password {
            if (app()->environment('testing')) {
                return Password::min(8);
            }

            return Password::min(12)->letters()->mixedCase()->numbers()->symbols()->uncompromised();
        });

        if ($this->app->environment('testing') && config('media.test_profile', 'minimal') === 'minimal') {
            config([
                'media.responsive_widths' => config('media.testing.responsive_widths', [128]),
            ]);
        }
    }
}
