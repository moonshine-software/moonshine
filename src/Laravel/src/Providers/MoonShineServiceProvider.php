<?php

declare(strict_types=1);

namespace MoonShine\Laravel\Providers;

use Closure;
use Illuminate\Cache\CacheManager;
use Illuminate\Console\Command;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;
use MoonShine\AssetManager\AssetManager;
use MoonShine\ColorManager\ColorManager;
use MoonShine\Contracts\AssetManager\AssetManagerContract;
use MoonShine\Contracts\AssetManager\AssetResolverContract;
use MoonShine\Contracts\ColorManager\ColorManagerContract;
use MoonShine\Contracts\Core\DependencyInjection\AppliesRegisterContract;
use MoonShine\Contracts\Core\DependencyInjection\CacheAttributesContract;
use MoonShine\Contracts\Core\DependencyInjection\ConfiguratorContract;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Contracts\Core\DependencyInjection\FieldsContract;
use MoonShine\Contracts\Core\DependencyInjection\OptimizerCollectionContract;
use MoonShine\Contracts\Core\DependencyInjection\RequestContract;
use MoonShine\Contracts\Core\DependencyInjection\RouterContract;
use MoonShine\Contracts\Core\DependencyInjection\StorageContract;
use MoonShine\Contracts\Core\DependencyInjection\TranslatorContract;
use MoonShine\Contracts\Core\DependencyInjection\ViewRendererContract;
use MoonShine\Contracts\MenuManager\MenuAutoloaderContract;
use MoonShine\Contracts\MenuManager\MenuManagerContract;
use MoonShine\Core\Collections\OptimizerCollection;
use MoonShine\Core\Core;
use MoonShine\Core\Support\CacheAttributes;
use MoonShine\Crud\Contracts\Notifications\MoonShineNotificationContract;
use MoonShine\Crud\Contracts\Page\DetailPageContract;
use MoonShine\Crud\Contracts\Page\FormPageContract;
use MoonShine\Crud\Contracts\Page\IndexPageContract;
use MoonShine\Crud\Notifications\MemoryNotification;
use MoonShine\Laravel\Applies\Fields\FileModelApply;
use MoonShine\Laravel\Applies\Filters\BelongsToManyModelApply;
use MoonShine\Laravel\Applies\Filters\BelongsToModelApply;
use MoonShine\Laravel\Applies\Filters\CheckboxModelApply;
use MoonShine\Laravel\Applies\Filters\DateModelApply;
use MoonShine\Laravel\Applies\Filters\DateRangeModelApply;
use MoonShine\Laravel\Applies\Filters\JsonModelApply;
use MoonShine\Laravel\Applies\Filters\MorphToModelApply;
use MoonShine\Laravel\Applies\Filters\RangeModelApply;
use MoonShine\Laravel\Applies\Filters\SelectModelApply;
use MoonShine\Laravel\Applies\Filters\TextModelApply;
use MoonShine\Laravel\Collections\Fields;
use MoonShine\Laravel\Commands\InstallCommand;
use MoonShine\Laravel\Commands\MakeApplyCommand;
use MoonShine\Laravel\Commands\MakeComponentCommand;
use MoonShine\Laravel\Commands\MakeControllerCommand;
use MoonShine\Laravel\Commands\MakeFieldCommand;
use MoonShine\Laravel\Commands\MakeHandlerCommand;
use MoonShine\Laravel\Commands\MakeLayoutCommand;
use MoonShine\Laravel\Commands\MakePageCommand;
use MoonShine\Laravel\Commands\MakePolicyCommand;
use MoonShine\Laravel\Commands\MakeResourceCommand;
use MoonShine\Laravel\Commands\MakeTypeCastCommand;
use MoonShine\Laravel\Commands\MakeUserCommand;
use MoonShine\Laravel\Commands\OptimizeClearCommand;
use MoonShine\Laravel\Commands\OptimizeCommand;
use MoonShine\Laravel\Commands\PagesCommand;
use MoonShine\Laravel\Commands\PublishCommand;
use MoonShine\Laravel\Commands\ResourcesCommand;
use MoonShine\Laravel\DefaultRoutes;
use MoonShine\Laravel\DependencyInjection\AssetResolver;
use MoonShine\Laravel\DependencyInjection\MoonShine;
use MoonShine\Laravel\DependencyInjection\MoonShineConfigurator;
use MoonShine\Laravel\DependencyInjection\MoonShineRouter;
use MoonShine\Laravel\DependencyInjection\Request;
use MoonShine\Laravel\DependencyInjection\Translator;
use MoonShine\Laravel\DependencyInjection\ViewRenderer;
use MoonShine\Laravel\Fields\Relationships\BelongsTo;
use MoonShine\Laravel\Fields\Relationships\BelongsToMany;
use MoonShine\Laravel\Fields\Relationships\MorphTo;
use MoonShine\Laravel\Models\MoonshineUser;
use MoonShine\Laravel\MoonShineRequest;
use MoonShine\Laravel\Notifications\MoonShineNotification;
use MoonShine\Laravel\Pages\Crud\DetailPage;
use MoonShine\Laravel\Pages\Crud\FormPage;
use MoonShine\Laravel\Pages\Crud\IndexPage;
use MoonShine\Laravel\Resources\ModelResource;
use MoonShine\Laravel\Storage\LaravelStorage;
use MoonShine\Laravel\ViewComposers\IconComposer;
use MoonShine\Laravel\ViewComposers\LinkComposer;
use MoonShine\MenuManager\MenuAutoloader;
use MoonShine\MenuManager\MenuManager;
use MoonShine\UI\Applies\AppliesRegister;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Date;
use MoonShine\UI\Fields\DateRange;
use MoonShine\UI\Fields\File;
use MoonShine\UI\Fields\Json;
use MoonShine\UI\Fields\Range;
use MoonShine\UI\Fields\Select;
use MoonShine\UI\Fields\Text;
use MoonShine\UI\Fields\Textarea;
use Psr\Http\Message\ServerRequestInterface;
use Psr\SimpleCache\CacheInterface;

