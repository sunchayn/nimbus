<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Magic\Actions;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Modules\Magic\Actions\ListActorsAction;
use Sunchayn\Nimbus\Modules\Magic\DataTransferObjects\ActorData;
use Sunchayn\Nimbus\Modules\Magic\DataTransferObjects\ListActorsData;
use Sunchayn\Nimbus\Tests\Support\Stubs\ListedUser;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(ListActorsAction::class)]
class ListActorsActionFunctionalTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:']);
        $app['config']->set('auth.providers.users.model', ListedUser::class);
        $app['config']->set('auth.guards.api', ['driver' => 'session', 'provider' => 'users']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('listed_users', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
        });

        ListedUser::create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'password' => 'secret']);
        ListedUser::create(['name' => null, 'email' => 'grace@example.com', 'password' => 'secret']);
        ListedUser::create(['name' => null, 'email' => null, 'password' => 'secret']);
    }

    public function test_it_lists_actors_with_a_label_the_key_and_the_model(): void
    {
        // Arrange

        $action = resolve(ListActorsAction::class);

        // Act

        $actors = $action->execute(new ListActorsData(guard: 'web'));

        // Assert

        $this->assertSame(
            expected: ['id' => '1', 'label' => 'Ada Lovelace', 'model' => ListedUser::class],
            actual: $actors[0]->toArray(),
        );

        $this->assertSame(
            expected: ['Ada Lovelace', 'grace@example.com', '3'],
            actual: array_map(fn (ActorData $actor): string => $actor->label, $actors),
        );

        $this->assertStringNotContainsString(
            needle: 'secret',
            haystack: (string) json_encode(array_map(fn (ActorData $actor): array => $actor->toArray(), $actors)),
        );
    }

    public function test_it_searches_by_name_or_email(): void
    {
        // Arrange

        $action = resolve(ListActorsAction::class);

        // Act

        $actors = $action->execute(new ListActorsData(guard: 'web', search: 'grace'));

        // Assert

        $this->assertSame(
            expected: ['2'],
            actual: array_map(fn (ActorData $actor): string => $actor->id, $actors),
        );
    }

    public function test_it_searches_by_id_when_an_id_is_typed(): void
    {
        // Arrange

        $action = resolve(ListActorsAction::class);

        // Act

        $actors = $action->execute(new ListActorsData(guard: 'web', search: '3'));

        // Assert

        $this->assertSame(
            expected: ['3'],
            actual: array_map(fn (ActorData $actor): string => $actor->id, $actors),
        );
    }

    public function test_it_caps_the_result(): void
    {
        // Arrange

        foreach (range(1, 25) as $number) {
            ListedUser::create(['name' => 'Bulk '.$number, 'email' => null, 'password' => 'x']);
        }

        $action = resolve(ListActorsAction::class);

        // Act

        $actors = $action->execute(new ListActorsData(guard: 'web', search: 'Bulk'));

        // Assert

        $this->assertCount(
            expectedCount: ListActorsAction::LIMIT,
            haystack: $actors,
        );
    }

    public function test_it_uses_the_requested_guard(): void
    {
        // Arrange

        $action = resolve(ListActorsAction::class);

        // Act

        $actors = $action->execute(new ListActorsData(guard: 'api'));

        // Assert

        $this->assertCount(
            expectedCount: 3,
            haystack: $actors,
        );
    }

    public function test_it_lists_every_configured_guard(): void
    {
        // Arrange

        config()->set('auth.guards', [
            'web' => ['driver' => 'session', 'provider' => 'users'],
            'api' => ['driver' => 'session', 'provider' => 'users'],
        ]);

        $action = resolve(ListActorsAction::class);

        // Act

        $guards = $action->guards();

        // Assert

        $this->assertSame(
            expected: ['web', 'api'],
            actual: $guards,
        );
    }

    public function test_it_lists_no_token_guards_when_the_user_model_cannot_create_tokens(): void
    {
        // Arrange

        $action = resolve(ListActorsAction::class);

        // Act

        $tokenGuards = $action->tokenGuards();

        // Assert

        $this->assertSame(
            expected: [],
            actual: $tokenGuards,
        );
    }
}
