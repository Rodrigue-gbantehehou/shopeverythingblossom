<?php

namespace App\EventSubscriber;

use App\Service\OrderNotificationQueue;
use App\Service\OrderNotificationSender;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/** Sends new order e-mails after the response, so a slow mail server does not hold the customer or FeexPay. */
final readonly class OrderNotificationSubscriber implements EventSubscriberInterface
{
    public function __construct(private OrderNotificationQueue $queue, private OrderNotificationSender $sender, private LoggerInterface $logger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'sendNew'];
    }

    public function sendNew(): void
    {
        if (!$this->queue->takeNew()) return;
        try {
            $this->sender->sendDue(5);
        } catch (\Throwable $exception) {
            $this->logger->error('Order e-mails could not be read.', ['exceptionType' => get_debug_type($exception)]);
        }
    }
}
