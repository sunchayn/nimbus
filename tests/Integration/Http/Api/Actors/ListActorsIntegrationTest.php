<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Api\Actors;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Http\Api\Actors\Controllers\ListActorsController;
use Sunchayn\Nimbus\Http\Api\Actors\Requests\ListActorsRequest;
use Sunchayn\Nimbus\Modules\Magic\Actions\ListActorsAction;
use Sunchayn\Nimbus\Modules\Magic\DataTransferObjects\ActorData;
use Sunchayn\Nimbus\Modules\Magic\DataTransferObjects\ListActorsData;
use Sunchayn\Nimbus\Tests\Support\Stubs\ListedUser;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ListActorsController::class)]
#[CoversClass(ListActorsRequest::class)]
class ListActorsIntegrationTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:']);
        $app['config']->set('auth.providers.users.model', ListedUser::class);
        $app['config']->set('auth.guards.api', ['driver' => 'session', 'provider' => 'users']);
    }

    public function test_it_lists_the_actors_of_the_default_guard(): void
    {
        // Arrange

        $listActorsActionMock = $this->mock(ListActorsAction::class);

        // Anticipate

        $listActorsActionMock
            ->shouldReceive('execute')
            ->andReturn([new ActorData(id: '1', label: 'Ada Lovelace', model: ListedUser::class)]);

        // Act

        $response = $this->getJson(route('nimbus.api.actors'));

        // Assert

        $listActorsActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (ListActorsData $data): bool {
                $this->assertSame(
                    expected: 'web',
                    actual: $data->guard,
                );

                $this->assertSame(
                    expected: '',
                    actual: $data->search,
                );

                return true;
            });

        $response
            ->assertOk()
            ->assertJsonPath('guard', 'web')
            ->assertJsonPath('actors', [['id' => '1', 'label' => 'Ada Lovelace', 'model' => ListedUser::class]]);

        $this->assertContains(
            needle: 'api',
            haystack: $response->json('guards'),
        );
    }

    public function test_it_passes_the_requested_guard_and_search_to_the_action(): void
    {
        // Arrange

        $listActorsActionMock = $this->mock(ListActorsAction::class);

        // Anticipate

        $listActorsActionMock
            ->shouldReceive('execute')
            ->andReturn([]);

        // Act

        $response = $this->getJson(route(
            'nimbus.api.actors',
            ['guard' => 'api', 'q' => 'grace'],
        ));

        // Assert

        $listActorsActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (ListActorsData $data): bool {
                $this->assertSame(
                    expected: 'api',
                    actual: $data->guard,
                );

                $this->assertSame(
                    expected: 'grace',
                    actual: $data->search,
                );

                return true;
            });

        $response
            ->assertOk()
            ->assertJsonPath('guard', 'api')
            ->assertJsonPath('actors', []);
    }

    public function test_it_rejects_an_unknown_guard(): void
    {
        // Arrange

        $listActorsActionSpy = $this->spy(ListActorsAction::class);

        // Act

        $response = $this->getJson(route(
            'nimbus.api.actors',
            ['guard' => 'nope'],
        ));

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('guard');

        $listActorsActionSpy->shouldNotHaveReceived('execute');
    }

    public function test_it_integrates(): void
    {
        // Arrange

        Schema::create('listed_users', function (Blueprint $table): void {
            $table->id();
        });

        ListedUser::create();

        // Act

        $response = $this->getJson(route('nimbus.api.actors'));

        // Assert

        $response
            ->assertOk()
            ->assertJsonPath('actors.0.id', '1');
    }
}
