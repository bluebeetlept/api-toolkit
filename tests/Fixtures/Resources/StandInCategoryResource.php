<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Resources;

use BlueBeetle\ApiToolkit\OpenApi\Schema;
use BlueBeetle\ApiToolkit\Resources\Resource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Category;

final class StandInCategoryResource extends Resource
{
    public function attributes(Category $category): array
    {
        return [
            'name' => $category->name,
            'product_names' => $category->products->pluck('name')->all(),
            'settings' => [],
            'names' => [],
        ];
    }

    public function with(): array
    {
        return ['products'];
    }

    public function schema(): array
    {
        return [
            'name' => 'string',
            'product_names' => Schema::listOf('string'),
            'settings' => 'object',
            'names' => Schema::nullable(Schema::mapOf('string')),
        ];
    }
}
