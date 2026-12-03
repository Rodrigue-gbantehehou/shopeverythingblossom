<?php

namespace App\Service;

use App\Dto\AdjustInventoryInput;
use App\Dto\SaveProductVariantInput;
use App\Entity\InventoryMovement;
use App\Entity\InventoryStock;
use App\Entity\Product;
use App\Entity\ProductVariant;
use App\Exception\CatalogManagementException;
use App\Repository\ProductRepository;
use App\Repository\ProductVariantRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class ProductVariantManagementService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepository $products,
        private readonly ProductVariantRepository $variants,
    ) {
    }

    /** @return array<string, mixed> */
    public function create(string $productId, SaveProductVariantInput $input): array
    {
        $product = $this->products->find($productId);
        if (!$product instanceof Product) {
            throw new CatalogManagementException('product_not_found', 'Product not found.', 404);
        }
        $this->assertUniqueSku($input->sku);
        $this->validateOptions($input->options);

        $variant = new ProductVariant(trim($input->sku), $input->options, $input->priceMinor, $input->currency);
        $variant->setActive($input->active);
        $variant->setBackorderAllowed($input->allowBackorder);
        $stock = new InventoryStock();
        $variant->setInventory($stock);
        $product->addVariant($variant);
        $this->entityManager->persist($variant);
        $this->entityManager->persist($stock);
        $this->entityManager->flush();

        return $this->serialize($variant);
    }

    /** @return array<string, mixed>|null */
    public function update(string $id, SaveProductVariantInput $input): ?array
    {
        $variant = $this->variants->findForAdministration($id);
        if ($variant === null) {
            return null;
        }
        $existingSku = $this->variants->findBySku(trim($input->sku));
        if ($existingSku !== null && $existingSku->getId() !== $variant->getId()) {
            throw new CatalogManagementException('variant_sku_already_exists', 'This SKU already exists.', 409, 'sku');
        }
        $this->validateOptions($input->options);
        $variant->setSku(trim($input->sku))
            ->setOptions($input->options)
            ->setPriceMinor($input->priceMinor)
            ->setCurrency($input->currency)
            ->setActive($input->active)
            ->setBackorderAllowed($input->allowBackorder);
        $this->entityManager->flush();

        return $this->serialize($variant);
    }

    /** @return array<string, mixed>|null */
    public function adjustInventory(string $id, AdjustInventoryInput $input): ?array
    {
        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($id, $input): ?array {
            $variant = $entityManager->find(ProductVariant::class, $id, LockMode::PESSIMISTIC_WRITE);
            if (!$variant instanceof ProductVariant) {
                return null;
            }
            $stock = $variant->getInventory();
            if ($stock === null) {
                $stock = new InventoryStock();
                $variant->setInventory($stock);
                $entityManager->persist($stock);
            } else {
                $entityManager->lock($stock, LockMode::PESSIMISTIC_WRITE);
            }

            $newOnHand = $stock->getOnHand() + $input->quantityDelta;
            if ($newOnHand < $stock->getReserved()) {
                throw new CatalogManagementException('inventory_below_reserved', 'On-hand stock cannot be reduced below the reserved quantity.', 409, 'quantityDelta');
            }
            $stock->setOnHand($newOnHand);
            $movement = new InventoryMovement($variant, $input->quantityDelta, $input->reason);
            $movement->setReference($input->reference !== null ? trim($input->reference) : null);
            $entityManager->persist($movement);
            $entityManager->flush();

            return [
                'variantId' => $variant->getId(),
                'onHand' => $stock->getOnHand(),
                'reserved' => $stock->getReserved(),
                'available' => $stock->getAvailable(),
                'movement' => [
                    'id' => $movement->getId(),
                    'quantityDelta' => $movement->getQuantityDelta(),
                    'reason' => $movement->getReason(),
                    'reference' => $movement->getReference(),
                    'createdAt' => $movement->getCreatedAt()->format(DATE_ATOM),
                ],
            ];
        });
    }

    /**
     * Set absolute physical stock targets atomically. Reapplying the same targets is a no-op.
     *
     * @param list<array{variantId: string, targetOnHand: int}> $targets
     */
    public function synchronizeInventoryTargets(array $targets, string $reference): int
    {
        $reference = trim($reference);
        if ($reference === '' || iconv_strlen($reference, 'UTF-8') > 190) {
            throw new \InvalidArgumentException('The stock import reference must contain 1 to 190 characters.');
        }

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($targets, $reference): int {
            $changed = 0;
            foreach ($targets as $target) {
                $variant = $entityManager->find(ProductVariant::class, $target['variantId'], LockMode::PESSIMISTIC_WRITE);
                if (!$variant instanceof ProductVariant) {
                    throw new \RuntimeException(sprintf('Variant %s no longer exists; the import was rolled back.', $target['variantId']));
                }

                $stock = $variant->getInventory();
                if ($stock === null) {
                    $stock = new InventoryStock();
                    $variant->setInventory($stock);
                    $entityManager->persist($stock);
                } else {
                    $entityManager->lock($stock, LockMode::PESSIMISTIC_WRITE);
                }

                $delta = $target['targetOnHand'] - $stock->getOnHand();
                if ($delta === 0) {
                    continue;
                }
                if (abs($delta) > 1_000_000) {
                    throw new \RuntimeException(sprintf('The adjustment for SKU %s exceeds the 1,000,000 unit movement limit; the import was rolled back.', $variant->getSku()));
                }
                if ($target['targetOnHand'] < $stock->getReserved()) {
                    throw new \RuntimeException(sprintf('Target stock for SKU %s is below its %d reserved units; the import was rolled back.', $variant->getSku(), $stock->getReserved()));
                }

                $stock->setOnHand($target['targetOnHand']);
                $movement = new InventoryMovement($variant, $delta, 'correction');
                $movement->setReference($reference);
                $entityManager->persist($movement);
                ++$changed;
            }

            $entityManager->flush();

            return $changed;
        });
    }

    private function assertUniqueSku(string $sku): void
    {
        if ($this->variants->findBySku(trim($sku)) !== null) {
            throw new CatalogManagementException('variant_sku_already_exists', 'This SKU already exists.', 409, 'sku');
        }
    }

    /** @param array<string, scalar|null> $options */
    private function validateOptions(array $options): void
    {
        foreach ($options as $name => $value) {
            if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_-]{0,39}$/', $name) || (!is_string($value) && $value !== null)) {
                throw new CatalogManagementException('invalid_variant_options', 'Variant option keys must be valid and values must be strings or null.', 422, 'options');
            }
            if (is_string($value) && iconv_strlen($value, 'UTF-8') > 120) {
                throw new CatalogManagementException('invalid_variant_options', 'Variant option values cannot exceed 120 characters.', 422, 'options');
            }
        }
    }

    /** @return array<string, mixed> */
    private function serialize(ProductVariant $variant): array
    {
        $stock = $variant->getInventory();
        return [
            'id' => $variant->getId(),
            'productId' => $variant->getProduct()->getId(),
            'sku' => $variant->getSku(),
            'options' => $variant->getOptions(),
            'price' => ['amountMinor' => $variant->getPriceMinor(), 'currency' => $variant->getCurrency()],
            'active' => $variant->isActive(),
            'allowBackorder' => $variant->isBackorderAllowed(),
            'inventory' => $stock === null ? null : [
                'onHand' => $stock->getOnHand(),
                'reserved' => $stock->getReserved(),
                'available' => $stock->getAvailable(),
            ],
        ];
    }
}
