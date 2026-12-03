<?php

namespace App\Service;

use App\Entity\ProductPromotion;
use App\Entity\ProductVariant;
use App\Repository\ProductPromotionRepository;

final class ProductPromotionPricingService
{
    public function __construct(private readonly ProductPromotionRepository $promotions) {}

    /** @param list<ProductVariant> $variants @return array<string, ProductPromotion> */
    public function findActive(array $variants, ?\DateTimeImmutable $now = null): array
    {
        return $this->promotions->findActiveForVariantIds(
            array_map(static fn (ProductVariant $variant): string => $variant->getId(), $variants),
            $now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
        );
    }

    /** @return array{amountMinor:int,promotion:?array<string,mixed>} */
    public function apply(?ProductPromotion $promotion, int $regularAmountMinor, string $currency): array
    {
        if ($promotion === null || ($promotion->getDiscountType() === 'fixed' && $promotion->getCurrency() !== strtoupper($currency))) {
            return ['amountMinor' => $regularAmountMinor, 'promotion' => null];
        }
        $discount = $promotion->getDiscountType() === 'percent'
            ? intdiv($regularAmountMinor * $promotion->getDiscountValue(), 100)
            : min($regularAmountMinor, $promotion->getDiscountValue());
        return [
            'amountMinor' => $regularAmountMinor - $discount,
            'promotion' => [
                'id' => $promotion->getId(),
                'discountType' => $promotion->getDiscountType(),
                'discountValue' => $promotion->getDiscountValue(),
                'currency' => $promotion->getCurrency(),
                'startsAt' => $promotion->getStartsAt()->format(DATE_ATOM),
                'endsAt' => $promotion->getEndsAt()->format(DATE_ATOM),
            ],
        ];
    }
}
