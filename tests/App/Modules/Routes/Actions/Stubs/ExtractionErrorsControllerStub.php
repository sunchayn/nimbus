<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Routes\Actions\Stubs;

class ExtractionErrorsControllerStub
{
    public function abstractRequest(AbstractFormRequestStub $request): void {}

    public function constructorRequest(ConstructorFormRequestStub $request): void {}

    public function throwingRequest(ThrowingFormRequestStub $request): void {}

    public function plain(): void {}
}
