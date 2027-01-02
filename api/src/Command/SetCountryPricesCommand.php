<?php

namespace App\Command;

use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** One-off: prices given by the shop on 2027-01-02. Afterwards they are changed in the administration. */
#[AsCommand(name: 'app:catalog:set-country-prices', description: 'Fill the empty naira and cedi prices of the four Papaye Royale products. Shows them only, unless --apply is given.')]
final class SetCountryPricesCommand extends Command
{
    /** Slug in production => F CFA, naira, cedi. */
    private const PRICES = [
        'btc-papaye-royale-body-oil-250ml-feb88c8b' => [5000, 11800, 98],
        'btc-papaye-royale-body-oil-120ml-e079878e' => [2500, 5900, 49],
        'btc-papaye-royale-body-wash-gel-1ltr-4792f730' => [3000, 7000, 59],
        'btc-papaye-royale-combo-body-wash-gel-1ltr-body-oil-250ml-2ec2a532' => [7000, 16500, 137],
    ];

    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly ProductRepository $products)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Save the prices.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $changed = 0;
        foreach (self::PRICES as $slug => [$xof, $ngn, $ghs]) {
            $product = $this->products->findBySlug($slug);
            if ($product === null) {
                $io->warning(sprintf('%s: not found.', $slug));
                continue;
            }
            // The F CFA price belongs to the administration: a difference is only reported.
            if ($product->getPriceMinor() !== $xof) $io->warning(sprintf('%s: the price is %s F CFA, the shop gave %d.', $slug, $product->getPriceMinor() ?? '-', $xof));
            foreach (['NGN' => [$product->getPriceNgnMinor(), $ngn, $product->setPriceNgnMinor(...)], 'GHS' => [$product->getPriceGhsMinor(), $ghs, $product->setPriceGhsMinor(...)]] as $currency => [$current, $price, $set]) {
                if ($current !== null) {
                    $io->writeln(sprintf('%s: %s %s kept.', $slug, $current / 100, $currency));
                    continue;
                }
                $set($price * 100);
                ++$changed;
                $io->writeln(sprintf('%s: %d %s.', $slug, $price, $currency));
            }
        }
        if (!$input->getOption('apply')) {
            $io->note(sprintf('%d prices to fill. Nothing was saved: run again with --apply.', $changed));

            return Command::SUCCESS;
        }
        $this->entityManager->flush();
        $io->success(sprintf('%d prices saved.', $changed));

        return Command::SUCCESS;
    }
}
