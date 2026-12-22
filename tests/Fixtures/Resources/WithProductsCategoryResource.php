<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Resources;

use BlueBeetle\ApiToolkit\Resources\Resource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Category;
use Illuminate\Database\Eloquent\Relations\Relation;

final class WithProductsCategoryResource extends Resource
{
    protected string $model = Category::class;

    public function attributes(Category $category): array
    {
        return ['active_codes' => $category->products->pluck('code')->all()];
    }

    public function with(): array
    {
        return ['products' => static fn (Relation $query): Relation => $query->where('status', 'active')];
    }
}
