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

final class UpdateFormRequest extends MoonShineFormRequest
{
    /**
     * @throws Throwable
     * @throws ResourceException
     */
    public function authorize(): bool
    {
        $this->beforeResourceAuthorization();

        $resource = $this->getResource();

        if (\is_null($resource)) {
            return false;
        }

        // Updates disabled: 403 whether the item exists or not
        if (! $resource->hasAction(Action::UPDATE)) {
            return false;
        }

        // A fresh scoped lookup, never a cached instance (a form hook may have cached a new one in
        // prepareForValidation): a missing or hidden item is 404, and the found item is reused by the
        // policy, the validation and the save
        $resource->setItem($resource->findItem(orFail: true)->getOriginal());

        return $resource->can(Ability::UPDATE);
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
