<?php

declare(strict_types=1);

use Illuminate\Contracts\Database\Eloquent\Builder;
use MoonShine\Laravel\Http\Controllers\CrudController;
use MoonShine\Laravel\Http\Requests\Resources\UpdateFormRequest;
use MoonShine\Tests\Fixtures\Models\Item;
use MoonShine\Tests\Fixtures\Resources\TestResource;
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
