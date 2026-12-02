<?php

namespace App\Command;

use App\Entity\ProductVariant;
use App\Repository\ProductVariantRepository;
use App\Service\ProductVariantManagementService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:inventory:sync-stock',
    description: 'Synchronize existing active product variant stock from a CSV inventory count.',
)]
final class SyncInventoryFromCsvCommand extends Command
{
    public function __construct(
        private readonly ProductVariantRepository $variants,
        private readonly ProductVariantManagementService $inventory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::OPTIONAL, 'CSV containing sku and target_on_hand columns.')
            ->addOption('export-template', null, InputOption::VALUE_REQUIRED, 'Write a CSV template for active products to this path.')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Apply the validated target quantities. Without this option the command is a dry run.')
            ->addOption('reference', null, InputOption::VALUE_REQUIRED, 'Inventory count reference recorded on each stock movement (required with --apply).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $templatePath = $input->getOption('export-template');

        if (is_string($templatePath) && $templatePath !== '') {
            return $this->exportTemplate($templatePath, $io);
        }

        $path = $input->getArgument('file');
        if (!is_string($path) || $path === '') {
            $io->error('Provide a CSV file, or use --export-template=PATH to generate a template from the existing active catalogue.');
            return Command::INVALID;
        }

        $apply = (bool) $input->getOption('apply');
        $reference = $input->getOption('reference');
        if ($apply && (!is_string($reference) || trim($reference) === '' || iconv_strlen(trim($reference), 'UTF-8') > 190)) {
            $io->error('Applying stock requires --reference with 1 to 190 characters. Use a real stocktake reference/date.');
            return Command::INVALID;
        }

        try {
            $plans = $this->readPlans($path);
        } catch (\Throwable $exception) {
            $io->error($exception->getMessage());
            return Command::FAILURE;
        }

        if ($plans === []) {
            $io->warning('No target quantities were supplied. The database was not changed.');
            return Command::SUCCESS;
        }

        $rows = [];
        $targets = [];
        $changeCount = 0;
        foreach ($plans as $plan) {
            $variant = $this->variants->findBySku($plan['sku']);
            if (!$variant instanceof ProductVariant) {
                $io->error(sprintf('Unknown SKU %s. No stock was changed.', $plan['sku']));
                return Command::FAILURE;
            }
            $variant = $this->variants->findForAdministration($variant->getId());
            if (!$variant instanceof ProductVariant || !$variant->isActive() || !$variant->getProduct()->isActive()) {
                $io->error(sprintf('SKU %s is not an active product variant. No stock was changed.', $plan['sku']));
                return Command::FAILURE;
            }

            $current = $variant->getInventory()?->getOnHand() ?? 0;
            $reserved = $variant->getInventory()?->getReserved() ?? 0;
            $delta = $plan['targetOnHand'] - $current;
            if (abs($delta) > 1_000_000) {
                $io->error(sprintf('SKU %s changes by more than 1,000,000 units. No stock was changed.', $plan['sku']));
                return Command::FAILURE;
            }
            if ($plan['targetOnHand'] < $reserved) {
                $io->error(sprintf('Target for SKU %s is below its %d reserved units. No stock was changed.', $plan['sku'], $reserved));
                return Command::FAILURE;
            }

            $rows[] = [$plan['sku'], $variant->getProduct()->getSlug(), $current, $reserved, $plan['targetOnHand'], sprintf('%+d', $delta)];
            $targets[] = ['variantId' => $variant->getId(), 'targetOnHand' => $plan['targetOnHand']];
            if ($delta !== 0) {
                ++$changeCount;
            }
        }

        $io->table(['SKU', 'Product slug', 'On hand', 'Reserved', 'Target', 'Delta'], $rows);
        if (!$apply) {
            $io->success(sprintf('Validated %d SKU targets; %d will change. Dry run only: no database writes were made.', count($targets), $changeCount));
            $io->text('Review the CSV, then rerun with --apply --reference="inventory-count-YYYY-MM-DD" on the production server.');
            return Command::SUCCESS;
        }

        try {
            $changed = $this->inventory->synchronizeInventoryTargets($targets, trim((string) $reference));
        } catch (\Throwable $exception) {
            $io->error($exception->getMessage());
            return Command::FAILURE;
        }

        $io->success(sprintf('Stock targets applied for %d variants; %d movement records created. Reference: %s', count($targets), $changed, trim((string) $reference)));
        return Command::SUCCESS;
    }

