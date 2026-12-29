<?php

declare(strict_types=1);

use MoonShine\Contracts\Core\DependencyInjection\ConfiguratorContract;
use MoonShine\Contracts\Core\ResourceContract;
use MoonShine\Crud\Contracts\Notifications\MoonShineNotificationContract;
use MoonShine\Crud\Notifications\MemoryNotification;
use MoonShine\Laravel\DependencyInjection\MoonShineConfigurator;
use MoonShine\Laravel\Notifications\MoonShineNotification;
use MoonShine\Support\Enums\Ability;
use MoonShine\Tests\Fixtures\Models\Item;
use MoonShine\Tests\Fixtures\Resources\TestResourceBuilder;

uses()->group('core');

it('resolves the same configurator as in production', function (): void {
    expect(app(ConfiguratorContract::class))
        ->toBeInstanceOf(MoonShineConfigurator::class)
        ->toBe(app(ConfiguratorContract::class))
        ->toBe(moonshineConfig());
});

it('keeps values set through the configurator', function (): void {
    moonshineConfig()->title('Configured in a provider');

    expect(moonshineConfig()->getTitle())->toBe('Configured in a provider');
});

it('applies authorization rules registered in a provider callback typed to the contract', function (): void {
    $resource = TestResourceBuilder::new(Item::class);

    asAdmin()->get($resource->getIndexPageUrl())->assertOk();

    // The way an application's provider boot() receives it
    app()->call(static function (ConfiguratorContract $config): void {
        $config->authorizationRules(
            static fn (ResourceContract $ctx, mixed $user, Ability $ability): bool => $ability !== Ability::VIEW_ANY,
        );
    });

    asAdmin()->get($resource->getIndexPageUrl())->assertForbidden();
});

it('selects the notification backend from the configurator on first resolution', function (bool $database, string $backend): void {
    app()->forgetInstance(MoonShineNotificationContract::class);
    app(ConfiguratorContract::class)->set('use_database_notifications', $database);

    expect(app(MoonShineNotificationContract::class))
        ->toBeInstanceOf($backend)
        ->toBe(app(MoonShineNotificationContract::class));
})->with([
    'database notifications' => [true, MoonShineNotification::class],
    'memory notifications' => [false, MemoryNotification::class],
]);
