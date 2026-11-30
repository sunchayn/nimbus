<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Support\Stubs;

use Illuminate\Http\Request;

class UsersStubController
{
    /**
     * @return array<int, mixed>
     */
    public function index(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function store(Request $request): array
    {
        return $request->validate([
            'email' => ['required', 'string', 'email'],
            'name' => ['required', 'string', 'min:3'],
        ]);
    }
}
