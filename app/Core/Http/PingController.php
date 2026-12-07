<?php

namespace App\Core\Http;

use Illuminate\Http\JsonResponse;

class PingController extends ApiController
{
    public function __invoke(): JsonResponse
    {
        return $this->success([
            'app' => config('app.name'),
            'version' => 'v1',
            'time' => now()->toIso8601String(),
        ], 'API aktif');
    }
}
