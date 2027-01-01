<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class BatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // The route middleware and the sealed token authorise.
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'token'   => ['required', 'string', 'max:16384'],
            'files'   => ['required', 'array', 'min:1', 'max:' . (int) config('laranail.multistorage.uploads.batch', 20)],
            'files.*' => ['required', 'file'],
        ];
    }
}
