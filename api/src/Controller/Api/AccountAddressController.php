<?php

namespace App\Controller\Api;

use App\Dto\AddressInput;
use App\Entity\User;
use App\Service\AddressService;
use App\Service\ApiResponseFactory;
use OpenApi\Attributes as OA;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/account/addresses', name: 'api_v1_account_addresses_')]
final class AccountAddressController
{
    private const MAX_PAGE_SIZE = 100;

    public function __construct(private readonly Security $security)
    {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/account/addresses',
        operationId: 'listAccountAddresses',
        summary: 'List the current customer’s addresses',
        tags: ['Account'],
        security: [['Bearer' => []]],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'size', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 20)),
        ],
        responses: [new OA\Response(response: 200, description: 'Address collection with pagination metadata')],
    )]
    public function list(Request $request, AddressService $addresses, ApiResponseFactory $responses): JsonResponse
    {
        $user = $this->currentUser();
        if ($user === null) {
            return $this->unauthorized($responses);
        }

        $page = max(1, $request->query->getInt('page', 1));
        $pageSize = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('size', 20)));
        $result = $addresses->list($user, $page, $pageSize);

        return $this->privateResponse($responses->success($result['items'], ['pagination' => [
            'page' => $page,
            'size' => $pageSize,
            'totalItems' => $result['total'],
            'totalPages' => (int) ceil($result['total'] / $pageSize),
        ]]));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[OA\Post(
        path: '/api/v1/account/addresses',
        operationId: 'createAccountAddress',
        summary: 'Add an address to the current customer account',
        tags: ['Account'],
        security: [['Bearer' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['label', 'recipientName', 'phone', 'countryCode', 'city', 'addressLine1'],
            properties: [
                new OA\Property(property: 'label', type: 'string', maxLength: 80),
                new OA\Property(property: 'recipientName', type: 'string', maxLength: 160),
                new OA\Property(property: 'phone', type: 'string', maxLength: 40),
                new OA\Property(property: 'countryCode', type: 'string', minLength: 2, maxLength: 2),
                new OA\Property(property: 'city', type: 'string', maxLength: 120),
                new OA\Property(property: 'region', type: 'string', nullable: true, maxLength: 120),
                new OA\Property(property: 'addressLine1', type: 'string', maxLength: 190),
                new OA\Property(property: 'addressLine2', type: 'string', nullable: true, maxLength: 190),
                new OA\Property(property: 'postalCode', type: 'string', nullable: true, maxLength: 30),
                new OA\Property(property: 'defaultShipping', type: 'boolean', default: false),
                new OA\Property(property: 'defaultBilling', type: 'boolean', default: false),
            ],
            type: 'object',
        )),
        responses: [new OA\Response(response: 201, description: 'Address created'), new OA\Response(response: 422, description: 'Validation errors')],
    )]
    public function create(
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] AddressInput $input,
        AddressService $addresses,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $user = $this->currentUser();
        if ($user === null) {
            return $this->unauthorized($responses);
        }

        return $this->privateResponse($responses->success(['address' => $addresses->serializeForApi($addresses->create($user, $input))], [], Response::HTTP_CREATED));
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['GET'])]
    #[OA\Get(
        path: '/api/v1/account/addresses/{id}',
        operationId: 'getAccountAddress',
        summary: 'Get an address belonging to the current customer',
        tags: ['Account'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(response: 200, description: 'Address details'), new OA\Response(response: 404, description: 'Address not found')],
    )]
    public function show(string $id, AddressService $addresses, ApiResponseFactory $responses): JsonResponse
    {
        $user = $this->currentUser();
        if ($user === null) {
            return $this->unauthorized($responses);
        }

        $address = $addresses->get($user, strtolower($id));
        if ($address === null) {
            return $this->privateResponse($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Address not found.']], Response::HTTP_NOT_FOUND));
        }

        return $this->privateResponse($responses->success($address));
    }

    #[Route('/{id}', name: 'replace', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['PUT'])]
    #[OA\Put(
        path: '/api/v1/account/addresses/{id}',
        operationId: 'replaceAccountAddress',
        summary: 'Replace an address belonging to the current customer',
        tags: ['Account'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/AddressInput')),
        responses: [new OA\Response(response: 200, description: 'Address updated'), new OA\Response(response: 404, description: 'Address not found'), new OA\Response(response: 422, description: 'Validation errors')],
    )]
    public function replace(
        string $id,
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)] AddressInput $input,
        AddressService $addresses,
        ApiResponseFactory $responses,
    ): JsonResponse {
        $user = $this->currentUser();
        if ($user === null) {
            return $this->unauthorized($responses);
        }

        $address = $addresses->update($user, strtolower($id), $input);
        if ($address === null) {
            return $this->privateResponse($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Address not found.']], Response::HTTP_NOT_FOUND));
        }

        return $this->privateResponse($responses->success(['address' => $addresses->serializeForApi($address)]));
    }

    #[Route('/{id}', name: 'delete', requirements: ['id' => '[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}'], methods: ['DELETE'])]
    #[OA\Delete(
        path: '/api/v1/account/addresses/{id}',
        operationId: 'deleteAccountAddress',
        summary: 'Delete an address belonging to the current customer',
        tags: ['Account'],
        security: [['Bearer' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [new OA\Response(response: 200, description: 'Address deleted'), new OA\Response(response: 404, description: 'Address not found')],
    )]
    public function delete(string $id, AddressService $addresses, ApiResponseFactory $responses): JsonResponse
    {
        $user = $this->currentUser();
        if ($user === null) {
            return $this->unauthorized($responses);
        }

        if (!$addresses->delete($user, strtolower($id))) {
            return $this->privateResponse($responses->failure([['status' => '404', 'code' => 'not_found', 'message' => 'Address not found.']], Response::HTTP_NOT_FOUND));
        }

        return $this->privateResponse($responses->success(['deleted' => true]));
    }

    private function currentUser(): ?User
    {
        $user = $this->security->getUser();
        return $user instanceof User ? $user : null;
    }

    private function unauthorized(ApiResponseFactory $responses): JsonResponse
    {
        return $responses->failure([['status' => '401', 'code' => 'unauthorized', 'message' => 'Authentication is required.']], Response::HTTP_UNAUTHORIZED);
    }

    private function privateResponse(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
