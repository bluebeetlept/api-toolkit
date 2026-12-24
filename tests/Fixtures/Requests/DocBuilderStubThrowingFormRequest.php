<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Requests;

use Illuminate\Foundation\Http\FormRequest;
use RuntimeException;

class DocBuilderStubThrowingFormRequest extends FormRequest
{
    public function rules(): array
    {
        throw new RuntimeException('Cannot instantiate');
    }
}