final class MoonShineServiceProvider extends ServiceProvider
{
    /** @var list<class-string<Command>> */
    protected array $commands = [
        InstallCommand::class,
        MakeResourceCommand::class,
        MakeControllerCommand::class,
        MakeFieldCommand::class,
        MakePageCommand::class,
        MakeLayoutCommand::class,
        MakeUserCommand::class,
        MakeComponentCommand::class,
        MakeApplyCommand::class,
        MakeHandlerCommand::class,
        MakeTypeCastCommand::class,
        PublishCommand::class,
        MakePolicyCommand::class,
        OptimizeCommand::class,
        OptimizeClearCommand::class,
        ResourcesCommand::class,
        PagesCommand::class,
    ];

    /**
     * Setup auth configuration.
     */
    protected function registerAuth(): self
    {
        Config::set('auth.guards.moonshine', [
            'driver' => 'session',
            'provider' => 'moonshine',
        ]);

        Config::set('auth.providers.moonshine', [
            'driver' => 'eloquent',
            'model' => Config::get('moonshine.auth.model', MoonshineUser::class),
        ]);

        return $this;
    }

    /**
     * Register the route middleware.
     */
    protected function registerRouteMiddleware(): self
    {
        app('router')->middlewareGroup('moonshine', [
            ...moonshineConfig()->getMiddleware(),
        ]);

        return $this;
    }

