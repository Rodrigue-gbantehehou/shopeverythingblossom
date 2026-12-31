<?php

namespace App\EventSubscriber;

use App\Activity\ActivityChainKeeper;
use App\Activity\ActivityContext;
use App\Activity\ActivityRecorder;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Tells the activity log who is acting, and links its new lines once the answer has left. */
final readonly class ActivitySubscriber implements EventSubscriberInterface
{
    public function __construct(private ActivityContext $context, private ActivityRecorder $recorder, private ActivityChainKeeper $chain, private LoggerInterface $logger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onRequest', 512],
            // After the password e-mails, which are also sent once the answer has left.
            KernelEvents::TERMINATE => ['seal', -512],
            ConsoleEvents::COMMAND => 'onCommand',
            ConsoleEvents::TERMINATE => 'seal',
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) $this->context->enterRequest($event->getRequest());
    }

    public function onCommand(ConsoleCommandEvent $event): void
    {
        $this->context->enterCommand($event->getCommand()?->getName());
    }

    public function seal(): void
    {
        if (!$this->recorder->takePending()) return;
        try {
            $this->chain->seal();
        } catch (\Throwable $exception) {
            // The next request, or the scheduled task, links them.
            $this->logger->error('New lines of the activity log could not be linked yet: {reason}.', ['reason' => get_debug_type($exception)]);
        }
    }
}
