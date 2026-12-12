<?php

declare(strict_types=1);

namespace MoonShine\Laravel\Http\Controllers;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany as BelongsToManyRelation;
use MoonShine\Contracts\Core\DependencyInjection\FieldsContract;
use MoonShine\Contracts\UI\FieldContract;
use MoonShine\Contracts\UI\FormBuilderContract;
use MoonShine\Contracts\UI\TableBuilderContract;
use MoonShine\Crud\JsonResponse;
use MoonShine\Laravel\Exceptions\ModelRelationFieldException;
use MoonShine\Laravel\Fields\Relationships\BelongsToMany;
use MoonShine\Laravel\Http\Requests\Relations\BelongsToManyPivotRequest;
use MoonShine\Laravel\Http\Requests\Relations\RelationModelFieldRequest;
use MoonShine\Laravel\Resources\ModelResource;
use MoonShine\Support\AlpineJs;
use MoonShine\Support\DisplayHtml;
use MoonShine\Support\Enums\FormMethod;
use MoonShine\Support\Enums\JsEvent;
use MoonShine\Support\Enums\ToastType;
use MoonShine\UI\Components\FormBuilder;
use MoonShine\UI\Fields\Hidden;
use MoonShine\UI\Fields\Preview;
use MoonShine\UI\Fields\Select;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class BelongsToManyPivotController extends MoonShineController
{
    /**
     * @throws Throwable
     */
    public function formComponent(RelationModelFieldRequest $request): string
    {
        $parent = $request->getResourceOrFail()->getItemOrInstance();

        /** @var null|BelongsToMany $field */
        $field = $request->getPageField(BelongsToMany::class);

        if ($field === null) {
            throw ModelRelationFieldException::notFound();
        }

        /** @var ModelResource $resource */
        $resource = $field->getResourceOrFail();

        $relatedKey = $request->string('_key')->value();
        $update = filled($relatedKey);

        $field->fillCast($parent, $request->getResourceOrFail()->getCaster());

        $pivotKey = null;

        if ($update) {
            $relation = $field->getRelationFor($parent);
            $pivotKey = $this->scopePivot($relation, $request);
            $item = $this->findPivotItem($relation, $relatedKey) ?? abort(Response::HTTP_NOT_FOUND);

            /** @var Model|null $pivot */
            $pivot = $item->getRelation($field->getPivotAs());
            $pivotData = $pivot?->toArray() ?? [];
        } else {
            $pivotData = [];
            $item = null;
        }

        /** @var ModelResource $parentResource */
        $parentResource = $request->getResourceOrFail();
        $parentPage = $request->getPage();

        $action = $parentResource->getRoute(
            $update ? 'belongs-to-many-pivot.update' : 'belongs-to-many-pivot.store',
            $parentResource->getCaster()->cast($parent),
            query: [
                'pageUri' => $parentPage->getUriKey(),
                '_relation' => $field->getRelationName(),
                '_key' => $relatedKey,
                '_pivot' => $pivotKey,
            ],
        );

        $getFields = function () use ($field, $item, $update): array {
            $fields = $field->getFields();

            $fields->onlyFields()->each(
                static fn (FieldContract $nestedFields): FieldContract
                    => $nestedFields
                    ->setParent($field),
            );

            return $fields
                ->when(
                    $update,
                    fn (FieldsContract $ctx)
                        => $ctx->prepend(Hidden::make('_method')->setValue('PUT'))->prepend(
                            Preview::make(
                                $field->getResourceColumnLabel(),
                            )->setValue(
                                $this->getRelatedLabel($field, $item),
                            ),
                        ),
                    fn (FieldsContract $ctx)
                        => $ctx->prepend(
                            $this->buildRelatedSelect($field),
                        ),
                )
                ->push(
                    Hidden::make('_relation_name')
                        ->setValue($field->getRelationName()),
                )
                ->all();
        };

        $formName = "pivot-form-{$resource->getUriKey()}-" . ($update ? $relatedKey : 'create');
        $tableName = $field->getTableComponentName();

        return (string)FormBuilder::make($action)
            ->fields($getFields)
            ->name($formName)
            ->when(
                $update,
                static fn (FormBuilderContract $form): FormBuilderContract
                    => $form
                    ->method(FormMethod::POST)
                    ->fillCast($pivotData, $resource->getCaster()),
            )
            ->async(events: array_filter([
                AlpineJs::event($field->getComponentEvent(), $tableName),
                $update ? null : AlpineJs::event(JsEvent::FORM_RESET, $formName),
            ]))
            ->submit(__('moonshine::ui.save'), ['class' => 'btn-primary']);
    }

    /**
     * @throws Throwable
     */
    private function buildRelatedSelect(BelongsToMany $field): Select
    {
        /** @var ModelResource $resource */
        $resource = $field->getResourceOrFail();
        $resourceColumn = $field->getResourceColumn();
        $relatedKeyName = $field->getRelatedKeyName();

        $select = Select::make(
            $field->getResourceColumnLabel(),
            '_key',
        )->required();

        if ($field->isAsyncSearch()) {
            return $select->async(
                url: $field->getAsyncSearchUrl(),
            )->searchable();
        }

        /** @var array<array-key, string> $options */
        $options = $resource
            ->getQuery()
            ->pluck($resourceColumn, $relatedKeyName)
            ->all();

        return $select->options($options)->searchable();
    }

    private function getRelatedLabel(BelongsToMany $field, ?Model $relatedItem): string
    {
        if (! $relatedItem instanceof Model) {
            return '';
        }

        $callback = $field->getFormattedValueCallback();

        $label = $callback instanceof Closure
            ? $callback($relatedItem, 0, $field)
            : data_get($relatedItem, $field->getResourceColumn(), '');

        return DisplayHtml::make($label, $field->isEscapeOptionLabels())->toHtml();
    }

    /**
     * @param BelongsToManyRelation<Model, Model> $relation
     */
    private function scopePivot(BelongsToManyRelation $relation, RelationModelFieldRequest $request): ?string
    {
        $pivotKey = $request->query('_pivot');

        if ($pivotKey === null) {
            return null;
        }

        $column = $relation->newPivot()->getKeyName();
        abort_unless(
            \is_string($pivotKey) && filled($pivotKey) && $relation->hasPivotColumn($column),
            Response::HTTP_NOT_FOUND,
        );

        $relation->wherePivot($column, $pivotKey);

        return $pivotKey;
    }

    /**
     * @param BelongsToManyRelation<Model, Model> $relation
     */
    private function findPivotItem(BelongsToManyRelation $relation, string $relatedKey): ?Model
    {
        $items = $relation->wherePivot($relation->getRelatedPivotKeyName(), $relatedKey)
            ->limit(2)
            ->get();

        abort_if($items->count() > 1, Response::HTTP_CONFLICT);

        return $items->first();
    }

    /**
     * @throws Throwable
     */
    public function store(BelongsToManyPivotRequest $request): JsonResponse
    {
        $parent = $request->getResourceOrFail()->getItemOrInstance();

        /** @var null|BelongsToMany $field */
        $field = $request->getPageField(BelongsToMany::class);

        if ($field === null) {
            throw ModelRelationFieldException::notFound();
        }

        $relatedKey = $request->string('_key')->value();

        if (blank($relatedKey)) {
            return $this->json(
                message: __('moonshine::ui.saved_error'),
                messageType: ToastType::ERROR,
                status: Response::HTTP_BAD_REQUEST,
            );
        }

        $relation = $field->getRelationFor($parent);

        return $relation->getQuery()->getConnection()->transaction(function () use ($request, $parent, $field, $relation, $relatedKey): JsonResponse {
            if ($field->isDeduplicate()) {
                // Serialize concurrent attaches even when the pivot table has no unique constraint.
                $parent->newModelQuery()->whereKey($parent->getKey())->lockForUpdate()->firstOrFail();

                if ($relation->newPivotStatementForId($relatedKey)->exists()) {
                    return $this->json(
                        message: __('validation.unique', ['attribute' => $field->getResourceColumnLabel()]),
                        messageType: ToastType::ERROR,
                        status: Response::HTTP_CONFLICT,
                    );
                }
            }

            $relation->attach($relatedKey, $this->extractPivotData($request, $field));

            return $this->json(message: __('moonshine::ui.saved'));
        });
    }

    /**
     * @throws Throwable
     */
    public function update(BelongsToManyPivotRequest $request): JsonResponse
    {
        return $this->changePivot($request, delete: false);
    }

    /**
     * @throws Throwable
     */
    public function destroy(BelongsToManyPivotRequest $request): JsonResponse
    {
        return $this->changePivot($request, delete: true);
    }

    /**
     * @throws Throwable
     */
    private function changePivot(BelongsToManyPivotRequest $request, bool $delete): JsonResponse
    {
        $parent = $request->getResourceOrFail()->getItemOrInstance();

        /** @var null|BelongsToMany $field */
        $field = $request->getPageField(BelongsToMany::class);

        if ($field === null) {
            throw ModelRelationFieldException::notFound();
        }

        $relatedKey = $request->string('_key')->value();

        if (blank($relatedKey)) {
            return $this->json(
                message: __('moonshine::ui.saved_error'),
                messageType: ToastType::ERROR,
                status: Response::HTTP_BAD_REQUEST,
            );
        }

        $relation = $field->getRelationFor($parent);
        $this->scopePivot($relation, $request);

        $relation->getQuery()->getConnection()->transaction(function () use ($request, $field, $relation, $relatedKey, $delete): void {
            // Older URLs and pivot tables without a primary key can only identify a unique pair.
            $rows = $relation->newPivotStatementForId($relatedKey)
                ->limit(2)
                ->lockForUpdate()
                ->get([$relation->getRelatedPivotKeyName()]);

            abort_if($rows->isEmpty(), Response::HTTP_NOT_FOUND);
            abort_if($rows->count() > 1, Response::HTTP_CONFLICT);

            $affected = $delete
                ? $relation->detach($relatedKey)
                : $relation->updateExistingPivot($relatedKey, $this->extractPivotData($request, $field));

            abort_if($affected > 1, Response::HTTP_CONFLICT);
        });

        return $this->json(
            message: __($delete ? 'moonshine::ui.deleted' : 'moonshine::ui.saved'),
        );
    }

    /**
     * @throws Throwable
     */
    public function listComponent(RelationModelFieldRequest $request): string
    {
        /** @var ModelResource $parentResource */
        $parentResource = $request->getResourceOrFail();

        /** @var array<string, mixed> $params */
        $params = $request->only($parentResource->getQueryParamsKeys());
        $parentResource->setQueryParams($params);

        $parentItem = $parentResource->getItemOrInstance();

        /** @var null|BelongsToMany $field */
        $field = $request->getPageField(BelongsToMany::class);

        if ($field === null) {
            throw ModelRelationFieldException::notFound();
        }

        $field->fillCast(
            $parentItem,
            $parentResource->getCaster(),
        );

        $value = $field->getComponent();

        if ($value instanceof TableBuilderContract && $request->filled('_key')) {
            // Reload through the parent relation so the row keeps its pivot data and action URLs.
            $relation = $field->getRelationFor($parentItem);
            $this->scopePivot($relation, $request);
            $item = $this->findPivotItem($relation, $request->string('_key')->value());

            return $item instanceof Model ? (string) $value->items([$item])->getRows()->first() : '';
        }

        return (string)$value;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractPivotData(RelationModelFieldRequest $request, BelongsToMany $field): array
    {
        $pivotData = [];

        foreach ($field->getFields()->onlyFields() as $pivotField) {
            $column = $pivotField->getColumn();
            $value = $request->input($column);

            if ($pivotField->isCanApply()) {
                $apply = $pivotField->apply(
                    static fn ($data): mixed => data_set($data, $column, $value),
                    $value,
                );

                $pivotData[$column] = data_get($apply, $column);
            } else {
                $pivotData[$column] = $value;
            }
        }

        return $pivotData;
    }
}
