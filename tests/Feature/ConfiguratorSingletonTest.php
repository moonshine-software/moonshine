<?php

declare(strict_types=1);

use MoonShine\Contracts\Core\DependencyInjection\ConfiguratorContract;
use MoonShine\Contracts\Core\ResourceContract;
use MoonShine\Laravel\DependencyInjection\MoonShineConfigurator;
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

it('applies authorization rules registered through the configurator', function (): void {
    $resource = TestResourceBuilder::new(Item::class);

    asAdmin()->get($resource->getIndexPageUrl())->assertOk();

    moonshineConfig()->authorizationRules(
        static fn (ResourceContract $ctx, mixed $user, Ability $ability): bool => $ability !== Ability::VIEW_ANY,
    );

    asAdmin()->get($resource->getIndexPageUrl())->assertForbidden();
});
