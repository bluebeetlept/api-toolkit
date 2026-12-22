<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Resources;

use BlueBeetle\ApiToolkit\Resources\Resource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Category;

final class SchemaStubCategoryResource extends Resource
{
    public function attributes(Category $category): array
    {
        return ['name' => $category->name];
    }

    public function relationships(): array
    {
        return ['products' => SchemaStubProductResource::class];
    }

    public function schema(): array
    {
        return ['name' => 'string'];
    }
}
