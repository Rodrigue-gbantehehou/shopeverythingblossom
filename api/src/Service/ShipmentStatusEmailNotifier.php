<?php

namespace App\Service;

use App\Entity\Shipment;
use Psr\Log\LoggerInterface;

final readonly class ShipmentStatusEmailNotifier
{
    public function __construct(
        private TransactionalEmailSender $emails,
        private LoggerInterface $logger,
    ) {
    }

    public function notify(Shipment $shipment): void
    {
        $order = $shipment->getOrder();
        $locale = $order->getLocale() === 'fr' ? 'fr' : 'en';
        $status = $shipment->getStatus();

        if (!in_array($status, ['shipped', 'delivered'], true)) {
            return;
        }

        $subject = match ([$locale, $status]) {
            ['fr', 'shipped'] => sprintf('Votre commande %s a été expédiée — Everything Blossom', $order->getOrderNumber()),
            ['fr', 'delivered'] => sprintf('Votre commande %s a été livrée — Everything Blossom', $order->getOrderNumber()),
            ['en', 'shipped'] => sprintf('Your order %s has shipped — Everything Blossom', $order->getOrderNumber()),
            default => sprintf('Your order %s has been delivered — Everything Blossom', $order->getOrderNumber()),
        };

        try {
            $this->emails->send(
                $order->getEmail(),
                $subject,
                sprintf('emails/shipment-%s.%s.html.twig', $status, $locale),
                $locale,
                [
                    'order_number' => $order->getOrderNumber(),
                    'carrier' => $shipment->getCarrier(),
                    'tracking_number' => $shipment->getTrackingNumber(),
                ],
                sprintf('emails/shipment-%s.%s.txt.twig', $status, $locale),
            );
        } catch (\Throwable $exception) {
            $this->logger->error('Shipment status email could not be sent.', [
                'shipment_id' => $shipment->getId(),
                'status' => $status,
                'exceptionType' => get_debug_type($exception),
            ]);
        }
    }
}
