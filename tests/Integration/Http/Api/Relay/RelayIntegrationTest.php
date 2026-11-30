<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Api\Relay;

use Generator;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Http\Api\Relay\Controllers\NimbusRelayController;
use Sunchayn\Nimbus\Http\Api\Relay\Requests\NimbusRelayRequest;
use Sunchayn\Nimbus\Http\Api\Relay\Resources\RelayResponseResource;
use Sunchayn\Nimbus\Modules\Magic\DataTransferObjects\InsightData;
use Sunchayn\Nimbus\Modules\Relay\Actions\RequestRelayAction;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\DownloadResponseBodyData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\PrintableResponseBodyData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RelayedRequestResponseData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RequestRelayData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\ResponseCookieData;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Enums\AuthorizationTypeEnum;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(NimbusRelayController::class)]
#[CoversClass(NimbusRelayRequest::class)]
#[CoversClass(RelayResponseResource::class)]
class RelayIntegrationTest extends TestCase
{
    #[DataProvider('relayRequestProvider')]
    public function test_it_relays_requests(array $payload, RelayedRequestResponseData $relayResponseStub): void
    {
        // Arrange

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // We want to test that the logic is resilient with or without these middlewares.
        $this->withoutMiddleware(TrimStrings::class);
        $this->withoutMiddleware(ConvertEmptyStringsToNull::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayResponseStub);

        // Act

        $response = $this->post(
            route('nimbus.api.relay'),
            $payload,
            [
                'Content-Type' => 'multipart/form-data',
                'Accept' => 'application/json',
            ]
        );

        // Assert

        $requestRelayActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (RequestRelayData $requestRelayData) use ($payload): bool {
                $this->assertSame(
                    expected: strtolower($payload['method']),
                    actual: $requestRelayData->method,
                );

                $this->assertSame(
                    expected: $payload['endpoint'],
                    actual: $requestRelayData->endpoint,
                );

                return true;
            });

        $response->assertStatus(200);

