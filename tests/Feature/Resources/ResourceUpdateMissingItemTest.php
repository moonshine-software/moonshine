<?php

declare(strict_types=1);

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use MoonShine\Laravel\Http\Controllers\CrudController;
use MoonShine\Laravel\Http\Requests\Resources\UpdateFormRequest;
use MoonShine\Laravel\Models\MoonshineUser;
use MoonShine\Tests\Fixtures\Models\Item;
use MoonShine\Tests\Fixtures\Resources\TestResource;
use MoonShine\Support\Enums\Action;
use MoonShine\Support\ListOf;
use MoonShine\UI\Fields\Text;

uses()->group('resources-feature');

mutates(CrudController::class, UpdateFormRequest::class);

class UpdateMissingItemResource extends TestResource
{
    protected function modifyItemQueryBuilder(Builder $builder): Builder
    {
        return $builder->where('name', '!=', 'Hidden');
    }
}

class UpdateMissingScopedItem extends Item
{
    protected $table = 'items';

    protected static function booted(): void
    {
        static::addGlobalScope('visible', static fn (Builder $query) => $query->where('name', '!=', 'Hidden'));
    }
}

class UpdateMissingItemPolicy
{
    public function update(MoonshineUser $user, Item $item): bool
    {
        return $item->name !== 'Protected';
    }
}

class UpdateMissingPolicyResource extends TestResource
{
    protected bool $withPolicy = true;
}

class UpdateDisabledResource extends TestResource
{
    protected function activeActions(): ListOf
    {
        return parent::activeActions()->except(Action::UPDATE);
    }
}

beforeEach(function (): void {
    $this->visible = createItem(countComments: 0);
    $this->hidden = createItem(countComments: 0);
    $this->hidden->update(['name' => 'Hidden']);

    $this->resource = app(UpdateMissingItemResource::class)
        ->setTestModel(Item::class)
        ->setTestFields([Text::make('Name', 'name')]);

    $this->moonshineCore->resources([$this->resource]);
});

dataset('unreachable items', [
    'missing' => fn (): int => Item::query()->max('id') + 100,
    'hidden by modifyItemQueryBuilder' => fn (): int => $this->hidden->getKey(),
]);

it('does not create a record when updating an unreachable item', function (int $id): void {
    $count = Item::query()->count();

    asAdmin()
        ->put($this->resource->getRoute('crud.update', $id), ['name' => 'Created'])
        ->assertNotFound();

    expect(Item::query()->count())->toBe($count)
        ->and(Item::query()->where('name', 'Created')->exists())->toBeFalse()
        ->and($this->hidden->refresh()->name)->toBe('Hidden');
})->with('unreachable items');

it('still updates a reachable item', function (): void {
    $count = Item::query()->count();

    asAdmin()
        ->put($this->resource->getRoute('crud.update', $this->visible->getKey()), ['name' => 'Updated'])
        ->assertRedirect();

    expect(Item::query()->count())->toBe($count)
        ->and($this->visible->refresh()->name)->toBe('Updated');
});

it('returns 404 for an unreachable item in a precognitive request', function (int $id): void {
    $count = Item::query()->count();

    asAdmin()
        ->withHeaders(['Precognition' => 'true'])
        ->putJson($this->resource->getRoute('crud.update', $id), ['name' => 'Created'])
        ->assertNotFound();

    expect(Item::query()->count())->toBe($count);
})->with('unreachable items');

it('returns 404 for an item hidden by a global scope', function (): void {
    $resource = app(TestResource::class)
        ->setTestModel(UpdateMissingScopedItem::class)
        ->setTestFields([Text::make('Name', 'name')]);
    $this->moonshineCore->resources([$resource]);
    $count = Item::query()->count();

    asAdmin()
        ->put($resource->getRoute('crud.update', $this->hidden->getKey()), ['name' => 'Created'])
        ->assertNotFound();

    expect(Item::query()->count())->toBe($count)
        ->and($this->hidden->refresh()->name)->toBe('Hidden');
});

it('passes the found item to the update policy', function (): void {
    Gate::policy(Item::class, UpdateMissingItemPolicy::class);
    $resource = app(UpdateMissingPolicyResource::class)
        ->setTestModel(Item::class)
        ->setTestFields([Text::make('Name', 'name')]);
    $this->moonshineCore->resources([$resource]);
    $protected = createItem(countComments: 0);
    $protected->update(['name' => 'Protected']);
    $count = Item::query()->count();

    asAdmin()
        ->put($resource->getRoute('crud.update', Item::query()->max('id') + 100), ['name' => 'Created'])
        ->assertNotFound();

    asAdmin()
        ->put($resource->getRoute('crud.update', $protected->getKey()), ['name' => 'Changed'])
        ->assertForbidden();

    asAdmin()
        ->put($resource->getRoute('crud.update', $this->visible->getKey()), ['name' => 'Allowed'])
        ->assertRedirect();

    expect(Item::query()->count())->toBe($count)
        ->and($protected->refresh()->name)->toBe('Protected')
        ->and($this->visible->refresh()->name)->toBe('Allowed');
});

it('does not save an instance already cached on the resource', function (int $id): void {
    $count = Item::query()->count();
    // e.g. a form hook resolved getItemOrInstance() before authorization
    $this->resource->setItem(new Item());

    asAdmin()
        ->put($this->resource->getRoute('crud.update', $id), ['name' => 'Created'])
        ->assertNotFound();

    expect(Item::query()->count())->toBe($count);
})->with('unreachable items');

it('updates the fresh item, not an instance already cached on the resource', function (): void {
    $count = Item::query()->count();
    $this->resource->setItem(new Item());

    asAdmin()
        ->put($this->resource->getRoute('crud.update', $this->visible->getKey()), ['name' => 'Updated'])
        ->assertRedirect();

    expect(Item::query()->count())->toBe($count)
        ->and($this->visible->refresh()->name)->toBe('Updated');
});

it('returns 403 when updates are disabled, whether the item exists or not', function (): void {
    $resource = app(UpdateDisabledResource::class)
        ->setTestModel(Item::class)
        ->setTestFields([Text::make('Name', 'name')]);
    $this->moonshineCore->resources([$resource]);
    $count = Item::query()->count();

    asAdmin()
        ->put($resource->getRoute('crud.update', Item::query()->max('id') + 100), ['name' => 'Created'])
        ->assertForbidden();

    asAdmin()
        ->put($resource->getRoute('crud.update', $this->visible->getKey()), ['name' => 'Changed'])
        ->assertForbidden();

    expect(Item::query()->count())->toBe($count)
        ->and($this->visible->refresh()->name)->not->toBe('Changed');
});
