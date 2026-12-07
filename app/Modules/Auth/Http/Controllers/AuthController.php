<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Http\Requests\RegisterRequest;
use App\Modules\Auth\Http\Resources\UserResource;
use App\Modules\Auth\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends ApiController
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    /** E01: registrasi pelanggan. */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->auth->register($request->validated());

        return $this->created((new UserResource($user))->resolve(), 'Registrasi berhasil, silakan login');
    }

    /** E02: login, mengembalikan token dan data pengguna. */
    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login(
            $request->validated('login'),
            $request->validated('password'),
            $request->validated('device_name'),
        );

        return $this->success([
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'expires_at' => $result['expires_at']->toIso8601String(),
            'user' => (new UserResource($result['user']))->resolve(),
        ], 'Login berhasil');
    }

    /** E03: logout, mencabut token yang sedang dipakai. */
    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request->user());

        return $this->noContent();
    }

    /** Data pengguna yang sedang login, untuk memulihkan sesi aplikasi. */
    public function me(Request $request): JsonResponse
    {
        return $this->success((new UserResource($request->user()))->resolve());
    }
}
