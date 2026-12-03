<?php

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Responses\JsonResponse;
use App\Services\AuthServiceInterface;

class ApiVerifiedMiddleware {
    public function __construct(private AuthServiceInterface $auth) {}

    public function handle(Request $request): ?Response {
        $user = $this->auth->currentUser();
        if ($user && !$user->isVerified()) {
            return new JsonResponse([
                'success' => false,
                'error' => [
                    'code' => 'EMAIL_NOT_VERIFIED',
                    'message' => 'Email verification is required before checkout.'
                ]
            ], 403);
        }
        return null;
    }
}