    private function exportTemplate(string $path, SymfonyStyle $io): int
    {
        $handle = @fopen($path, 'x');
        if ($handle === false) {
            $io->error(sprintf('Cannot create %s. Choose a new path; existing files are never overwritten.', $path));
            return Command::FAILURE;
        }

        try {
            fputcsv($handle, ['sku', 'product_slug', 'current_on_hand', 'reserved', 'target_on_hand']);
            foreach ($this->variants->findActiveForStockTemplate() as $variant) {
                fputcsv($handle, [
                    $variant->getSku(),
                    $variant->getProduct()->getSlug(),
                    $variant->getInventory()?->getOnHand() ?? 0,
                    $variant->getInventory()?->getReserved() ?? 0,
                    '',
                ]);
            }
        } catch (\Throwable $exception) {
            fclose($handle);
            @unlink($path);
            $io->error(sprintf('Could not write stock template: %s', $exception->getMessage()));
            return Command::FAILURE;
        }

        fclose($handle);
        $io->success(sprintf('Stock template exported to %s. Fill target_on_hand only with physically counted quantities.', $path));
        return Command::SUCCESS;
    }

    /** @return list<array{sku: string, targetOnHand: int}> */
    private function readPlans(string $path): array
    {
        $handle = @fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException(sprintf('Cannot read CSV file %s.', $path));
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                throw new \RuntimeException('CSV file is empty.');
            }
            $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
            rewind($handle);
            $headers = fgetcsv($handle, 0, $delimiter, '"', '\\');
            if (!is_array($headers)) {
                throw new \RuntimeException('CSV header is invalid.');
            }
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]) ?? (string) $headers[0];
            $headers = array_map(static fn (mixed $header): string => strtolower(trim((string) $header)), $headers);
            $skuIndex = array_search('sku', $headers, true);
            $targetIndex = array_search('target_on_hand', $headers, true);
            if ($skuIndex === false || $targetIndex === false || count($headers) !== count(array_unique($headers))) {
                throw new \RuntimeException('CSV must contain unique sku and target_on_hand columns. Use --export-template to generate the expected layout.');
            }

            $plans = [];
            $seen = [];
            $line = 1;
            while (($values = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                ++$line;
                if ($values === [null] || $values === []) {
                    continue;
                }
                if (count($values) !== count($headers)) {
                    throw new \RuntimeException(sprintf('CSV line %d has %d columns; expected %d.', $line, count($values), count($headers)));
                }

                $sku = trim((string) ($values[$skuIndex] ?? ''));
                $rawTarget = trim((string) ($values[$targetIndex] ?? ''));
                if ($sku === '' && $rawTarget === '') {
                    continue;
                }
                if ($sku === '' || $rawTarget === '') {
                    throw new \RuntimeException(sprintf('CSV line %d must provide both sku and target_on_hand, or leave both blank.', $line));
                }
                if (!ctype_digit($rawTarget) || (int) $rawTarget > 1_000_000) {
                    throw new \RuntimeException(sprintf('CSV line %d target_on_hand must be a whole number from 0 to 1,000,000.', $line));
                }
                $key = strtoupper($sku);
                if (isset($seen[$key])) {
                    throw new \RuntimeException(sprintf('CSV line %d repeats SKU %s.', $line, $sku));
                }
                $seen[$key] = true;
                $plans[] = ['sku' => $sku, 'targetOnHand' => (int) $rawTarget];
            }

            return $plans;
        } finally {
            fclose($handle);
        }
    }
}
