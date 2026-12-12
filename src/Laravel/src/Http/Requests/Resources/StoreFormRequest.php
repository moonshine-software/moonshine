<?php

declare(strict_types=1);

namespace MoonShine\Laravel\Http\Requests\Resources;

use MoonShine\Core\Exceptions\ResourceException;
use MoonShine\Crud\Contracts\Page\FormPageContract;
use MoonShine\Crud\Resources\CrudResource;
use MoonShine\Laravel\Http\Requests\MoonShineFormRequest;
use MoonShine\Support\Enums\Ability;
use MoonShine\Support\Enums\Action;
use Throwable;

final class StoreFormRequest extends MoonShineFormRequest
{
    protected function prepareForValidation(): void
    {
        // A relationship form may carry a parent ID, but store always validates a new item.
        $this->getResource()?->setItemID(false)->setItem(null);

        parent::prepareForValidation();
    }

    /**
     * @throws ResourceException
     * @throws Throwable
     */
    public function authorize(): bool
    {
        $this->beforeResourceAuthorization();

        $resource = $this->getResource();

        if (\is_null($resource)) {
            return false;
        }

        if (! $resource->hasAction(Action::CREATE)) {
            return false;
        }

        return $resource->can(Ability::CREATE);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if (! $this->getResource() instanceof CrudResource || ! $this->getResource()->getFormPage() instanceof FormPageContract) {
            return [];
        }

        return $this->getResource()->getFormPage()->getRules();
    }
}
