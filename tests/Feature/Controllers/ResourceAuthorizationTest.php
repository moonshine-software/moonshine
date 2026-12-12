<?php

declare(strict_types=1);

use MoonShine\Laravel\Models\MoonshineUser;
use MoonShine\Tests\Fixtures\Models\Item;
use MoonShine\Tests\Fixtures\Resources\TestResourceBuilder;
use MoonShine\UI\Fields\Text;

uses()->group('crud-controller');

beforeEach(function (): void {
    $this->resource = TestResourceBuilder::new(Item::class)
        ->setTestFields([Text::make('Name')])
        ->setTestPolicy(true);

    MoonshineUser::query()->whereKey(1)->update(['name' => 'Policies test']);
});

it('creates a new item on store even when an identifier is supplied', function (bool $inQuery): void {
    $item = createItem(1, 0);
    $count = Item::query()->count();
    $identifier = ['resourceItem' => $item->getKey()];

    asAdmin()->postJson(
        $this->resource->getRoute('crud.store', query: $inQuery ? $identifier : []),
        ['name' => 'New name'] + ($inQuery ? [] : $identifier),
    )->assertCreated();

    expect($item->fresh()->name)->toBe($item->name)
        ->and(Item::query()->count())->toBe($count + 1);
    $this->assertDatabaseHas('items', ['name' => 'New name']);
})->with(['body' => false, 'query' => true]);

it('creates a new item even when the resource already holds an item', function (): void {
    $item = createItem(1, 0);
    $this->resource->setItem($item);
    $name = $item->name;

    asAdmin()->postJson($this->resource->getRoute('crud.store'), ['name' => 'New name'])
        ->assertCreated();

    expect($item->fresh()->name)->toBe($name);
    $this->assertDatabaseHas('items', ['name' => 'New name']);
});

it('applies creation rules when a store request includes an identifier', function (): void {
    asAdmin()->postJson($this->moonShineUserResource->getRoute('crud.store'), [
        'resourceItem' => $this->adminUser->getKey(),
    ])->assertUnprocessable()->assertJsonValidationErrors('password');
});

it('checks the resource policy before returning a page structure', function (string $page, array $headers): void {
    $url = match ($page) {
        'index' => $this->resource->getIndexPageUrl(),
        'detail' => $this->resource->getDetailPageUrl(createItem(1, 0)->getKey()),
        'edit' => $this->resource->getFormPageUrl(createItem(1, 0)->getKey()),
    };

    asAdmin()->getJson($url, ['X-MS-Structure' => true] + $headers)->assertForbidden();
})->with([
    'index' => ['index', []],
    'index without states' => ['index', ['X-MS-Without-States' => true]],
    'detail without layout' => ['detail', ['X-MS-Without-Layout' => true]],
    'edit layout only' => ['edit', ['X-MS-Only-Layout' => true]],
]);

it('allows the create form structure when only creation is permitted', function (): void {
    asAdmin()->getJson($this->resource->getFormPageUrl(), ['X-MS-Structure' => true])
        ->assertOk()
        ->assertJson(['type' => 'FormPage']);
});
