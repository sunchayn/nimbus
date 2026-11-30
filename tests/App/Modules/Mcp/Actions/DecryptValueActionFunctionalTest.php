<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Mcp\Actions;

use __PHP_Incomplete_Class;
use Generator;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Encryption\Encrypter as LaravelEncrypter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Sunchayn\Nimbus\Modules\Mcp\Actions\DecryptValueAction;
use Sunchayn\Nimbus\Modules\Mcp\Exceptions\McpToolException;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(DecryptValueAction::class)]
class DecryptValueActionFunctionalTest extends TestCase
{
    public function test_it_decrypts_a_cookie(): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $prefix = CookieValuePrefix::create(
            'remember',
            $encrypter->getKey(),
        );

        $cookie = $encrypter->encrypt(
            $prefix.'42|token',
            false,
        );

        $action = resolve(DecryptValueAction::class);

        // Act

        $result = $action->execute(
            value: $cookie,
            kind: 'cookie',
            name: 'remember',
        );

        // Assert

        $this->assertSame(
            '42|token',
            $result->value,
        );
    }

    public function test_it_decrypts_a_payload(): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $action = resolve(DecryptValueAction::class);

        // Act

        $result = $action->execute(
            value: $encrypter->encrypt(['id' => 7]),
            kind: 'payload',
        );

        // Assert

        $this->assertSame(
            'payload',
            $result->kind,
        );

        $this->assertSame(
            ['id' => 7],
            $result->value,
        );
    }

    public function test_it_accepts_a_url_encoded_cookie(): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $prefix = CookieValuePrefix::create(
            'remember',
            $encrypter->getKey(),
        );

        $cookie = $encrypter->encrypt(
            $prefix.'42|token',
            false,
        );

        $action = resolve(DecryptValueAction::class);

        // Act

        $result = $action->execute(
            value: ' '.urlencode($cookie).' ',
            name: 'remember',
        );

        // Assert

        $this->assertSame(
            'cookie',
            $result->kind,
        );

        $this->assertSame(
            '42|token',
            $result->value,
        );
    }

    public function test_it_accepts_a_url_encoded_payload(): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $action = resolve(DecryptValueAction::class);

        // Act

        $result = $action->execute(
            value: ' '.urlencode($encrypter->encrypt(['id' => 7])).' ',
            kind: 'payload',
        );

        // Assert

        $this->assertSame(
            ['id' => 7],
            $result->value,
        );
    }

    public function test_it_removes_the_session_style_prefix_when_no_name_is_given(): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $prefix = CookieValuePrefix::create(
            'session',
            $encrypter->getKey(),
        );

        $action = resolve(DecryptValueAction::class);

        // Act

        $result = $action->execute(
            value: $encrypter->encrypt($prefix.'abc', false),
        );

        // Assert

        $this->assertSame(
            'abc',
            $result->value,
        );
    }

    public function test_it_keeps_a_prefix_made_for_another_cookie(): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $prefix = CookieValuePrefix::create(
            'theme',
            $encrypter->getKey(),
        );

        $action = resolve(DecryptValueAction::class);

        // Act

        $result = $action->execute(
            value: $encrypter->encrypt($prefix.'dark', false),
            name: 'other',
        );

        // Assert

        $this->assertSame(
            $prefix.'dark',
            $result->value,
        );
    }

    public function test_it_unwraps_a_serialized_cookie_value(): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $action = resolve(DecryptValueAction::class);

        // Act

        $result = $action->execute(
            value: $encrypter->encrypt('abc'),
        );

        // Assert

        $this->assertSame(
            'abc',
            $result->value,
        );
    }

    #[DataProvider('payloadStringProvider')]
    public function test_it_does_not_clean_a_serialized_payload_string(string $payload): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $action = resolve(DecryptValueAction::class);

        // Act

        $result = $action->execute(
            value: $encrypter->encrypt($payload),
            kind: 'payload',
        );

        // Assert

        $this->assertSame(
            $payload,
            $result->value,
        );
    }

    public function test_it_does_not_remove_a_prefix_from_a_raw_payload_string(): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $payload = str_repeat('a', 40).'|abc';

        $action = resolve(DecryptValueAction::class);

        // Act

        $result = $action->execute(
            value: $encrypter->encrypt($payload, false),
            kind: 'payload',
        );

        // Assert

        $this->assertSame(
            $payload,
            $result->value,
        );
    }

    public static function payloadStringProvider(): Generator
    {
        yield 'session style prefix' => [
            'payload' => str_repeat('a', 40).'|abc',
        ];

        yield 'serialized string' => [
            'payload' => 's:3:"abc";',
        ];
    }

    public function test_it_does_not_rebuild_objects_inside_a_payload(): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $action = resolve(DecryptValueAction::class);

        // Act

        $result = $action->execute(
            value: $encrypter->encrypt(['object' => new stdClass]),
            kind: 'payload',
        );

        // Assert

        $this->assertInstanceOf(
            __PHP_Incomplete_Class::class,
            $result->value['object'],
        );
    }

    public function test_it_fails_on_garbage(): void
    {
        // Arrange

        $action = resolve(DecryptValueAction::class);

        // Assert

        $this->expectException(McpToolException::class);
        $this->expectExceptionMessage('The value could not be decrypted.');

        // Act

        $action->execute(value: 'garbage');
    }

    public function test_it_rejects_an_unknown_kind(): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $action = resolve(DecryptValueAction::class);

        // Act

        try {
            $action->execute(
                value: $encrypter->encrypt('x', false),
                kind: 'session',
            );

            $this->fail('The action must fail.');
        } catch (McpToolException $mcpToolException) {
            // Assert

            $this->assertSame(
                McpToolException::INVALID_INPUT,
                $mcpToolException->errorCode,
            );

            $this->assertStringContainsString(
                'Unknown kind `session`.',
                $mcpToolException->getMessage(),
            );
        }
    }

    public function test_it_returns_the_whole_cookie_value_when_no_name_is_given(): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $action = resolve(DecryptValueAction::class);

        // Act

        $result = $action->execute(
            value: $encrypter->encrypt('prefix|value', false),
            kind: 'cookie',
        );

        // Assert

        $this->assertSame(
            'prefix|value',
            $result->value,
        );
    }

    public function test_it_returns_the_whole_cookie_value_when_it_has_no_prefix(): void
    {
        // Arrange

        $encrypter = resolve(Encrypter::class);

        $action = resolve(DecryptValueAction::class);

        // Act

        $result = $action->execute(
            value: $encrypter->encrypt('plain', false),
            kind: 'cookie',
            name: 'remember',
        );

        // Assert

        $this->assertSame(
            'plain',
            $result->value,
        );
    }

    public function test_it_fails_when_the_decrypted_value_is_not_a_string(): void
    {
        // Arrange

        $encrypterMock = $this->mock(LaravelEncrypter::class);

        $encrypterMock
            ->shouldReceive('decrypt')
            ->andReturn(['not', 'a', 'string']);

        $action = resolve(DecryptValueAction::class);

        // Assert

        $this->expectException(McpToolException::class);

        // Act

        $action->execute(value: 'anything');
    }
}
