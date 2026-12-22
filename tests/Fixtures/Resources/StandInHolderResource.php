<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Resources;

use BlueBeetle\ApiToolkit\Resources\Resource;

final class StandInHolderResource extends Resource
{
    protected string $type = 'holders';

    public function relationships(): array
    {
        return ['parent' => StandInResource::class];
    }
}
