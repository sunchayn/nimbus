<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Support\Stubs;

use Illuminate\Foundation\Auth\User;

class ListedUser extends User
{
    protected $table = 'listed_users';

    protected $guarded = [];

    public $timestamps = false;
}
