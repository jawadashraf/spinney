<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Yeastar;

use App\Http\Resources\Yeastar\UserResource;
use App\Support\PhoneSystemUsers;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class UserController
{
    /**
     * Staff whose extensions the PBX may map: call staff and reception.
     */
    public function index(): AnonymousResourceCollection
    {
        $users = PhoneSystemUsers::mappable()
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        return UserResource::collection($users);
    }
}