        $response->assertJson([
            'statusCode' => $relayResponseStub->statusCode,
            'statusText' => $relayResponseStub->statusText,
            'body' => $relayResponseStub->body->toPrettyJSON(),
            'headers' => [
                [
                    'key' => 'header1',
                    'value' => 'value1',
                ],
            ],
            'cookies' => collect($relayResponseStub->cookies)->map(fn ($cookie) => $cookie->toArray())->all(),
            'duration' => $relayResponseStub->durationMs,
            'timestamp' => $relayResponseStub->timestamp,
        ]);
    }

    public static function relayRequestProvider(): Generator
    {
        yield 'POST request without authorization' => [
            'payload' => [
                'method' => 'POST',
                'endpoint' => '/test-endpoint',
                'body' => ['test' => 'data'],
                'headers' => [
                    ['key' => 'Content-Type', 'value' => 'application/json'],
                ],
            ],
            'relayResponseStub' => new RelayedRequestResponseData(
                statusCode: 200,
                statusText: 'OK',
                body: new PrintableResponseBodyData('Hey!'),
                headers: [
                    'header1' => ['value1'],
                ],
                durationMs: fake('en')->randomFloat(),
                timestamp: fake('en')->dateTime()->getTimestamp(),
                cookies: [
                    new ResponseCookieData(
                        key: 'cookie1',
                        rawValue: '::value::',
                        prefix: '::prefix::',
                    ),
                ],
            ),
        ];

        yield 'GET request with Bearer authorization' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => '/protected-endpoint',
                'authorization' => [
                    'type' => AuthorizationTypeEnum::Bearer->value,
                    'value' => 'test-token-123',
                ],
            ],
            'relayResponseStub' => new RelayedRequestResponseData(
                statusCode: 200,
                statusText: 'OK',
                body: new PrintableResponseBodyData('Authentoicated!'),
                headers: [
                    'header1' => ['value1'],
                ],
                durationMs: fake('en')->randomFloat(),
                timestamp: fake('en')->dateTime()->getTimestamp(),
                cookies: [
                    new ResponseCookieData(
                        key: 'cookie1',
                        rawValue: '::value::',
                        prefix: '::prefix::',
                    ),
                ],
            ),
        ];

        yield 'GET request with invalid endpoint' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => '/non-existent-endpoint',
                'body' => ' ',
            ],
            'relayResponseStub' => new RelayedRequestResponseData(
                statusCode: 404,
                statusText: 'Not Found',
                body: new PrintableResponseBodyData('Not Found!'),
                headers: [
                    'header1' => ['value1'],
                ],
                durationMs: fake('en')->randomFloat(),
                timestamp: fake('en')->dateTime()->getTimestamp(),
                cookies: [],
            ),
        ];

        yield 'POST request with plain text body' => [
            'payload' => [
                'method' => 'POST',
                'endpoint' => '/test-endpoint',
                'body' => 'plain text content',
                'headers' => [
                    ['key' => 'Content-Type', 'value' => 'text/plain'],
                ],
            ],
            'relayResponseStub' => new RelayedRequestResponseData(
                statusCode: 200,
                statusText: 'OK',
                body: new PrintableResponseBodyData('Received plain text!'),
                headers: [
                    'header1' => ['value1'],
                ],
                durationMs: fake('en')->randomFloat(),
                timestamp: fake('en')->dateTime()->getTimestamp(),
                cookies: [],
            ),
        ];
    }

    public function test_it_hands_the_query_string_to_the_action(): void
    {
        // Arrange

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        $relayedRequestResponseData = $this->makeRelayedRequestResponseDataObject(null);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayedRequestResponseData);

        // Act

        $response = $this->postJson(
            route('nimbus.api.relay'),
            [
                'method' => 'GET',
                'endpoint' => '/test-endpoint?flag&filter=a=b&ids[]=1&ids[]=2',
            ],
        );

        // Assert

        $requestRelayActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (RequestRelayData $requestRelayData): bool {
                $this->assertSame(
                    expected: '/test-endpoint',
                    actual: $requestRelayData->endpoint,
                );

                $this->assertSame(
                    expected: ['flag' => '', 'filter' => 'a=b', 'ids' => ['1', '2']],
                    actual: $requestRelayData->queryParameters,
                );

                return true;
            });

        $response->assertOk();
    }

    #[DataProvider('typedBodyProvider')]
    public function test_it_sends_a_typed_body_as_written(string $body, string|array $expectedBody): void
    {
        // Arrange

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        $relayedRequestResponseData = $this->makeRelayedRequestResponseDataObject(null);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayedRequestResponseData);

        // Act

        $response = $this->postJson(
            route('nimbus.api.relay'),
            [
                'method' => 'POST',
                'endpoint' => '/test-endpoint',
                'body' => $body,
            ],
        );

        // Assert

        $requestRelayActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (RequestRelayData $requestRelayData) use ($expectedBody): bool {
                $this->assertSame(
                    expected: $expectedBody,
                    actual: $requestRelayData->body,
                );

                return true;
            });

        $response->assertOk();
    }

    public static function typedBodyProvider(): Generator
    {
        yield 'false' => [
            'body' => 'false',
            'expectedBody' => 'false',
        ];

        yield 'true' => [
            'body' => 'true',
            'expectedBody' => 'true',
        ];

        yield 'zero' => [
            'body' => '0',
            'expectedBody' => '0',
        ];

        yield 'json object' => [
            'body' => '{"a":1}',
            'expectedBody' => ['a' => 1],
        ];

        yield 'plain text' => [
            'body' => 'hello',
            'expectedBody' => 'hello',
        ];
    }

    public function test_it_forwards_uploaded_files_in_the_body(): void
    {
        // Arrange

        $relayResponseStub = new RelayedRequestResponseData(
            statusCode: 200,
            statusText: 'OK',
            body: new PrintableResponseBodyData(''),
            headers: [],
            durationMs: 1.5,
            timestamp: 1_700_000_000,
            cookies: [],
        );

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->withAnyArgs()
            ->andReturn($relayResponseStub);

        // Act

        $response = $this->post(route('nimbus.api.relay'), [
            'method' => 'POST',
            'endpoint' => '/upload',
            'headers' => [['key' => 'Content-Type', 'value' => 'multipart/form-data']],
            'body' => [
                'title' => 'Holiday',
                'photos' => [
                    UploadedFile::fake()->createWithContent('first.txt', 'first'),
                    UploadedFile::fake()->createWithContent('second.txt', 'second'),
                ],
            ],
        ], ['Accept' => 'application/json']);

        // Assert

        $response->assertOk();

        $requestRelayActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (RequestRelayData $data): bool {
                $this->assertSame(
                    expected: 'Holiday',
                    actual: $data->body['title'],
                );

                $this->assertCount(
                    expectedCount: 2,
                    haystack: $data->body['photos'],
                );

                $this->assertContainsOnlyInstancesOf(
                    className: UploadedFile::class,
                    haystack: $data->body['photos'],
                );

                $this->assertSame(
                    expected: 'first.txt',
                    actual: $data->body['photos'][0]->getClientOriginalName(),
                );

                return true;
            });
    }

    public function test_it_serializes_download_responses(): void
    {
        // Arrange

        $binary = "\xff\xfe\x00binary";

        $relayResponseStub = new RelayedRequestResponseData(
            statusCode: 200,
            statusText: 'OK',
            body: new PrintableResponseBodyData(''),
            headers: [],
            durationMs: 1.5,
            timestamp: 1_700_000_000,
            cookies: [],
            download: new DownloadResponseBodyData(
                filename: 'file.bin',
                mimeType: 'application/octet-stream',
                sizeInBytes: strlen($binary),
                content: base64_encode($binary),
            ),
        );

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayResponseStub);

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), [
            'method' => 'GET',
            'endpoint' => '/file',
        ]);

        // Assert

        $requestRelayActionMock->shouldHaveReceived('execute')->once();

        $response->assertOk();

        $response->assertJsonPath('body', '');

        $response->assertJsonPath('download', [
            'filename' => 'file.bin',
            'mimeType' => 'application/octet-stream',
            'sizeInBytes' => strlen($binary),
            'content' => base64_encode($binary),
        ]);
    }

    public function test_it_serializes_the_insight(): void
    {
        // Arrange

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        $relayedRequestResponseData = $this->makeRelayedRequestResponseDataObject(
            new InsightData(peakMemory: 99, durationMs: 1.5),
        );

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayedRequestResponseData);

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), ['method' => 'GET', 'endpoint' => '/test']);

        // Assert

        $requestRelayActionMock->shouldHaveReceived('execute')->once();

        $response
            ->assertOk()
            ->assertJsonPath('insight.peak_memory', 99)
            ->assertJsonPath('insight.duration_ms', 1.5)
            ->assertJsonPath('insight.queries', [])
            ->assertJsonPath('insight.exception', null)
            ->assertJsonPath('insight.dropped', ['queries' => 0, 'logs' => 0, 'cache' => 0, 'jobs' => 0, 'mail' => 0, 'notifications' => 0, 'http' => 0, 'events' => 0])
            ->assertJsonPath('insight.truncated', false);
    }

    public function test_it_returns_null_when_there_is_no_insight(): void
    {
        // Arrange

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        $relayedRequestResponseData = $this->makeRelayedRequestResponseDataObject(null);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayedRequestResponseData);

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), ['method' => 'GET', 'endpoint' => '/test']);

        // Assert

        $requestRelayActionMock->shouldHaveReceived('execute')->once();

        $response
            ->assertOk()
            ->assertJsonPath('insight', null);
    }

    public function test_it_accepts_bearer_authorization_on_a_other_environment(): void
    {
        // Arrange

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        $relayedRequestResponseData = $this->makeRelayedRequestResponseDataObject(null);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayedRequestResponseData);

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), [
            'method' => 'GET',
            'endpoint' => 'https://staging.example.com/api/users',
            'environment' => 'staging',
            'authorization' => ['type' => 'bearer', 'value' => 'token'],
        ]);

        // Assert

        $requestRelayActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (RequestRelayData $requestRelayData): bool {
                $this->assertSame(
                    expected: 'staging',
                    actual: $requestRelayData->environment,
                );

                $this->assertFalse($requestRelayData->isCurrentHost);

                return true;
            });

        $response->assertOk();
    }

    #[DataProvider('validationFailureProvider')]
    public function test_it_validates_requests(array $payload, string $field): void
    {
        // Arrange

        $requestRelayActionSpy = $this->spy(RequestRelayAction::class);

        // Act

        $response = $this->postJson(
            route('nimbus.api.relay'),
            $payload,
        );

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $requestRelayActionSpy->shouldNotHaveReceived('execute');
    }

    public static function validationFailureProvider(): Generator
    {
        yield 'missing method' => [
            'payload' => [
                'endpoint' => '/test-endpoint',
            ],
            'field' => 'method',
        ];

        yield 'missing endpoint' => [
            'payload' => [
                'method' => 'GET',
            ],
            'field' => 'endpoint',
        ];

        yield 'current user authorization on a non current host environment' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => '/test-endpoint',
                'environment' => 'staging',
                'authorization' => ['type' => 'current-user'],
            ],
            'field' => 'authorization.type',
        ];

        yield 'impersonate authorization on a non current host environment' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => '/test-endpoint',
                'environment' => 'production',
                'authorization' => ['type' => 'impersonate', 'value' => '1'],
            ],
            'field' => 'authorization.type',
        ];

        yield 'method is an array' => [
            'payload' => [
                'method' => ['GET'],
                'endpoint' => '/test-endpoint',
            ],
            'field' => 'method',
        ];

        yield 'method is not a token' => [
            'payload' => [
                'method' => 'GET /admin',
                'endpoint' => '/test-endpoint',
            ],
            'field' => 'method',
        ];

        yield 'unsupported endpoint scheme' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'file:///etc/passwd',
            ],
            'field' => 'endpoint',
        ];

        yield 'invalid authorization type' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => '/test-endpoint',
                'authorization' => [
                    'type' => 'invalid-type',
                    'value' => 'test-value',
                ],
            ],
            'field' => 'authorization.type',
        ];
    }

    public function test_it_returns_a_short_message_when_the_target_is_unreachable_without_debug(): void
    {
        // Arrange

        config()->set('app.debug', false);

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andThrow(new ConnectionException('cURL error 7: Failed to connect'));

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), [
            'method' => 'GET',
            'endpoint' => 'http://127.0.0.1:1/x',
        ]);

        // Assert

        $requestRelayActionMock->shouldHaveReceived('execute')->once();

        $response->assertStatus(500);
        $response->assertExactJson(['message' => 'cURL error 7: Failed to connect']);
    }

    public function test_it_explains_a_timeout_against_the_same_host_and_port(): void
    {
        // Arrange

        // The page host is pinned, so a local .env with another APP_URL does not change the result.
        url()->forceRootUrl('http://localhost');

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andThrow(new ConnectionException('cURL error 28: Operation timed out'));

        // Act

        $response = $this->postJson(
            route('nimbus.api.relay'),
            [
                'method' => 'GET',
                'endpoint' => 'http://localhost/api/users',
            ],
        );

        // Assert

        $requestRelayActionMock->shouldHaveReceived('execute')->once();

        $response->assertStatus(500);

        $this->assertStringContainsString(
            needle: 'single threaded',
            haystack: $response->json('message'),
        );

        $this->assertStringContainsString(
            needle: 'http://localhost:81',
            haystack: $response->json('message'),
        );
    }

    public function test_it_includes_the_trace_when_the_target_is_unreachable_while_debugging(): void
    {
        // Arrange

        config()->set('app.debug', true);

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andThrow(new ConnectionException('cURL error 7: Failed to connect'));

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), [
            'method' => 'GET',
            'endpoint' => 'http://127.0.0.1:1/x',
        ]);

        // Assert

        $requestRelayActionMock->shouldHaveReceived('execute')->once();

        $response->assertStatus(500);
        $response->assertJsonStructure(['message', 'exception', 'trace']);
    }

    public function test_it_integrates(): void
    {
        // Arrange

        Route::get('/test-endpoint', fn () => response()->json(['message' => 'success']))
            ->name('test.endpoint');

        $payload = [
            'method' => 'GET',
            'endpoint' => '/test-endpoint',
            'body' => ['test' => 'data'],
        ];

        Http::fake([
            'test-endpoint?test=data' => Http::response('Hey!', 200),
        ]);

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), $payload);

        // Assert

        $response->assertStatus(200);

        $response->assertJsonStructure([
            'statusCode',
            'statusText',
            'body',
            'headers',
            'cookies',
            'duration',
            'timestamp',
        ]);
    }

    /*
     * Generators.
     */

    private function makeRelayedRequestResponseDataObject(?InsightData $insight): RelayedRequestResponseData
    {
        return new RelayedRequestResponseData(
            statusCode: 200,
            statusText: 'OK',
            body: new PrintableResponseBodyData(''),
            headers: [],
            durationMs: 1.5,
            timestamp: 1_700_000_000,
            cookies: [],
            insight: $insight,
        );
    }
}
