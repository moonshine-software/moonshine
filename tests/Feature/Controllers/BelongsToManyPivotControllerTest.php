<?php

declare(strict_types=1);

use MoonShine\Laravel\Fields\Relationships\BelongsToMany;
use MoonShine\Laravel\Http\Controllers\BelongsToManyPivotController;
use MoonShine\Laravel\Http\Requests\Relations\BelongsToManyPivotRequest;
use MoonShine\Laravel\Models\MoonshineUser;
use MoonShine\Support\Enums\PageType;
use MoonShine\Tests\Fixtures\Models\Category;
use MoonShine\Tests\Fixtures\Models\CustomPivotItem;
use MoonShine\Tests\Fixtures\Models\Item;
use MoonShine\Tests\Fixtures\Resources\TestCategoryResource;
use MoonShine\Tests\Fixtures\Resources\TestReadOnlyResource;
use MoonShine\Tests\Fixtures\Resources\TestResource;
use MoonShine\Tests\Fixtures\Resources\TestResourceBuilder;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Text;

uses()->group('belongs-to-many-pivot-controller');
uses()->group('resources-policies');

mutates(BelongsToManyPivotController::class, BelongsToManyPivotRequest::class);

beforeEach(function (): void {
    $this->item = createItem();
    $this->category = Category::factory()->create();

    $this->resource = TestResourceBuilder::new(Item::class)
        ->setTestFields([
            ID::make(),
            Text::make('Name', 'name'),
            BelongsToMany::make('Categories', resource: TestCategoryResource::class)
                ->pivotModalMode()
                ->fields([
                    Text::make('Pivot 1', 'pivot_1'),
                ]),
        ])
        ->setTestPolicy(true);
});

it('stores belongs to many pivot records when update policy allows it', function (): void {
    asAdmin()
        ->post($this->moonshineCore->getRouter()->to('belongs-to-many-pivot.store', [
            'pageUri' => PageType::FORM->value,
            'resourceUri' => $this->resource->getUriKey(),
            'resourceItem' => $this->item->getKey(),
            '_relation' => 'categories',
            '_key' => $this->category->getKey(),
        ]), [
            'pivot_1' => 'allowed',
        ])
        ->assertOk();

    expect($this->item->categories()->whereKey($this->category->getKey())->exists())
        ->toBeTrue();

    expect($this->item->categories()->sole()->pivot->pivot_1)->toBe('allowed');
});

it('updates or deletes only the selected pivot record', function (string $method, string $route): void {
    $otherCategory = Category::factory()->create();
    $this->item->categories()->attach($this->category->getKey(), ['pivot_1' => 'original']);
    $this->item->categories()->attach($otherCategory->getKey(), ['pivot_1' => 'keep']);

    asAdmin()->{$method}($this->resource->getRoute($route, $this->item->getKey(), query: [
        'pageUri' => PageType::FORM->value,
        '_relation' => 'categories',
        '_key' => $this->category->getKey(),
    ]), ['pivot_1' => 'updated'])->assertOk();

    $related = $this->item->categories()->whereKey($this->category->getKey())->first();

    if ($method === 'put') {
        expect($related?->pivot->pivot_1)->toBe('updated');
    } else {
        expect($related)->toBeNull();
    }

    expect($this->item->categories()->whereKey($otherCategory->getKey())->sole()->pivot->pivot_1)->toBe('keep');
})->with([
    'update' => ['put', 'belongs-to-many-pivot.update'],
    'delete' => ['delete', 'belongs-to-many-pivot.destroy'],
]);

it('preserves existing pivot data when update policy denies a change', function (string $method, string $route): void {
    $this->item->categories()->attach($this->category->getKey(), ['pivot_1' => 'original']);
    MoonshineUser::query()->whereKey(1)->update(['name' => 'Policies test']);

    asAdmin()->{$method}($this->resource->getRoute($route, $this->item->getKey(), query: [
        'pageUri' => PageType::FORM->value,
        '_relation' => 'categories',
        '_key' => $this->category->getKey(),
    ]), ['pivot_1' => 'denied'])->assertForbidden();

    expect($this->item->categories()->sole()->pivot->pivot_1)->toBe('original');
})->with([
    'update' => ['put', 'belongs-to-many-pivot.update'],
    'delete' => ['delete', 'belongs-to-many-pivot.destroy'],
]);

