<?php

declare(strict_types=1);

use MoonShine\Crud\Concerns\Page\HasFormValidation;
use MoonShine\Crud\Exceptions\CrudResourceException;
use MoonShine\Laravel\Pages\Crud\DetailPage;
use MoonShine\Tests\Fixtures\Models\Item;
use MoonShine\Tests\Fixtures\Pages\TestIndexPage;
use MoonShine\Tests\Fixtures\Pages\TestValidationFormPage;
use MoonShine\Tests\Fixtures\Resources\TestLegacyRulesResource;
use MoonShine\Tests\Fixtures\Resources\TestResourceBuilder;
use MoonShine\UI\Fields\Text;

uses()->group('resources-feature');

mutates(HasFormValidation::class);

beforeEach(function (): void {
    $this->item = createItem(countComments: 0);
});

function legacyRulesResource(): TestLegacyRulesResource
{
    $resource = app(TestLegacyRulesResource::class)
        ->setTestModel(Item::class)
        ->setTestFields([Text::make('Name', 'name')->updateOnPreview()]);

    moonshine()->resources([$resource]);

    return $resource;
}

it('refuses to save when the resource still declares rules()', function (bool $create): void {
    $resource = legacyRulesResource();
    $count = Item::query()->count();
    $originalName = $this->item->name;
    $url = $resource->getRoute($create ? 'crud.store' : 'crud.update', $create ? null : $this->item->getKey());

    $this->withoutExceptionHandling();

    $client = asAdmin();

    expect(fn () => $create
        ? $client->post($url, ['name' => 'Too long'])
        : $client->put($url, ['name' => 'Too long']))
        ->toThrow(
            CrudResourceException::class,
            TestLegacyRulesResource::class . '::rules() is not used',
        );

    expect(Item::query()->count())->toBe($count)
        ->and($this->item->refresh()->name)->toBe($originalName);
})->with(['create' => true, 'update' => false]);

it('refuses to update a column when the resource still declares rules()', function (): void {
    $resource = legacyRulesResource();
    $originalName = $this->item->name;

    $this->withoutExceptionHandling();

    expect(fn () => asAdmin()->put(moonshine()->getRouter()->to('update-field.through-column', [
        'resourceItem' => $this->item->getKey(),
        'resourceUri' => $resource->getUriKey(),
        'field' => 'name',
        'value' => 'Too long',
    ])))->toThrow(CrudResourceException::class);

    expect($this->item->refresh()->name)->toBe($originalName);
});

it('reads validation rules from the form page', function (): void {
    $resource = TestResourceBuilder::new(Item::class)
        ->setTestFields([Text::make('Name', 'name')])
        ->setTestPages([TestIndexPage::class, TestValidationFormPage::class, DetailPage::class]);

    expect($resource->getFormPage()->getRules())
        ->toBe(['name' => ['required', 'string', 'max:10']]);
});

it('refuses a precognitive request when the resource still declares rules()', function (): void {
    $resource = legacyRulesResource();

    $this->withoutExceptionHandling();

    expect(fn () => asAdmin()
        ->withHeaders(['Precognition' => 'true'])
        ->putJson($resource->getRoute('crud.update', $this->item->getKey()), ['name' => 'Too long']))
        ->toThrow(CrudResourceException::class);
});

it('returns a server error instead of saving when exceptions are handled', function (): void {
    $resource = legacyRulesResource();
    $count = Item::query()->count();

    asAdmin()
        ->post($resource->getRoute('crud.store'), ['name' => 'Too long'])
        ->assertServerError();

    expect(Item::query()->count())->toBe($count);
});

it('validates and saves with rules declared on the form page', function (): void {
    $resource = TestResourceBuilder::new(Item::class)
        ->setTestFields([Text::make('Name', 'name')])
        ->setTestPages([TestIndexPage::class, TestValidationFormPage::class, DetailPage::class]);
    $count = Item::query()->count();

    asAdmin()
        ->post($resource->getRoute('crud.store'), ['name' => 'Too long name'])
        ->assertSessionHasErrors(['name'], errorBag: $resource->getUriKey());

    expect(Item::query()->count())->toBe($count);

    asAdmin()
        ->put($resource->getRoute('crud.update', $this->item->getKey()), ['name' => 'Valid'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($this->item->refresh()->name)->toBe('Valid');
});
