<?php

namespace Sunchayn\Nimbus\Tests\App\Modules\Relay\DataTransferObjects;

use Illuminate\Cookie\CookieValuePrefix;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\ResponseCookieData;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ResponseCookieData::class)]
class ResponseCookieDataFunctionalTest extends TestCase
{
    public function test_it_computes_decrypted_value(): void
    {
        // Arrange

        $prefix = fake()->word();

        $unencryptedValue = fake()->uuid();

        $rawValue = encrypt($prefix.$unencryptedValue, serialize: false);

        // Act

        $actual = new ResponseCookieData('foobar', rawValue: $rawValue, prefix: $prefix);

        // Assert

        $this->assertEquals(
            $unencryptedValue,
            invade($actual)->decryptedValue,
        );
    }

    public function test_it_coverts_to_array(): void
    {
        // Arrange

        $prefix = fake()->word();
        $unencryptedValue = fake()->uuid();
        $rawValue = base64_encode($unencryptedValue); // <- Dummy value.

        // Mocked so that the __constructor is not called. We want to pretend it is already constructed.
        $invadedInstance = invade(Mockery::mock(ResponseCookieData::class)->makePartial());
        $invadedInstance->key = $key = fake()->word();
        $invadedInstance->rawValue = $rawValue;
        $invadedInstance->decryptedValue = $unencryptedValue;
        $invadedInstance->prefix = $prefix;

        // Act

        $actual = $invadedInstance->toArray();

        // Assert

        $this->assertEquals(
            [
                'key' => $key,
                'value' => [
                    'raw' => $rawValue,
                    'decrypted' => $unencryptedValue,
                ],
            ],
            $actual,
        );
    }

    public function test_it_url_decodes_cookie_values(): void
    {
        // Arrange

        $encodedValue = urlencode('test value with spaces');

        // Act

        $cookie = ResponseCookieData::fromSetCookie(
            setCookieHeader: "testCookie={$encodedValue}; Path=/; HttpOnly",
            encryptionKey: app('encrypter')->getKey(),
            decrypt: true,
        );

        // Assert

        $this->assertEquals(
            expected: 'testCookie',
            actual: $cookie->key,
        );

        $this->assertEquals(
            expected: 'test value with spaces',
            actual: $cookie->toArray()['value']['raw'],
        );
    }

    #[TestWith([true, 'secret'])]
    #[TestWith([false, null])]
    public function test_it_decrypts_a_set_cookie_value_only_when_asked(bool $decrypt, ?string $expectedValue): void
    {
        // Arrange

        $encryptionKey = app('encrypter')->getKey();

        $encryptedValue = encrypt(
            CookieValuePrefix::create('session', $encryptionKey).'secret',
            serialize: false,
        );

        // Act

        $cookie = ResponseCookieData::fromSetCookie(
            setCookieHeader: "session={$encryptedValue}; Path=/",
            encryptionKey: $encryptionKey,
            decrypt: $decrypt,
        );

        // Assert

        $this->assertSame(
            expected: [
                'key' => 'session',
                'value' => [
                    'raw' => $encryptedValue,
                    'decrypted' => $expectedValue,
                ],
            ],
            actual: $cookie->toArray(),
        );
    }
}
