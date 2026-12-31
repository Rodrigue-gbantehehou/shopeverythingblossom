<?php

namespace App\Command;

use App\Activity\ActivityChainKeeper;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:activity:verify', description: 'Check that no line of the activity log was changed or removed directly in the database.')]
final class VerifyActivityCommand extends Command
{
    private const SHOWN = 20;

    public function __construct(private readonly ActivityChainKeeper $chain)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->chain->verify();
        $output->writeln(sprintf('Lines checked: %d%s', $result['lines'], $result['first'] === null ? '' : sprintf(' (from %s to %s)', $result['first'], $result['last'])));
        if ($result['waiting'] > 0) $output->writeln(sprintf('Lines written during the check, not checked yet: %d', $result['waiting']));
        if ($result['problems'] === []) {
            $output->writeln('The activity log is complete and unchanged.');

            return Command::SUCCESS;
        }
        foreach (array_slice($result['problems'], 0, self::SHOWN) as $problem) $output->writeln('- '.$problem);
        if (count($result['problems']) > self::SHOWN) $output->writeln(sprintf('... and %d more.', count($result['problems']) - self::SHOWN));
        $output->writeln('The activity log was changed outside the site. If every line is listed, APP_SECRET was probably replaced.');

        return Command::FAILURE;
    }
}
