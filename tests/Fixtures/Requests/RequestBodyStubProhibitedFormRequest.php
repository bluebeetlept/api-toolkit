<?php

declare(strict_types = 1);

namespace BlueBeetle\ApiToolkit\Tests\Fixtures\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RequestBodyStubProhibitedFormRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'date' => ['prohibited'],
            'transport' => ['prohibited'],
            'transport.city' => ['nullable', 'string'],
            'supplier_id' => ['prohibited_if:kind,sale', 'string'],
            /*
             * The currency's id or ISO code.
             *
             * @type string|integer
             * @example EUR
             */
            'currency_id' => ['required', new CurrencyStubRule()],
            /*
             * @type string|integer
             */
            'tax_id' => ['nullable', new CurrencyStubRule()],
        ];
    }
}

class CurrencyStubRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
    }
}
