<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Routes\Actions\Stubs;

use Illuminate\Foundation\Http\FormRequest;
use RuntimeException;

class ThrowingFormRequestStub extends FormRequest
{
    public function rules(): array
    {
        throw new RuntimeException('The rules need a context.');
    }
}
