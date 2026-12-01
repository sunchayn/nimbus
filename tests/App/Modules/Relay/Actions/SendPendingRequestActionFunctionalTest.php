<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Relay\Actions;

use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Response as Psr7Response;
use GuzzleHttp\TransferStats;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use Ramsey\Uuid\Uuid;
use Sunchayn\Nimbus\Modules\Relay\Actions\SendPendingRequestAction;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\PendingRequestSendResult;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RequestRelayData;
use Sunchayn\Nimbus\Modules\Relay\Responses\DumpAndDieResponse;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\DataTransferObjects\AuthorizationCredentials;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\AuthorizationHandler;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\AuthorizationHandlerFactory;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\RevokesAfterResponse;
use Sunchayn\Nimbus\Modules\Relay\Services\VarDumpParser\DataTransferObjects\ParseResult;
use Sunchayn\Nimbus\Modules\Relay\Services\VarDumpParser\VarDumpParser;
use Sunchayn\Nimbus\Tests\TestCase;
use Symfony\Component\HttpFoundation\ParameterBag;

#[CoversClass(SendPendingRequestAction::class)]
#[CoversClass(PendingRequestSendResult::class)]
#[CoversClass(DumpAndDieResponse::class)]
class SendPendingRequestActionFunctionalTest extends TestCase
{
    private const ENDPOINT = 'https://localhost/api/test-endpoint';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_it_returns_the_response_with_its_duration(): void
    {
        // Arrange

        $sendPendingRequestAction = resolve(SendPendingRequestAction::class);

        Http::fake(fn () => Http::response('done'));

        // Act

        $result = $this->execute($sendPendingRequestAction, $this->relayData());

        // Assert

        $this->assertSame(
            expected: 'done',
            actual: $result->response->body(),
        );

        $this->assertEqualsWithDelta(
            expected: 5,
            actual: $result->durationMs,
            delta: 50,
        );
    }

    public function test_it_records_the_redirect_transfers_before_the_final_one(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'get',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );

        // Anticipate

        // Guzzle reports one transfer per hop, so the fake reports the redirect by hand.
        Http::fake(function (Request $request, array $options) {
            $redirectingRequest = new Psr7Request('GET', 'https://localhost/api/start');

            $redirectResponse = new Psr7Response(
                302,
                ['Location' => 'https://localhost/api/test-endpoint'],
            );

            $options['on_stats'](new TransferStats($redirectingRequest, $redirectResponse));

            return Http::response('done');
        });

        // Act

        $result = $this->execute(resolve(SendPendingRequestAction::class), $requestData);

        // Assert

        $this->assertCount(
            expectedCount: 1,
            haystack: $result->redirectTransfers,
        );

        $this->assertSame(
            expected: 'https://localhost/api/start',
            actual: (string) $result->redirectTransfers[0]->getRequest()->getUri(),
        );

        $this->assertSame(
            expected: 302,
            actual: $result->redirectTransfers[0]->getResponse()?->getStatusCode(),
        );

