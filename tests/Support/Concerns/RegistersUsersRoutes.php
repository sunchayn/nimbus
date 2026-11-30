<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Support\Concerns;

use Illuminate\Support\Facades\Route;
use Sunchayn\Nimbus\Tests\Support\Stubs\UsersStubController;

trait RegistersUsersRoutes
{
    /**
     * Register real user routes.
     */
    protected function registerUsersRoutes(): void
    {
        Route::get('api/users', [UsersStubController::class, 'index'])->name('users.index');

        Route::post('api/users', [UsersStubController::class, 'store'])->name('users.store');
    }
}
