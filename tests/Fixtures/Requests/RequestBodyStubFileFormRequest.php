<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Requests;

use BlueBeetle\ApiToolkit\Http\Requests\FormRequest;

class RequestBodyStubFileFormRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'photos' => ['required', 'array', 'max:4'],
            'photos.*' => ['image', 'max:10240'],
            'caption' => ['string', 'max:100'],
        ];
    }
}