it('rejects pivot changes when the update action is disabled', function (): void {
    $resource = app(TestReadOnlyResource::class)
        ->setTestModel(Item::class)
        ->setTestPolicy(false)
        ->setTestFields($this->resource->getFormFields()->all());
    $this->moonshineCore->resources([$resource]);

    asAdmin()->post($resource->getRoute('belongs-to-many-pivot.store', $this->item->getKey(), query: [
        'pageUri' => PageType::FORM->value,
        '_relation' => 'categories',
        '_key' => $this->category->getKey(),
    ]), ['pivot_1' => 'denied'])->assertForbidden();

    expect($this->item->categories()->exists())->toBeFalse();
});

it('rejects pivot changes without a related key', function (string $method, string $route): void {
    $this->item->categories()->attach($this->category->getKey(), ['pivot_1' => 'original']);

    asAdmin()->{$method}($this->resource->getRoute($route, $this->item->getKey(), query: [
        'pageUri' => PageType::FORM->value,
        '_relation' => 'categories',
    ]), ['pivot_1' => 'invalid'])->assertBadRequest();

    expect($this->item->categories()->sole()->pivot->pivot_1)->toBe('original');
})->with([
    'store' => ['post', 'belongs-to-many-pivot.store'],
    'update' => ['put', 'belongs-to-many-pivot.update'],
    'delete' => ['delete', 'belongs-to-many-pivot.destroy'],
]);

it('forbids belongs to many pivot mutation when update policy denies it', function (): void {
    MoonshineUser::query()->whereKey(1)->update([
        'name' => 'Policies test',
    ]);

    asAdmin()
        ->post($this->moonshineCore->getRouter()->to('belongs-to-many-pivot.store', [
            'pageUri' => PageType::FORM->value,
            'resourceUri' => $this->resource->getUriKey(),
            'resourceItem' => $this->item->getKey(),
            '_relation' => 'categories',
            '_key' => $this->category->getKey(),
        ]), [
            'pivot_1' => 'denied',
        ])
        ->assertForbidden();

    expect($this->item->categories()->whereKey($this->category->getKey())->exists())
        ->toBeFalse();
});

it('applies pivot field transformations before persisting the value', function (): void {
    $this->resource->setTestFields([
        BelongsToMany::make('Categories', resource: TestCategoryResource::class)->fields([
            Text::make('Pivot 1', 'pivot_1')->onApply(
                static fn (mixed $data, mixed $value): array => ['pivot_1' => strtoupper(trim($value))],
            ),
        ]),
    ]);

    asAdmin()->post($this->resource->getRoute('belongs-to-many-pivot.store', $this->item->getKey(), query: [
        'pageUri' => PageType::FORM->value,
        '_relation' => 'categories',
        '_key' => $this->category->getKey(),
    ]), ['pivot_1' => '  normalized  '])->assertOk();

    expect($this->item->categories()->sole()->pivot->pivot_1)->toBe('NORMALIZED');
});

function pivotRoute(TestResource $resource, Item $item, ?Category $category, string $action, ?int $pivot = null): string
{
    return $resource->getRoute("belongs-to-many-pivot.$action", $item->getKey(), query: [
        'pageUri' => PageType::FORM->value,
        '_relation' => 'categories',
        '_key' => $category?->getKey(),
        '_pivot' => $pivot,
    ]);
}

