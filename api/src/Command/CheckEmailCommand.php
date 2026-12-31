<?php

namespace App\Command;

use App\Service\TransactionalEmailSender;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Tells why e-mails do not leave. Setting values are never shown. */
#[AsCommand(name: 'app:email:check', description: 'Check the e-mail settings, and send a test when an address is given.')]
final class CheckEmailCommand extends Command
{
    public function __construct(private readonly TransactionalEmailSender $emails)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('address', InputArgument::OPTIONAL, 'Address that receives the test');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $problems = $this->emails->problems();
        foreach (['MAILER_DSN', 'MAILER_FROM_ADDRESS', 'APP_FRONTEND_URL'] as $name) {
            $output->writeln($name.': '.(isset($problems[$name]) ? 'PROBLEM - '.$problems[$name] : 'OK'));
        }
        if ($problems !== []) return Command::FAILURE;

        $address = $input->getArgument('address');
        if (!is_string($address)) {
            $output->writeln('Settings are filled in. Add an address to send a test.');

            return Command::SUCCESS;
        }
        try {
            $this->emails->send($address, 'Test — Blossom Treasure Cosmetics', 'emails/order-alert-test.en.html.twig', 'en', [], 'emails/order-alert-test.en.txt.twig');
        } catch (\Throwable $exception) {
            $output->writeln('NOT SENT: '.TransactionalEmailSender::reason($exception).'.');

            return Command::FAILURE;
        }
        $output->writeln('Accepted by the mail server. Check the inbox and the spam folder.');

        return Command::SUCCESS;
    }
}
