<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Resources;

use BlueBeetle\ApiToolkit\OpenApi\Schema;
use BlueBeetle\ApiToolkit\Resources\Resource;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Enums\OpenApiStubStatus;
use BlueBeetle\ApiToolkit\Tests\Fixtures\Models\Product;

final class SchemaStubProductResource extends Resource
{
    protected string $type = 'products';

    public function attributes(Product $product): array
    {
        return [
            'name' => $product->name,
            'status' => $product->status,
            'price' => SchemaStubPriceResource::make($product->price_in_cents),
            'old_price' => null,
            'names' => ['en' => $product->name],
            'sizes' => [['label' => 'L', 'width' => 1.5]],
        ];
    }

    public function relationships(): array
    {
        return [
            'category' => SchemaStubCategoryResource::class,
            'tags' => TagResource::class,
        ];
    }

    public function schema(): array
    {
        return [
            'name' => 'string',
            'status' => '?'.OpenApiStubStatus::class,
            'price' => SchemaStubPriceResource::class,
            'old_price' => '?'.SchemaStubPriceResource::class,
            'names' => Schema::nullable(Schema::mapOf('string')),
            'sizes' => Schema::listOf(Schema::object(['label' => 'string', 'width' => '?number'])),
        ];
    }
}