    protected function registerBindings(): self
    {
        $this->app->singleton(CoreContract::class, MoonShine::class);

        Core::setInstance(static fn () => app(CoreContract::class));

        $this->app->bind(RouterContract::class, MoonShineRouter::class);

        $this->app->{app()->runningUnitTests() ? 'bind' : 'singleton'}(
            CrudRequestContract::class,
            static fn (Application $app): MoonShineRequest => MoonShineRequest::createFrom($app->make('request'))
        );

        $this->app->singleton(MenuManagerContract::class, MenuManager::class);
        $this->app->singleton(AssetManagerContract::class, AssetManager::class);
        $this->app->singleton(AssetResolverContract::class, AssetResolver::class);
        $this->app->singleton(ConfiguratorContract::class, MoonShineConfigurator::class);
        $this->app->singleton(AppliesRegisterContract::class, AppliesRegister::class);
        $this->app->singleton(MenuAutoloaderContract::class, MenuAutoloader::class);
        $this->app->singleton(CacheAttributesContract::class, CacheAttributes::class);
        $this->app->singleton(
            MoonShineNotificationContract::class,
            // Chosen on first resolution from the container that resolves it, so configuration applied
            // after provider registration (another provider's register()/boot()) selects the backend
            static fn (Application $app): MoonShineNotificationContract => $app->make(
                $app->make(ConfiguratorContract::class)->isUseDatabaseNotifications() ? MoonShineNotification::class : MemoryNotification::class
            )
        );
        $this->app->singleton(OptimizerCollectionContract::class, fn (): OptimizerCollection => new OptimizerCollection(
            cachePath: $this->app->basePath('bootstrap/cache/moonshine.php'),
            config   : $this->app->make(ConfiguratorContract::class)
        ));

        $this->app->bind(TranslatorContract::class, Translator::class);
        $this->app->bind(FieldsContract::class, Fields::class);
        $this->app->bind(ViewRendererContract::class, ViewRenderer::class);

        // Share the wrapper, but resolve the PSR request only when reading its current input.
        $this->app->scoped(
            RequestContract::class,
            static fn (Application $app): Request => new Request(
                static fn (): ServerRequestInterface => $app->make(ServerRequestInterface::class)
            )
        );
        $this->app->rebinding(
            'request',
            static fn (Application $app) => $app->forgetInstance(RequestContract::class)
        );
        $this->app->bind(
            CacheInterface::class,
            static fn (Application $app): CacheInterface => $app->make(CacheManager::class)->store(
                moonshineConfig()->getCacheDriver()
            )
        );

        $this->app->bind(StorageContract::class, static function (Application $app, array $parameters): LaravelStorage {
            /** @var string $disk */
            $disk = $parameters['disk'] ?? $parameters[0] ?? 'public';

            return new LaravelStorage($disk, $app->make(Factory::class));
        });

        $this->app->scoped(ColorManagerContract::class, ColorManager::class);

        $this->app->bind(IndexPageContract::class, IndexPage::class);
        $this->app->bind(FormPageContract::class, FormPage::class);
        $this->app->bind(DetailPageContract::class, DetailPage::class);

        return $this;
    }

    protected function registerBladeDirectives(): self
    {
        $this->callAfterResolving('blade.compiler', static function (BladeCompiler $blade): void {
            $blade->directive(
                'defineEvent',
                static fn (string $e): string => "<?php echo MoonShine\Support\AlpineJs::eventBlade($e); ?>"
            );

            $blade->directive(
                'defineEventWhen',
                static fn (string $e): string => "<?php echo MoonShine\Support\AlpineJs::eventBladeWhen($e); ?>"
            );
        });

        return $this;
    }

    protected function registerMacros(): self
    {
        \Illuminate\Http\Request::macro('getScalar', function (string $key, mixed $default = null): string|int|float|bool|null {
            $value = request()->input($key, $default);
            $default = \is_scalar($default) ? $default : null;

            return \is_scalar($value) ? $value : $default;
        });

        Router::macro(
            'moonshine',
            function (
                Closure $callback,
                bool $withResource = false,
                bool $withPage = false,
                bool $withAuthenticate = false,
                ?array $groupParameters = null,
            ): Router {
                /** @var Router $router */
                $router = $this;
                /** @var array<string, mixed> $groupParameters */
                $groupParameters ??= moonshineConfig()->getDefaultRouteGroup();

                return $router->group(
                    $groupParameters,
                    function () use ($router, $callback, $withResource, $withPage, $withAuthenticate, $groupParameters): void {
                        $parameters = [];

                        if ($withResource) {
                            $parameters['prefix'] = '{resourceUri}';
                        }

                        if ($withPage) {
                            $parameters['prefix'] = ($parameters['prefix'] ?? '') . '/{pageUri}';
                        }

                        $middleware = $withAuthenticate ? moonshineConfig()->getAuthMiddleware() : null;

                        if ($groupParameters['middleware'] ?? false) {
                            /** @var string|array<string> $middleware */
                            $middleware = $groupParameters['middleware'];
                        }

                        $router->group(
                            $parameters,
                            fn () => $callback($router, app(DefaultRoutes::class))
                        )->middleware($middleware);
                    }
                );
            }
        );

        return $this;
    }

