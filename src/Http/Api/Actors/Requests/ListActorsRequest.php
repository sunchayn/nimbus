<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Http\Api\Actors\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Magic\DataTransferObjects\ListActorsData;

class ListActorsRequest extends FormRequest
{
    /**
     * @return array<string, array<array-key, mixed>>
     */
    public function rules(): array
    {
        return [
            'guard' => ['sometimes', 'nullable', 'string', Rule::in(array_keys((array) config('auth.guards', [])))],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    public function toListActorsData(ActiveApplicationResolver $resolver): ListActorsData
    {
        $guard = $this->input('guard');
        $search = $this->input('q');

        return new ListActorsData(
            guard: is_string($guard) && $guard !== '' ? $guard : $resolver->getAuthGuard(),
            search: is_string($search) ? trim($search) : '',
        );
    }
}
