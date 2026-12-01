<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Routes\Actions\Stubs;

use Illuminate\Foundation\Http\FormRequest;

class ConstructorFormRequestStub extends FormRequest
{
    public function __construct(public string $needed)
    {
        parent::__construct();
    }

    public function rules(): array
    {
        return [
            'name' => 'required',
        ];
    }
}
