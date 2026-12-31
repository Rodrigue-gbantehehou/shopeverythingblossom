<?php

namespace App\Command;

use App\Service\FeexPayPaymentService;
use App\Service\NairaRateService;
use App\Service\OrderNotificationSender;
use App\Service\PaymentReservationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:payments:expire-pending', description: 'Check pending payments, release expired stock, send waiting order e-mails and update the naira rate.')]
final class ExpirePendingPaymentsCommand extends Command
{
    public function __construct(
        private readonly PaymentReservationService $reservations,
        private readonly FeexPayPaymentService $feexPay,
        private readonly OrderNotificationSender $notifications,
        private readonly NairaRateService $nairaRate,
    )
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Read the real FeexPay status first: a payment that succeeded must not expire.
        $output->writeln(sprintf('Checked FeexPay payments: %d', $this->feexPay->reconcile()));
        $output->writeln(sprintf('Expired payment attempts: %d', $this->reservations->expireDue()));
        // Also retries the order e-mails that the mail server refused.
        $output->writeln(sprintf('Sent order e-mails: %d', $this->notifications->sendDue()));
        // Last on purpose: a slow rate source never delays the payments.
        if ($this->nairaRate->refreshIfDue()) $output->writeln('Updated the naira rate.');
        $current = $this->nairaRate->current();
        $output->writeln($current === null ? 'Naira rate: none, payments from Nigeria are off' : sprintf('Naira rate: 1,000 F CFA = %s NGN (%s)', NairaRateService::format($current['rate']), $current['date']->format('Y-m-d')));

        return Command::SUCCESS;
    }
}
