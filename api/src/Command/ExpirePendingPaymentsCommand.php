<?php

namespace App\Command;

use App\Service\PaymentReservationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:payments:expire-pending', description: 'Release stock held by expired payment attempts.')]
final class ExpirePendingPaymentsCommand extends Command
{
    public function __construct(private readonly PaymentReservationService $reservations)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('Expired payment attempts: %d', $this->reservations->expireDue()));
        return Command::SUCCESS;
    }
}