    protected function registerApplies(): self
    {
        /** @var AppliesRegister $appliesRegister */
        $appliesRegister = $this->app->get(AppliesRegisterContract::class);

        $appliesRegister->defaultFor(ModelResource::class);

        $appliesRegister->for(ModelResource::class)->fields()->push([
            File::class => FileModelApply::class,
        ]);

        $appliesRegister->for(ModelResource::class)->filters()->push([
            Date::class => DateModelApply::class,
            Range::class => RangeModelApply::class,
            DateRange::class => DateRangeModelApply::class,
            BelongsToMany::class => BelongsToManyModelApply::class,
            MorphTo::class => MorphToModelApply::class,
            Json::class => JsonModelApply::class,
            Text::class => TextModelApply::class,
            Textarea::class => TextModelApply::class,
            Checkbox::class => CheckboxModelApply::class,
            Select::class => SelectModelApply::class,
            BelongsTo::class => BelongsToModelApply::class,
        ]);

        return $this;
    }

    public function register(): void
    {
        $this->mergeConfigFrom(
            MoonShine::path('/config/moonshine.php'),
            'moonshine'
        );

        $this
            ->registerBindings()
            ->registerMacros();
    }

    public function boot(): void
    {
        $this->publishes([
            MoonShine::path('/config/moonshine.php') => config_path(
                'moonshine.php'
            ),
        ]);

        if (moonshineConfig()->isUseMigrations()) {
            $this->loadMigrationsFrom(MoonShine::path('/database/migrations'));

            $this->publishes([
                MoonShine::path('/database/migrations') => database_path('migrations'),
            ], 'moonshine-migrations');
        }

        $this->loadTranslationsFrom(MoonShine::path('/lang'), 'moonshine');
        $this->loadRoutesFrom(MoonShine::path('/routes/moonshine.php'));
        $this->loadViewsFrom(__DIR__ . '/../../../UI/resources/views', 'moonshine');

        View::composer([
            'moonshine::components.link-native',
            'moonshine::components.link-button',
        ], LinkComposer::class);
        View::composer('moonshine::components.icon', new IconComposer()->compose(...));

        $this->publishes([
            MoonShine::UIPath('/dist') => public_path('vendor/moonshine'),
        ], ['moonshine-assets', 'laravel-assets']);

        $this->publishes([
            MoonShine::path('/lang') => $this->app->langPath(
                'vendor/moonshine'
            ),
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands($this->commands);

            // Laravel 11.0–11.20 do not provide this API.
            // @phpstan-ignore function.alreadyNarrowedType (Required for the supported older Laravel releases.)
            if (method_exists($this, 'optimizes')) {
                $this->optimizes(
                    optimize: 'moonshine:optimize',
                    clear   : 'moonshine:optimize-clear',
                    key     : 'moonshine'
                );
            }
        }

        Blade::componentNamespace('MoonShine\UI\Components', 'moonshine');
        Blade::componentNamespace('MoonShine\Laravel\Components', 'moonshine-laravel');
        Blade::componentNamespace('MoonShine\Crud\Components', 'moonshine-crud');

        $this
            ->registerBladeDirectives()
            ->registerRouteMiddleware()
            ->registerAuth()
            ->registerApplies();

        tap($this->app->make(Dispatcher::class), static function (Dispatcher $event): void {
            $event->listen(
                RequestHandled::class,
                static fn () => moonshine()->flushState()
            );

            // Octane events
            $event->listen(
                'Laravel\Octane\Events\RequestHandled',
                static fn () => moonshine()->flushState()
            );
        });
    }
}
