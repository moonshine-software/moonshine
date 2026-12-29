<?php

declare(strict_types=1);

namespace MoonShine\Laravel\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use MoonShine\Contracts\Core\DependencyInjection\FieldsContract;
use MoonShine\Contracts\UI\ComponentContract;
use MoonShine\Contracts\UI\FieldContract;
use MoonShine\Contracts\UI\FormBuilderContract;
use MoonShine\Contracts\UI\TableBuilderContract;
use MoonShine\Laravel\Collections\Fields;
use MoonShine\Laravel\Exceptions\ModelRelationFieldException;
use MoonShine\Laravel\Fields\Relationships\HasMany;
use MoonShine\Laravel\Fields\Relationships\ModelRelationField;
use MoonShine\Laravel\Fields\Relationships\MorphMany;
use MoonShine\Laravel\Http\Requests\Relations\RelationModelFieldRequest;
use MoonShine\Laravel\Resources\ModelResource;
use MoonShine\Support\AlpineJs;
use MoonShine\Support\Enums\JsEvent;
use MoonShine\UI\Components\FormBuilder;
use MoonShine\UI\Fields\Hidden;
use Throwable;

final class HasManyController extends MoonShineController
{
    /**
     * @throws Throwable
     */
    public function formComponent(RelationModelFieldRequest $request): string
    {
        /** @var Model $parent */
        $parent = $request->getResourceOrFail()->getItemOrInstance();

        /** @var null|HasMany|MorphMany $field */
        $field = $request->getPageField(HasMany::class);

        if ($field === null) {
            throw ModelRelationFieldException::notFound();
        }

        /** @var ModelResource $resource */
        $resource = $field->getResourceOrFail();

        $item = $resource
            ->stopGettingItemFromUrl()
            ->setItemID($request->has('_key') ? $request->string('_key')->value() : false)
            ->getItemOrInstance();

        $update = $item->getKey() !== null;
        $relation = $field->getRelationFor($parent);

        $field->fillCast($parent, $request->getResourceOrFail()->getCaster());

        $action = $update
            ? static fn (Model $data) => $resource->getRoute('crud.update', $resource->getCaster()->cast($data))
            : static fn (?Model $data) => $resource->getRoute('crud.store');

        $isAsync = $field->isAsync();

        $getFields = static function () use ($resource, $field, $parent, $update, $item): array {
            $fields = $resource->getFormFields();

            $fields->onlyFields()->each(
                static function (FieldContract $nestedFields) use ($field, $resource, $item): FieldContract {
                    $nestedFields->setParent($field);

                    if ($nestedFields instanceof ModelRelationField && $item->getKey() !== null) {
                        $nestedFields->nowOn(
                            page: $resource->getFormPage(),
                            resource: $resource,
                            params: ['resourceItem' => $item->getKey()],
                        );
                    }

                    return $nestedFields;
                }
            );

            $relation = $field->getRelation();

            if ($relation instanceof MorphOneOrMany) {
                $fields->push(Hidden::make($relation->getMorphType())->setValue($parent::class));
            }

            return $fields->when(
                $update,
                static fn (Fields $f) => $f->push(
                    Hidden::make('_method')->setValue('PUT'),
                )
            )
                ->push(
                    Hidden::make($relation?->getForeignKeyName())
                        ->setValue($parent->getKey())
                )
                ->push(
                    Hidden::make('_relation_name')
                        ->setValue($field->getRelationName())
                )
                ->all();
        };

        /** @var int|string|null $itemKey */
        $itemKey = $item->getKey();
        $formName = "{$resource->getUriKey()}-unique-" . ($itemKey ?? "create");
        $redirectRoute = $field->getRedirectAfter($parent);

        return (string) FormBuilder::make($action($item))
            ->fields($getFields)
            ->reactiveUrl(
                static fn (): string => moonshineRouter()
                    ->getEndpoints()
                    ->reactive(page: $resource->getFormPage(), resource: $resource, extra: ['key' => $item->getKey()])
            )
            ->name($formName)
            ->class("form-resource-{$resource->getUriKey()}-{$field->getRelationName()}")
            ->switchFormMode(
                $isAsync,
                array_filter([
                    $resource->getListEventName($field->getRelationName()),
                    $update ? null : AlpineJs::event(JsEvent::FORM_RESET, $formName),
                ])
            )
            ->when(
                $update,
                static fn (FormBuilderContract $form): FormBuilderContract => $form->fillCast(
                    $item,
                    $resource->getCaster()
                ),
                static fn (FormBuilderContract $form): FormBuilderContract => $form->fillCast(
                    array_filter([
                        $relation?->getForeignKeyName() => $parent?->getKey(),
                        ...$relation instanceof MorphOneOrMany
                            ? [$relation->getMorphType() => $parent->getMorphClass()]
                            : [],
                    ], static fn ($value): bool => filled($value)),
                    $resource->getCaster()
                )
            )
            ->submit(__('moonshine::ui.save'), ['class' => 'btn-primary'])
            ->onBeforeFieldsRender(static fn (FieldsContract $fields): FieldsContract => $fields->exceptElements(
                static fn (ComponentContract $element): bool => $element instanceof ModelRelationField
                    && $element->isToOne()
                    && $element->getColumn() === $relation->getForeignKeyName()
            ))
            ->buttons($field->getFormButtons())
            ->redirect($redirectRoute)
            ->when(
                ! $update && \is_null($redirectRoute),
                static fn (FormBuilderContract $form): FormBuilderContract => $form->withoutRedirect(),
            );
    }

    /**
     * @throws Throwable
     */
    public function listComponent(RelationModelFieldRequest $request): string
    {
        /* @var \MoonShine\Laravel\Resources\ModelResource $parentResource */
        $parentResource = $request->getResourceOrFail();

        /** @var array<string, mixed> $params */
        $params = $request->only($parentResource->getQueryParamsKeys());
        $parentResource->setQueryParams($params);

        $parentItem = $parentResource->getItemOrInstance();

        /**
         * @var ?HasMany $field
         */
        $field = $request->getPageField(HasMany::class);

        if ($field === null) {
            throw ModelRelationFieldException::notFound();
        }

        $field->fillCast(
            $parentItem,
            $parentResource->getCaster()
        );

        $value = $field->getComponent();

        if ($value instanceof TableBuilderContract && $request->filled('_key')) {
            $resource = $field->getResourceOrFail();

            // Keep the relationship and its filters, independent of the current page.
            $query = clone $resource->newQuery();

            if (! $query->offset(0)->whereKey($request->string('_key')->value())->exists()) {
                return '';
            }

            return (string) $this->responseWithTable($value, $resource);
        }

        return (string) $value;
    }
}
