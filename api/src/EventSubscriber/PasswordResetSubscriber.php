<?php

namespace App\EventSubscriber;

use App\Service\PasswordResetQueue;
use App\Service\PasswordResetService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/** Runs after the response: a slow mail server holds nobody, and the waiting time does not tell whether an account exists. */
final readonly class PasswordResetSubscriber implements EventSubscriberInterface
{
    public function __construct(private PasswordResetQueue $queue, private PasswordResetService $passwordResets, private LoggerInterface $logger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'send'];
    }

    public function send(): void
    {
        foreach ($this->queue->take() as [$email, $locale]) {
            try {
                $this->passwordResets->requestReset($email, $locale);
            } catch (\Throwable $exception) {
                $this->logger->error('Password reset request could not be handled: {reason}.', ['reason' => get_debug_type($exception)]);
            }
        }
    }
}
