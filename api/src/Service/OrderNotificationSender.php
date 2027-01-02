<?php

namespace App\Service;

use App\Entity\CustomerOrder;
use App\Entity\OrderItem;
use App\Entity\OrderNotification;
use App\Entity\OrderRefund;
use App\Entity\Payment;
use App\Payment\FeexPayCatalog;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Sends the recorded e-mails of orders. A failure is retried later and never touches the order. */
final class OrderNotificationSender
{
    /** Minutes before the next try, by number of tries already made. After the last one, the e-mail is given up. */
    private const RETRY_MINUTES = [5, 15, 60, 240, 720, 1440];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TransactionalEmailSender $emails,
        private readonly OrderAlertSettingsService $alerts,
        private readonly PdfRenderer $pdf,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private readonly string $frontendUrl,
    ) {
    }

    /** @return int number of e-mails sent */
    public function sendDue(int $limit = 20): int
    {
        $connection = $this->entityManager->getConnection();
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $rows = $connection->fetchAllAssociative(
            'SELECT id, attempts FROM order_notification WHERE sent_at IS NULL AND attempts < ? AND next_attempt_at <= ? ORDER BY next_attempt_at, order_id, kind LIMIT '.max(1, $limit),
            [count(self::RETRY_MINUTES), $now],
        );
        $sent = 0;
        foreach ($rows as $row) {
            $attempts = (int) $row['attempts'];
            // Reserve the row first: the page, the webhook and the scheduled task may run at the same moment.
            $claimed = $connection->executeStatement(
                'UPDATE order_notification SET attempts = attempts + 1, next_attempt_at = ? WHERE id = ? AND sent_at IS NULL AND attempts = ?',
                [(new \DateTimeImmutable(sprintf('+%d minutes', self::RETRY_MINUTES[$attempts])))->format('Y-m-d H:i:s'), $row['id'], $attempts],
            );
            if ($claimed !== 1) continue;
            try {
                $this->entityManager->clear();
                $notification = $this->entityManager->find(OrderNotification::class, $row['id']);
                if (!$notification instanceof OrderNotification) continue;
                $delivered = match ($notification->getKind()) {
                    OrderNotification::STORE => $this->sendToStore($notification->getOrder()),
                    OrderNotification::CANCELLED, OrderNotification::REFUNDED => $this->sendCancellation($notification->getOrder(), $notification->getKind()),
                    default => $this->sendToCustomer($notification->getOrder()),
                };
                $connection->executeStatement('UPDATE order_notification SET sent_at = ? WHERE id = ?', [(new \DateTimeImmutable())->format('Y-m-d H:i:s'), $row['id']]);
                if ($delivered) $sent++;
            } catch (\Throwable $exception) {
                // The message of a mail error can hold an address, so only its type is logged.
                $this->logger->error('Order e-mail {notification_id} could not be sent (attempt {attempt}): {reason}.', ['notification_id' => $row['id'], 'attempt' => $attempts + 1, 'reason' => TransactionalEmailSender::reason($exception)]);
            }
        }

        return $sent;
    }

    public function sendTest(): void
    {
        $settings = $this->alerts->get();
        if ($settings['recipients'] === []) throw new \InvalidArgumentException('Add and save a recipient first.');
        $locale = $settings['locale'];
        $this->emails->send($settings['recipients'], $locale === 'fr' ? 'Test des alertes de commande — Blossom Treasure Cosmetics' : 'Order alert test — Blossom Treasure Cosmetics',
            "emails/order-alert-test.$locale.html.twig", $locale, [], "emails/order-alert-test.$locale.txt.twig");
    }

    private function sendToCustomer(CustomerOrder $order): bool
    {
        $locale = $order->getLocale() === 'fr' ? 'fr' : 'en';
        $duplicate = $order->getStatus() === 'paid_refund_due';
        $cancelled = in_array($order->getStatus(), OrderCancellationService::CLOSED, true);
        $subject = match (true) {
            $cancelled && $locale === 'fr' => 'Paiement reçu, commande %s annulée — Blossom Treasure Cosmetics',
            $cancelled => 'Payment received, order %s cancelled — Blossom Treasure Cosmetics',
            $duplicate && $locale === 'fr' => 'Second paiement reçu, commande %s — Blossom Treasure Cosmetics',
            $duplicate => 'Second payment received, order %s — Blossom Treasure Cosmetics',
            $locale === 'fr' => 'Paiement reçu, commande %s — Blossom Treasure Cosmetics',
            default => 'Payment received, order %s — Blossom Treasure Cosmetics',
        };
        $context = $this->context($order, $locale);
        $receipt = $this->receipt($order, $locale, $context);
        $this->emails->send($order->getEmail(), sprintf($subject, $order->getOrderNumber()), "emails/order-paid.$locale.html.twig", $locale,
            $context + ['contact_url' => $this->url($locale, 'contact'), 'has_receipt' => $receipt !== []], "emails/order-paid.$locale.txt.twig", $receipt);

        return true;
    }

    private function sendCancellation(CustomerOrder $order, string $kind): bool
    {
        $locale = $order->getLocale() === 'fr' ? 'fr' : 'en';
        $subject = match ([$kind, $locale]) {
            [OrderNotification::CANCELLED, 'fr'] => 'Commande %s annulée — Blossom Treasure Cosmetics',
            [OrderNotification::CANCELLED, 'en'] => 'Order %s cancelled — Blossom Treasure Cosmetics',
            [OrderNotification::REFUNDED, 'fr'] => 'Remboursement effectué, commande %s — Blossom Treasure Cosmetics',
            default => 'Refund made, order %s — Blossom Treasure Cosmetics',
        };
        $payments = $this->entityManager->getRepository(Payment::class)->findBy(['order' => $order]);
        $methods = $locale === 'fr'
            ? ['mobile_money' => 'Mobile Money', 'bank_transfer' => 'virement bancaire', 'cash' => 'espèces', 'other' => 'autre moyen']
            : ['mobile_money' => 'Mobile Money', 'bank_transfer' => 'bank transfer', 'cash' => 'cash', 'other' => 'another method'];
        $refunds = $payments === [] ? [] : $this->entityManager->getRepository(OrderRefund::class)->findBy(['payment' => $payments], ['createdAt' => 'ASC']);
        $this->emails->send($order->getEmail(), sprintf($subject, $order->getOrderNumber()), "emails/order-$kind.$locale.html.twig", $locale, [
            'order_number' => $order->getOrderNumber(),
            'refund_due' => $order->getStatus() !== OrderCancellationService::CANCELLED,
            'refunds' => array_map(fn (OrderRefund $refund): array => ['amount' => $this->money($refund->getAmountMinor(), $refund->getCurrency(), $locale), 'date' => $refund->getRefundedOn()->format($locale === 'fr' ? 'd/m/Y' : 'Y-m-d'), 'method' => $methods[$refund->getMethod()] ?? $refund->getMethod(), 'reference' => $refund->getReference()], $refunds),
            'contact_url' => $this->url($locale, 'contact'),
        ], "emails/order-$kind.$locale.txt.twig");

        return true;
    }

    /**
     * The e-mail already lists the whole order, so it leaves without the PDF when the PDF cannot be made.
     *
     * @param array<string, mixed> $context
     *
     * @return array<string, string>
     */
    private function receipt(CustomerOrder $order, string $locale, array $context): array
    {
        try {
            $name = preg_replace('/[^A-Za-z0-9-]+/', '-', $order->getOrderNumber());

            return [($locale === 'fr' ? 'recu-paiement-' : 'payment-receipt-').$name.'.pdf' => $this->pdf->render('pdf/receipt.html.twig', $locale, $context + [
                'customer_name' => $order->getShippingAddress()?->getRecipientName(),
                'customer_email' => $order->getEmail(),
            ])];
        } catch (\Throwable $exception) {
            $this->logger->error('Payment receipt PDF could not be made.', ['order_id' => $order->getId(), 'exceptionType' => get_debug_type($exception)]);

            return [];
        }
    }

    private function sendToStore(CustomerOrder $order): bool
    {
        $settings = $this->alerts->get();
        // Turned off since the payment: nothing to send.
        if (!$settings['enabled'] || $settings['recipients'] === []) return false;
        $locale = $settings['locale'];
        $subject = match (true) {
            $order->getStatus() === 'paid_refund_due' && $locale === 'fr' => 'À REMBOURSER : paiement en double, commande %s',
            $order->getStatus() === 'paid_refund_due' => 'REFUND DUE: second payment, order %s',
            $locale === 'fr' => 'Nouvelle commande payée %s',
            default => 'New paid order %s',
        };
        if (in_array($order->getStatus(), OrderCancellationService::CLOSED, true)) $subject = $locale === 'fr' ? 'À REMBOURSER : paiement reçu, commande %s annulée' : 'REFUND DUE: payment received, order %s cancelled';
        $address = $order->getShippingAddress();
        $this->emails->send($settings['recipients'], sprintf($subject, $order->getOrderNumber()), "emails/order-alert.$locale.html.twig", $locale, $this->context($order, $locale) + [
            'customer_name' => $address?->getRecipientName(),
            'customer_phone' => $address?->getPhone(),
            'customer_email' => $order->getEmail(),
            'address' => $address === null ? '' : implode(', ', array_filter([$address->getAddressLine1(), $address->getAddressLine2(), $address->getPostalCode(), $address->getCity(), $address->getRegion(), $address->getCountryCode()])),
            'order_url' => $this->url($locale, 'admin/orders/'.$order->getId()),
        ], "emails/order-alert.$locale.txt.twig");

        return true;
    }

    /** @return array<string, mixed> */
    private function context(CustomerOrder $order, string $locale): array
    {
        $payment = $this->entityManager->getRepository(Payment::class)->findOneBy(['order' => $order, 'status' => 'paid'], ['createdAt' => 'ASC']);
        $date = static fn (\DateTimeImmutable $value): string => $value->setTimezone(new \DateTimeZone('Africa/Porto-Novo'))->format($locale === 'fr' ? 'd/m/Y H:i' : 'Y-m-d H:i');
        $paidAt = $order->getCreatedAt();
        foreach ($order->getStatusHistory() as $entry) {
            if (in_array($entry->getStatus(), ['processing', 'paid_stock_review', 'paid_refund_due', OrderCancellationService::REFUND_DUE], true)) $paidAt = $entry->getCreatedAt();
        }

        $discount = array_sum($order->getItems()->map(static fn (OrderItem $item): int => $item->getLineTotalMinor())->toArray()) + $order->getShippingMinor() - $order->getTotalMinor();
        $converted = $payment !== null && $payment->getCurrency() === NairaRateService::CURRENCY;

        return [
            'order_number' => $order->getOrderNumber(),
            'order_date' => $date($order->getCreatedAt()),
            'paid_at' => $date($paidAt),
            'reference' => $payment?->getProviderReference(),
            'order_status' => $order->getStatus(),
            'items' => array_map(fn (OrderItem $item): array => ['name' => $item->getProductName().(($label = trim((string) $item->getVariantLabel())) === '' ? '' : ' — '.$label), 'quantity' => $item->getQuantity(), 'unit' => $this->money($item->getUnitPriceMinor(), $item->getCurrency(), $locale), 'total' => $this->money($item->getLineTotalMinor(), $item->getCurrency(), $locale)], $order->getItems()->toArray()),
            // Promotions are already in the price of each line: only a reduction of the whole cart is shown apart.
            'discount' => $discount > 0 ? $this->money($discount, $order->getCurrency(), $locale) : null,
            'shipping' => $order->getShippingMinor() > 0 ? $this->money($order->getShippingMinor(), $order->getCurrency(), $locale) : null,
            'total' => $this->money($order->getTotalMinor(), $order->getCurrency(), $locale),
            'network' => $payment?->getChannel() === null ? null : FeexPayCatalog::label($payment->getChannel(), $locale),
            'converted_amount' => $converted ? $this->money($payment->getChargedMinor(), $payment->getCurrency(), $locale) : null,
            'converted_rate' => $converted && $payment->getExchangeRate() !== null ? $this->money(1000, 'XOF', $locale).' = '.$this->money($payment->getExchangeRate(), $payment->getCurrency(), $locale) : null,
            'converted_fees' => $converted && $payment->getChargedMinor() > $payment->getAmountMinor() ? $this->money($payment->getChargedMinor() - $payment->getAmountMinor(), $payment->getCurrency(), $locale) : null,
        ];
    }

    private function money(int $minor, string $currency, string $locale): string
    {
        $isFranc = in_array($currency, ['XOF', 'XAF'], true);

        return number_format($isFranc ? $minor : $minor / 100, $isFranc || ($currency === 'NGN' && $minor % 100 === 0) ? 0 : 2, $locale === 'fr' ? ',' : '.', $locale === 'fr' ? "\u{00A0}" : ',')."\u{00A0}".($isFranc ? 'F CFA' : $currency);
    }

    private function url(string $locale, string $path): string
    {
        return rtrim($this->frontendUrl, '/').'/'.$locale.'/'.$path;
    }
}
