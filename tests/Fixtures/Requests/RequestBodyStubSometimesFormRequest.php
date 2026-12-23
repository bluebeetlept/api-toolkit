<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RequestBodyStubSometimesFormRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string'],
            'code' => ['required', 'string'],
            'tags' => ['present', 'array'],
            'address' => ['sometimes', 'required', 'array'],
            'address.city' => ['required', 'string'],
            'address.street' => ['sometimes', 'required', 'string'],
        ];
    }
}
