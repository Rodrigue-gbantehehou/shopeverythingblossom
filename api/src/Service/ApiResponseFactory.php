<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\JsonResponse;

final class ApiResponseFactory
{
    /** @param array<string, mixed> $data @param array<string, mixed> $meta */
    public function success(array $data, array $meta = [], int $status = JsonResponse::HTTP_OK): JsonResponse
    {
        return new JsonResponse(['data' => $data, 'meta' => $meta, 'errors' => []], $status);
    }

    /** @param list<array<string, mixed>> $errors @param array<string, mixed> $meta */
    public function failure(array $errors, int $status, array $meta = []): JsonResponse
    {
        return new JsonResponse(['data' => null, 'meta' => $meta, 'errors' => $errors], $status);
    }
}
