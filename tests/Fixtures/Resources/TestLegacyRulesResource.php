<?php

declare(strict_types=1);

namespace MoonShine\Tests\Fixtures\Resources;

use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;

/**
 * A resource that still declares validation rules the MoonShine 4 way.
 */
class TestLegacyRulesResource extends TestResource
{
    protected function rules(DataWrapperContract $item): array
    {
        return ['name' => ['required', 'max:3']];
    }
}
