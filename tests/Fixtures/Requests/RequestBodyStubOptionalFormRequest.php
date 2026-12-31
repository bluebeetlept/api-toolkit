<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RequestBodyStubOptionalFormRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string'],
            'address' => ['sometimes', 'required', 'array'],
            'address.city' => ['required', 'string'],
        ];
    }
}