it('does not attach the same category twice unless deduplication is disabled', function (bool $deduplicate): void {
    $this->resource->setTestFields([
        BelongsToMany::make('Categories', resource: TestCategoryResource::class)
            ->pivotModalMode()
            ->deduplication($deduplicate)
            ->fields([Text::make('Pivot 1', 'pivot_1')]),
    ]);
    $this->item->categories()->attach($this->category, ['pivot_1' => 'original']);

    asAdmin()->post(pivotRoute($this->resource, $this->item, $this->category, 'store'), ['pivot_1' => 'new'])
        ->assertStatus($deduplicate ? 409 : 200)
        ->assertJsonPath('message', $deduplicate
            ? __('validation.unique', ['attribute' => 'Category'])
            : __('moonshine::ui.saved'));

    expect($this->item->categories()->newPivotQuery()->orderBy('id')->pluck('pivot_1')->all())
        ->toBe($deduplicate ? ['original'] : ['original', 'new']);
})->with([true, false]);

it('rejects ambiguous attachments without selecting or changing any row', function (string $method, string $action): void {
    foreach (['first', 'second'] as $value) {
        $this->item->categories()->attach($this->category, ['pivot_1' => $value]);
    }

    asAdmin()->{$method}(pivotRoute($this->resource, $this->item, $this->category, $action))
        ->assertStatus(409);

    expect($this->item->categories()->newPivotQuery()->orderBy('id')->pluck('pivot_1')->all())
        ->toBe(['first', 'second']);
})->with([['get', 'form'], ['get', 'list'], ['put', 'update'], ['delete', 'destroy']]);

it('rejects an ambiguous edit even if only one row would change', function (): void {
    $this->item->categories()->attach($this->category, ['pivot_1' => 'first']);
    $this->item->categories()->attach($this->category, ['pivot_1' => 'second']);

    asAdmin()->put(pivotRoute($this->resource, $this->item, $this->category, 'update'), ['pivot_1' => 'first'])
        ->assertStatus(409);

    expect($this->item->categories()->newPivotQuery()->orderBy('id')->pluck('pivot_1')->all())
        ->toBe(['first', 'second']);
});

it('targets one repeated attachment by its pivot key and custom accessor', function (string $method, string $action): void {
    $this->resource->setTestModel(CustomPivotItem::class)->setTestPolicy(false);
    foreach (['first', 'second'] as $value) {
        $this->item->categories()->attach($this->category, ['pivot_1' => $value]);
    }
    $id = $this->item->categories()->newPivotQuery()->max('id');
    $url = pivotRoute($this->resource, $this->item, $this->category, $action, $id);
    $response = asAdmin()->{$method}($url, ['pivot_1' => 'changed'])->assertOk();

    if ($method === 'get') {
        $response->assertSee($action === 'form' ? 'value="second"' : 'second', false)
            ->assertSee('_pivot=' . $id, false);

        return;
    }

    $response->assertJsonPath('message', __($method === 'put' ? 'moonshine::ui.saved' : 'moonshine::ui.deleted'));
    expect($this->item->categories()->newPivotQuery()->orderBy('id')->pluck('pivot_1')->all())
        ->toBe($method === 'put' ? ['first', 'changed'] : ['first']);
})->with([['get', 'form'], ['get', 'list'], ['put', 'update'], ['delete', 'destroy']]);

it('does not fall back to another attachment for a stale pivot key', function (string $method, string $action): void {
    $this->resource->setTestModel(CustomPivotItem::class)->setTestPolicy(false);
    $this->item->categories()->attach($this->category, ['pivot_1' => 'keep']);
    $other = createItem();
    $other->categories()->attach($this->category);
    $id = $other->categories()->newPivotQuery()->value('id');

    asAdmin()->{$method}(pivotRoute($this->resource, $this->item, $this->category, $action, $id))
        ->assertNotFound();

    expect($this->item->categories()->sole()->pivot->pivot_1)->toBe('keep')
        ->and($other->categories()->count())->toBe(1);
})->with([['get', 'form'], ['put', 'update'], ['delete', 'destroy']]);

