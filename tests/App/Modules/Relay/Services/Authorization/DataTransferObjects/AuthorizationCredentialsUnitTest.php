<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Relay\Services\Authorization\DataTransferObjects;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\DataTransferObjects\AuthorizationCredentials;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Enums\AuthorizationTypeEnum;

#[CoversClass(AuthorizationCredentials::class)]
class AuthorizationCredentialsUnitTest extends TestCase
{
    public function test_it_constructs_none_state(): void
    {
        // Act

        $credentials = AuthorizationCredentials::none();

        // Assert

        $this->assertEquals(
            expected: AuthorizationTypeEnum::None,
            actual: $credentials->type,
        );

        $this->assertNull($credentials->value);
    }
}
