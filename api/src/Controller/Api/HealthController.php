<?php

namespace App\Controller\Api;

use App\Service\ApiResponseFactory;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/health', name: 'api_v1_health', methods: ['GET'])]
final class HealthController
{
    public function __invoke(ApiResponseFactory $responses): JsonResponse
    {
        return $responses->success(['status' => 'ok']);
    }
}
