<?php

namespace App\Command;

use App\Dto\SaveProductVariantInput;
use App\Entity\ProductVariant;
use App\Repository\ProductRepository;
use App\Repository\ProductVariantRepository;
use App\Service\ProductVariantManagementService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:catalog:seed-reference-prices',
    description: 'Create initial XOF-priced catalogue variants with zero stock.',
)]
final class SeedCatalogReferencePricesCommand extends Command
{
    /** @var array<string, int> */
    private const PRICE_BY_BARCODE = [
        '3337875597180' => 10000,
        '3337875597197' => 13860,
        '3337875597388' => 13500,
        '3337875784054' => 14650,
        '3337875597395' => 12500,
        '4005808890576' => 3960,
        '3600542541633' => 12500,
        '3600531411107' => 6800,
        '3600521893500' => 9000,
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepository $products,
        private readonly ProductVariantRepository $variants,
        private readonly ProductVariantManagementService $variantManagement,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $entries = [];
        $skipped = 0;

        foreach (self::PRICE_BY_BARCODE as $barcode => $priceMinor) {
            $product = $this->products->findOneBy(['barcode' => $barcode]);
            if ($product === null) {
                $io->error(sprintf('Catalogue entry not found for GTIN %s; no prices were written.', $barcode));
                return Command::FAILURE;
            }

            $sku = 'SEB-' . $barcode;
            $options = ['format' => (string) $product->getPackageQuantity()];
            $existing = $this->variants->findBySku($sku);
            if ($existing instanceof ProductVariant) {
                if ($existing->getProduct()->getId() !== $product->getId()) {
                    $io->error(sprintf('Internal SKU %s belongs to a different product; no prices were written.', $sku));
                    return Command::FAILURE;
                }
                if ($existing->getPriceMinor() !== $priceMinor || $existing->getCurrency() !== 'XOF' || $existing->getOptions() !== $options || !$existing->isActive()) {
                    $io->error(sprintf('Internal SKU %s exists with different values; refusing to overwrite it.', $sku));
                    return Command::FAILURE;
                }
                ++$skipped;
                continue;
            }

            $entries[] = [$product, $barcode, $sku, $priceMinor, $options];
        }

        $this->entityManager->wrapInTransaction(function () use ($entries): void {
            foreach ($entries as [$product, $barcode, $sku, $priceMinor, $options]) {
                $this->variantManagement->create(
                    $product->getId(),
                    new SaveProductVariantInput(
                        sku: $sku,
                        options: $options,
                        priceMinor: $priceMinor,
                        currency: 'XOF',
                        active: true,
                    ),
                );
            }
        });

        $io->success(sprintf('%d XOF-priced variants created, %d unchanged. Initial inventory remains at zero.', count($entries), $skipped));
        foreach ($entries as [$product, $barcode, $sku, $priceMinor]) {
            $io->writeln(sprintf('%s %s: %s XOF (%s)', $barcode, $product->getId(), number_format($priceMinor, 0, '.', ' '), $sku));
        }

        return Command::SUCCESS;
    }
}
