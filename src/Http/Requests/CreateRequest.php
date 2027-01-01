<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CreateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route middleware and the sealed token authorise.
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:16384'],
            'name'  => ['required', 'string', 'max:1024'],
            'size'  => ['required', 'integer', 'min:1'],
            'type'  => ['required', 'string', 'max:255'],
        ];
    }
}
