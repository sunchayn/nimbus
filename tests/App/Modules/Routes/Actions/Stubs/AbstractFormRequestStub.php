<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Routes\Actions\Stubs;

use Illuminate\Foundation\Http\FormRequest;

abstract class AbstractFormRequestStub extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required',
        ];
    }
}
