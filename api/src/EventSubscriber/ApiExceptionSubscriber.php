<?php

namespace App\EventSubscriber;

use App\Service\ApiResponseFactory;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ApiResponseFactory $responses,
        private readonly LoggerInterface $logger,
    )
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => 'onKernelException'];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api/v1/')) {
            return;
        }

        $exception = $event->getThrowable();
        $validationFailure = $exception instanceof ValidationFailedException
            ? $exception
            : $exception->getPrevious();
        if ($validationFailure instanceof ValidationFailedException) {
            $errors = [];
            foreach ($validationFailure->getViolations() as $violation) {
                $errors[] = [
                    'status' => (string) Response::HTTP_UNPROCESSABLE_ENTITY,
                    'code' => 'validation_error',
                    'field' => $violation->getPropertyPath(),
                    'message' => $violation->getMessage(),
                ];
            }

            $event->setResponse($this->responses->failure($errors, Response::HTTP_UNPROCESSABLE_ENTITY));
            return;
        }

        $status = $exception instanceof HttpExceptionInterface
            ? $exception->getStatusCode()
            : Response::HTTP_INTERNAL_SERVER_ERROR;

        if ($status >= Response::HTTP_INTERNAL_SERVER_ERROR) {
            $this->logger->error(sprintf(
                'Unhandled API exception: %s: %s (%s %s, HTTP %d).',
                $exception::class,
                $exception->getMessage(),
                $request->getMethod(),
                $request->getPathInfo(),
                $status,
            ), [
                'exception' => $exception,
                'method' => $request->getMethod(),
                'path' => $request->getPathInfo(),
                'status' => $status,
            ]);
        }

        $code = match ($status) {
            Response::HTTP_BAD_REQUEST => 'bad_request',
            Response::HTTP_UNAUTHORIZED => 'unauthorized',
            Response::HTTP_FORBIDDEN => 'forbidden',
            Response::HTTP_NOT_FOUND => 'not_found',
            Response::HTTP_METHOD_NOT_ALLOWED => 'method_not_allowed',
            Response::HTTP_UNPROCESSABLE_ENTITY => 'validation_failed',
            default => $status >= 500 ? 'internal_error' : 'request_failed',
        };
        $message = $status >= 500 ? 'An unexpected error occurred.' : $exception->getMessage();

        $event->setResponse($this->responses->failure([
            ['status' => (string) $status, 'code' => $code, 'message' => $message],
        ], $status));
    }
}
