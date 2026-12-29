<?php

namespace App\Services\Auth;

use App\Actions\Auth\LoginUserAction;
use App\Models\User;

class AuthService
{
    public function __construct(
        private LoginUserAction $loginUserAction,
    ) {}

    public function login(array $data): ?array
    {
        return $this->loginUserAction->handle($data);
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()->delete();
    }
}
