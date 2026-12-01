<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Http\Api\Routes\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IgnoreRouteRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'ignore' => ['required', 'string'],
        ];
    }
}
