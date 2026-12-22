<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Resources;

use BlueBeetle\ApiToolkit\Resources\Resource;

final class SchemaStubPriceResource extends Resource
{
    protected string $type = 'prices';

    public function resolveId($model): string
    {
        return (string) $model;
    }

    public function attributes(int $cents): array
    {
        return ['cents' => $cents];
    }

    public function schema(): array
    {
        return ['cents' => 'integer'];
    }
}