        $this->assertSame(
            expected: self::ENDPOINT,
            actual: (string) $result->finalTransfer?->getRequest()->getUri(),
        );
    }

    public function test_it_records_no_redirect_transfers_for_a_direct_response(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'get',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );

        // Anticipate

        Http::fake();

        // Act

        $result = $this->execute(resolve(SendPendingRequestAction::class), $requestData);

        // Assert

        $this->assertSame(
            expected: [],
            actual: $result->redirectTransfers,
        );
    }

    public function test_it_parses_dump_and_die_responses(): void
    {
        // Arrange

        $this->freezeTime();

        $requestData = new RequestRelayData(
            method: 'GET',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [
                'Content-Type' => 'application/json',
                'X-Custom-Header' => $customHeaderValue = uniqid(),
            ],
            body: ['test' => 'data'],
            cookies: new ParameterBag,
        );

        $uuid = fake()->uuid;
        $stubSource = fake()->filePath();

        $stubDumps = [
            'type' => fake()->word(),
            'value' => fake()->word(),
        ];

        $parseResultMock = Mockery::mock(ParseResult::class);
        $varDumpParserMock = $this->mock(VarDumpParser::class);

        $dumpHtml = '<script> Sfdump = window.Sfdump;</script><span>Hello World!</span>';

        $sendPendingRequestAction = resolve(SendPendingRequestAction::class);

        // Anticipate

        Str::createUuidsUsing(fn () => Uuid::fromString($uuid));

        Http::fake(fn (Request $request) => Http::response(
            body: $dumpHtml,
            status: 500,
            headers: [],
        ));

        $parseResultMock
            ->shouldReceive('toArray')
            ->andReturn([
                'source' => $stubSource,
                'dumps' => $stubDumps,
            ]);

        $varDumpParserMock
            ->shouldReceive('parse')
            ->andReturn($parseResultMock);

        // Act

        $result = $this->execute($sendPendingRequestAction, $requestData);

        // Assert

        $parseResultMock
            ->shouldHaveReceived('toArray')
            ->once();

        $varDumpParserMock
            ->shouldHaveReceived('parse')
            ->once()
            ->with($dumpHtml);

        $this->assertEquals(
            expected: DumpAndDieResponse::DUMP_AND_DIE_STATUS_CODE,
            actual: $result->response->status(),
        );

        $this->assertEquals(
            expected: [
                'id' => $uuid,
                'timestamp' => now()->format('Y-m-d H:i:s'),
                'source' => $stubSource,
                'dumps' => $stubDumps,
            ],
            actual: $result->response->json(),
        );
    }

    public function test_it_returns_dump_source_relative_to_app_root(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'GET',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );

        $dumpHtml = sprintf(
            '<script> Sfdump = window.Sfdump;</script><pre class=sf-dump><span class=sf-dump-num>42</span><span style="color: #A0A0A0;"> // %s</span></pre>',
            base_path('app/Services/PaymentService.php:100'),
        );

        // Anticipate

        Http::fake(fn () => Http::response(body: $dumpHtml, status: 500));

        // Act

        $result = $this->execute(resolve(SendPendingRequestAction::class), $requestData);

        // Assert

        $this->assertEquals(
            expected: 'app/Services/PaymentService.php:100',
            actual: $result->response->json('source'),
        );
    }

    public function test_it_revokes_what_the_handler_created_even_when_sending_fails(): void
    {
        // Arrange

        $authorizationHandlerMock = Mockery::mock(AuthorizationHandler::class, RevokesAfterResponse::class);

        $authorizationHandlerFactoryMock = $this->mock(AuthorizationHandlerFactory::class);

        $requestData = new RequestRelayData(
            method: 'GET',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );

        $sendPendingRequestAction = resolve(SendPendingRequestAction::class);

        // Anticipate

        Http::fake(fn () => throw new ConnectionException('Connection refused.'));

        $authorizationHandlerMock
            ->shouldReceive('authorize')
            ->andReturnArg(0);

        $authorizationHandlerMock->shouldReceive('revoke');

        $authorizationHandlerFactoryMock
            ->shouldReceive('create')
            ->andReturn($authorizationHandlerMock);

        // Act & Assert

        $this->assertThrows(
            test: fn () => $this->execute($sendPendingRequestAction, $requestData),
            expectedClass: ConnectionException::class,
        );

        $authorizationHandlerMock
            ->shouldHaveReceived('revoke')
            ->once();
    }

    /*
     * Generators.
     */

    private function relayData(): RequestRelayData
    {
        return new RequestRelayData(
            method: 'GET',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );
    }

    /*
     * Helpers.
     */

    private function execute(
        SendPendingRequestAction $sendPendingRequestAction,
        RequestRelayData $requestData,
    ): PendingRequestSendResult {
        return $sendPendingRequestAction->execute(
            pendingRequest: Http::withHeaders([]),
            requestRelayData: $requestData,
        );
    }
}
