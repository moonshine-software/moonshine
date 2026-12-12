<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use MoonShine\Core\TypeCasts\MixedDataWrapper;
use MoonShine\Laravel\Buttons\BelongsToManyPivotButton;
use MoonShine\Laravel\Fields\Relationships\BelongsToMany;
use MoonShine\Laravel\TypeCasts\ModelDataWrapper;
use MoonShine\Support\Enums\HttpMethod;
use MoonShine\Tests\Fixtures\Models\Category;
use MoonShine\Tests\Fixtures\Resources\TestCategoryResource;
use MoonShine\Tests\Fixtures\Resources\TestReadOnlyResource;
use MoonShine\Tests\Fixtures\Resources\TestResource;
use MoonShine\UI\Components\ActionButton;

uses()->group('model-relation-fields');
uses()->group('belongs-to-many-field');

mutates(BelongsToManyPivotButton::class);

beforeEach(function (): void {
    $this->item = createItem(countComments: 0);
    $this->category = Category::factory()->create();
    $this->parentResource = app(TestResource::class);
});

function belongsToManyPivotField(TestResource $parentResource, int|string $itemId, mixed $resource = TestCategoryResource::class): BelongsToMany
{
    return BelongsToMany::make('Categories', resource: $resource)
        ->nowOn(
            page: $parentResource->getFormPage(),
            resource: $parentResource,
            params: ['resourceItem' => $itemId],
        );
}

function belongsToManyPivotButtons(BelongsToMany $field): array
{
    return [
        'edit' => BelongsToManyPivotButton::for($field, update: true),
        'delete' => BelongsToManyPivotButton::delete($field),
    ];
}

it('targets the related key and the pivot key when loaded', function (bool $withPivotKey): void {
    if ($withPivotKey) {
        $this->item->categories()->attach($this->category);
        $this->category = $this->item->categories()->withPivot('id')->sole();
    }

    $field = belongsToManyPivotField($this->parentResource, $this->item->getKey());

    foreach (belongsToManyPivotButtons($field) as $type => $button) {
        $button->setData(new ModelDataWrapper($this->category));

        $route = $type === 'edit' ? 'belongs-to-many-pivot.form' : 'belongs-to-many-pivot.destroy';

        expect($button->isSee())->toBeTrue()
            ->and($button->getUrl())->toBe($this->parentResource->getRoute($route, $this->item->getKey(), [
                'pageUri' => $this->parentResource->getFormPage()->getUriKey(),
                '_relation' => 'categories',
                '_pivot' => $withPivotKey ? $this->category->pivot->getKey() : null,
                '_key' => $this->category->getKey(),
            ]));
    }
})->with([true, false]);

it('hides edit and delete buttons for a row without a key', function (?Category $category): void {
    $field = belongsToManyPivotField($this->parentResource, $this->item->getKey());

    foreach (belongsToManyPivotButtons($field) as $button) {
        $button->setData($category === null ? null : new ModelDataWrapper($category));

        expect($button->isSee())->toBeFalse();
    }
})->with([
    'no row' => null,
    'unsaved row' => fn (): Category => Category::factory()->make(),
]);

it('hides edit and delete buttons when the related resource disables these actions', function (): void {
    $resource = app(TestReadOnlyResource::class)->setTestModel(Category::class);
    $field = belongsToManyPivotField($this->parentResource, $this->item->getKey(), $resource);

    foreach (belongsToManyPivotButtons($field) as $button) {
        $button->setData(new ModelDataWrapper($this->category));

        expect($button->isSee())->toBeFalse();
    }
});

it('hides edit and delete buttons for a row that is not a model', function (): void {
    $field = belongsToManyPivotField($this->parentResource, $this->item->getKey());

    foreach (belongsToManyPivotButtons($field) as $button) {
        $button->setData(new MixedDataWrapper(['id' => $this->category->getKey()], $this->category->getKey()));

        expect($button->isSee())->toBeFalse();
    }
});

it('shows edit and delete buttons only when the user may change the row', function (bool $allowed): void {
    asAdmin();
    Gate::before(static fn (): bool => $allowed);

    $resource = app(TestCategoryResource::class)->setTestPolicy(true);
    $field = belongsToManyPivotField($this->parentResource, $this->item->getKey(), $resource);

    foreach (belongsToManyPivotButtons($field) as $button) {
        $button->setData(new ModelDataWrapper($this->category));

        expect($button->isSee())->toBe($allowed);
    }
})->with(['allowed' => true, 'denied' => false]);

it('deletes the pivot row with a confirmed request that refreshes the pivot table', function (): void {
    $field = belongsToManyPivotField($this->parentResource, $this->item->getKey());
    $button = BelongsToManyPivotButton::delete($field)->setData(new ModelDataWrapper($this->category));

    expect($button->getName())->toBe('belongs-to-many-pivot-categories-delete')
        ->and((string) $button->getModal())
        ->toContain('value="' . HttpMethod::DELETE->value . '" data-field-selector="_method"')
        ->toContain('async(`table_updated:belongs_to_many_categories`');
});

it('shows the add button only when the related resource allows creating', function (bool $canCreate): void {
    $relatedResource = $canCreate
        ? TestCategoryResource::class
        : app(TestReadOnlyResource::class)->setTestModel(Category::class);

    $field = belongsToManyPivotField($this->parentResource, $this->item->getKey(), $relatedResource);
    $button = BelongsToManyPivotButton::for($field);

    expect($button->isSee())->toBe($canCreate)
        ->and($button->getLabel())->toBe(__('moonshine::ui.add'))
        ->and($button->getIconValue())->toBe('plus')
        ->and($button->getName())->toBe('belongs-to-many-pivot-categories-create')
        ->and($button->getUrl())->toBe($this->parentResource->getRoute('belongs-to-many-pivot.form', $this->item->getKey(), [
            'pageUri' => $this->parentResource->getFormPage()->getUriKey(),
            '_relation' => 'categories',
            '_key' => null,
        ]))
        ->and($button->getModal()->toArray())->toMatchArray([
            'title' => __('moonshine::ui.create'),
        ]);
})->with(['allowed' => true, 'read only resource' => false]);

it('configures custom buttons passed instead of the default ones', function (): void {
    $field = belongsToManyPivotField($this->parentResource, $this->item->getKey());
    $edit = ActionButton::make('Change');
    $delete = ActionButton::make('Remove');

    expect(BelongsToManyPivotButton::for($field, update: true, button: $edit))->toBe($edit)
        ->and($edit->getName())->toBe('belongs-to-many-pivot-categories-edit')
        ->and($edit->getLabel())->toBe('Change')
        ->and(BelongsToManyPivotButton::delete($field, $delete))->toBe($delete)
        ->and($delete->getName())->toBe('belongs-to-many-pivot-categories-delete')
        ->and($delete->getLabel())->toBe('Remove')
        ->and(BelongsToManyPivotButton::delete($field)->getLabel())->toBe('');
});
