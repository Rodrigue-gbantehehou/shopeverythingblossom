<?php

namespace App\Service;

use App\Dto\SaveProductPromotionInput;
use App\Entity\ProductPromotion;
use App\Entity\ProductVariant;
use App\Exception\ProductPromotionException;
use App\Repository\ProductPromotionRepository;
use App\Repository\ProductVariantRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class ProductPromotionManagementService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductPromotionRepository $promotions,
        private readonly ProductVariantRepository $variants,
    ) {
    }

    /** @return array{items:list<array<string,mixed>>,total:int} */
    public function list(int $page, int $size): array
    {
        return ['items' => array_map($this->serialize(...), $this->promotions->findAdminPage($page, $size)), 'total' => $this->promotions->countAll()];
    }

    /** @return array<string,mixed>|null */
    public function get(string $id): ?array
    {
        $promotion = $this->promotions->find($id);
        return $promotion === null ? null : $this->serialize($promotion);
    }

    /** @return array<string,mixed> */
    public function create(SaveProductPromotionInput $input): array
    {
        return $this->entityManager->wrapInTransaction(function () use ($input): array {
            [$variant, $startsAt, $endsAt] = $this->validate($input);
            if ($input->active) {
                $this->entityManager->lock($variant, LockMode::PESSIMISTIC_WRITE);
                if ($this->promotions->hasOverlap($variant, $startsAt, $endsAt)) {
                    throw new ProductPromotionException('promotion_period_overlap', 'This variant already has an active promotion during this period.', 409, 'startsAt');
                }
            }
            $promotion = new ProductPromotion($variant, $input->discountType, $input->discountValue, $input->currency, $startsAt, $endsAt);
            $promotion->setActive($input->active);
            $this->entityManager->persist($promotion);
            $this->entityManager->flush();
            return $this->serialize($promotion);
        });
    }

    /** @return array<string,mixed>|null */
    public function update(string $id, SaveProductPromotionInput $input): ?array
    {
        return $this->entityManager->wrapInTransaction(function () use ($id, $input): ?array {
            $promotion = $this->promotions->find($id);
            if (!$promotion instanceof ProductPromotion) return null;
            [$variant, $startsAt, $endsAt] = $this->validate($input);
            if ($input->active) {
                $this->entityManager->lock($variant, LockMode::PESSIMISTIC_WRITE);
                if ($this->promotions->hasOverlap($variant, $startsAt, $endsAt, $promotion->getId())) {
                    throw new ProductPromotionException('promotion_period_overlap', 'This variant already has an active promotion during this period.', 409, 'startsAt');
                }
            }
            $promotion->setVariant($variant)->setDiscountType($input->discountType)->setDiscountValue($input->discountValue)->setCurrency($input->currency)->setStartsAt($startsAt)->setEndsAt($endsAt)->setActive($input->active);
            $this->entityManager->flush();
            return $this->serialize($promotion);
        });
    }

    /** @return array{ProductVariant,\DateTimeImmutable,\DateTimeImmutable} */
    private function validate(SaveProductPromotionInput $input): array
    {
        $variant = $this->variants->findForAdministration(strtolower($input->variantId));
        if (!$variant instanceof ProductVariant) throw new ProductPromotionException('variant_not_found', 'Variant not found.', 404, 'variantId');
        if ($input->discountType === 'percent' && ($input->discountValue < 1 || $input->discountValue > 100)) {
            throw new ProductPromotionException('invalid_promotion_value', 'Percentage discount must be between 1 and 100.', 422, 'discountValue');
        }
        if ($input->discountType === 'fixed' && ($input->currency === null || $input->currency === '')) {
            throw new ProductPromotionException('promotion_currency_required', 'A currency is required for a fixed amount discount.', 422, 'currency');
        }
        if ($input->discountType === 'percent' && $input->currency !== null) {
            throw new ProductPromotionException('promotion_currency_not_allowed', 'Percentage discounts do not use a currency.', 422, 'currency');
        }
        try {
            $utc = new \DateTimeZone('UTC');
            $parsedStartsAt = new \DateTimeImmutable($input->startsAt);
            $parsedEndsAt = new \DateTimeImmutable($input->endsAt);
            $startErrors = \DateTimeImmutable::getLastErrors();
            if (is_array($startErrors) && ($startErrors['warning_count'] > 0 || $startErrors['error_count'] > 0)) throw new \InvalidArgumentException('Invalid start date.');
            $endErrors = \DateTimeImmutable::getLastErrors();
            if (is_array($endErrors) && ($endErrors['warning_count'] > 0 || $endErrors['error_count'] > 0)) throw new \InvalidArgumentException('Invalid end date.');
            $startsAt = $parsedStartsAt->setTimezone($utc);
            $endsAt = $parsedEndsAt->setTimezone($utc);
        } catch (\Throwable) {
            throw new ProductPromotionException('invalid_promotion_period', 'Promotion dates must be valid ISO 8601 timestamps with a timezone.', 422, 'startsAt');
        }
        if ($endsAt <= $startsAt) throw new ProductPromotionException('invalid_promotion_period', 'The end date must be later than the start date.', 422, 'endsAt');
        return [$variant, $startsAt, $endsAt];
    }

    /** @return array<string,mixed> */
    private function serialize(ProductPromotion $promotion): array
    {
        $product = $promotion->getVariant()->getProduct();
        $productName = $product->getSlug();
        foreach ($product->getTranslations() as $translation) {
            if ($translation->getLocale() === 'en') {
                $productName = $translation->getName();
                break;
            }
        }
        return [
            'id' => $promotion->getId(),
            'variantId' => $promotion->getVariant()->getId(),
            'productName' => $productName,
            'sku' => $promotion->getVariant()->getSku(),
            'productId' => $promotion->getVariant()->getProduct()->getId(),
            'discountType' => $promotion->getDiscountType(),
            'discountValue' => $promotion->getDiscountValue(),
            'currency' => $promotion->getCurrency(),
            'startsAt' => $promotion->getStartsAt()->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM),
            'endsAt' => $promotion->getEndsAt()->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM),
            'active' => $promotion->isActive(),
        ];
    }
}