it('respects option label escaping in the pivot list and edit form', function (string $action, bool $escape): void {
    $this->resource->setTestFields([
        BelongsToMany::make('Categories', resource: TestCategoryResource::class)
            ->pivotModalMode()
            ->escapeOptionLabels($escape)
            ->fields([Text::make('Pivot 1', 'pivot_1')]),
    ]);
    $label = '<b>Arts & Crafts</b>';
    $this->category->update(['name' => $label]);
    $this->item->categories()->attach($this->category);

    asAdmin()->get(pivotRoute($this->resource, $this->item, $this->category, $action))
        ->assertOk()
        ->assertSee($escape ? e($label) : $label, false)
        ->assertDontSee($escape ? $label : e($label), false);
})->with(['list', 'form'])->with([true, false]);

it('includes the loaded pivot key on both actions for tables and cards', function (bool $cards): void {
    $field = BelongsToMany::make(
        'Categories',
        formatted: static fn (Category $category): string => "<i>$category->name</i>",
        resource: TestCategoryResource::class,
    )->deduplication(false)->fields([Text::make('Pivot 1', 'pivot_1')]);

    $this->resource->setTestModel(CustomPivotItem::class)->setTestPolicy(false)->setTestFields([
        $cards ? $field->pivotCardsMode() : $field->pivotModalMode(),
    ]);

    $this->category->update(['name' => 'Music']);
    foreach (['first', 'second'] as $value) {
        $this->item->categories()->attach($this->category, ['pivot_1' => $value]);
    }

    $response = asAdmin()->get(pivotRoute($this->resource, $this->item, null, 'list'))
        ->assertOk()
        ->assertSee('<i>Music</i>')
        ->assertDontSee('<i>Music</i>', false);

    $ids = $this->item->categories()->newPivotQuery()->pluck('id');
    asAdmin()->get(pivotRoute($this->resource, $this->item, $this->category, 'form', $ids->first()))
        ->assertOk()
        ->assertSee('<i>Music</i>')
        ->assertSee($cards ? 'cards_updated:belongs_to_many_categories' : 'table_updated:belongs_to_many_categories');

    foreach ($ids as $id) {
        expect(substr_count($response->getContent(), '_pivot=' . $id))->toBeGreaterThanOrEqual(2);
    }
})->with([false, true]);

it('submits the correct pivot action and only resets the create form', function (bool $update): void {
    $this->resource->setTestModel(CustomPivotItem::class)->setTestPolicy(false);
    $this->item->categories()->attach($this->category);
    $category = $update ? $this->category : null;
    $id = $update ? $this->item->categories()->newPivotQuery()->value('id') : null;
    $action = pivotRoute($this->resource, $this->item, $category, $update ? 'update' : 'store', $id);
    $name = 'pivot-form-test-category-resource-' . ($category?->getKey() ?? 'create');
    $events = 'table_updated:belongs_to_many_categories' . ($update ? '' : ",form_reset:$name");

    asAdmin()->get(pivotRoute($this->resource, $this->item, $category, 'form', $id))
        ->assertOk()
        ->assertSee('action="' . $action . '"', false)
        ->assertSee('data-component="' . $name . '"', false)
        ->assertSee("async(`$events`", false);
})->with(['edit' => true, 'create' => false]);

it('does not accept a pivot key that the relation does not expose', function (): void {
    $this->item->categories()->attach($this->category);
    $id = $this->item->categories()->newPivotQuery()->value('id');

    asAdmin()->delete(pivotRoute($this->resource, $this->item, $this->category, 'destroy', $id))
        ->assertNotFound();

    expect($this->item->categories()->count())->toBe(1);
});

it('returns an empty row when the requested attachment has been removed', function (): void {
    $this->resource->setTestModel(CustomPivotItem::class)->setTestPolicy(false);
    $this->item->categories()->attach($this->category);
    $id = $this->item->categories()->newPivotQuery()->value('id');
    $this->item->categories()->detach($this->category);

    asAdmin()->get(pivotRoute($this->resource, $this->item, $this->category, 'list', $id))
        ->assertOk()
        ->assertContent('');
});
