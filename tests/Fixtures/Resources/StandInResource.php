<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Resources;

use BlueBeetle\ApiToolkit\Resources\Resource;
use Illuminate\Database\Eloquent\Relations\Relation;

final class StandInResource extends Resource
{
    public function standsFor(): array
    {
        return ['category' => StandInCategoryResource::class];
    }

    public function with(): array
    {
        return ['category' => static fn (Relation $query): Relation => $query->where('name', '!=', 'Hidden')];
    }
}
