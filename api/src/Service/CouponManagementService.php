<?php

namespace App\Service;

use App\Dto\SaveCouponInput;
use App\Entity\Coupon;
use App\Entity\CouponTranslation;
use App\Exception\CouponManagementException;
use App\Repository\CouponRepository;
use Doctrine\ORM\EntityManagerInterface;

final class CouponManagementService
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly CouponRepository $coupons) {}

    /** @return array{items: list<array<string,mixed>>, total: int} */
    public function list(int $page, int $size): array
    {
        return ['items' => array_map($this->serialize(...), $this->coupons->findAdminPage($page, $size)), 'total' => $this->coupons->countAll()];
    }

    /** @return array<string,mixed>|null */
    public function get(string $id): ?array
    {
        $coupon = $this->coupons->find($id);
        return $coupon === null ? null : $this->serialize($coupon);
    }

    /** @return array<string,mixed> */
    public function create(SaveCouponInput $input): array
    {
        $this->validate($input);
        if ($this->coupons->findByCode($input->code) !== null) throw new CouponManagementException('coupon_code_already_exists', 'This coupon code already exists.', 409, 'code');
        $coupon = new Coupon(strtoupper(trim($input->code)), $input->discountType, $input->discountValue);
        $this->apply($coupon, $input);
        $this->entityManager->persist($coupon);
        $this->entityManager->flush();
        return $this->serialize($coupon);
    }

    /** @return array<string,mixed>|null */
    public function update(string $id, SaveCouponInput $input): ?array
    {
        $coupon = $this->coupons->find($id);
        if ($coupon === null) return null;
        $this->validate($input);
        $other = $this->coupons->findByCode($input->code);
        if ($other !== null && $other->getId() !== $coupon->getId()) throw new CouponManagementException('coupon_code_already_exists', 'This coupon code already exists.', 409, 'code');
        $coupon->setCode($input->code)->setDiscountType($input->discountType)->setDiscountValue($input->discountValue);
        $this->apply($coupon, $input);
        $this->entityManager->flush();
        return $this->serialize($coupon);
    }

    private function validate(SaveCouponInput $input): void
    {
        if (!array_key_exists('en', $input->translations)) throw new CouponManagementException('english_translation_required', 'An English coupon translation is required.', 422, 'translations.en');
        if ($input->discountType === 'percent' && $input->discountValue > 100) throw new CouponManagementException('invalid_coupon_value', 'Percentage discount must be between 1 and 100.', 422, 'discountValue');
        if ($input->discountType === 'fixed' && $input->currency === null) throw new CouponManagementException('coupon_currency_required', 'A currency is required for fixed amount discounts.', 422, 'currency');
        $startsAt = $this->parseUtc($input->startsAt);
        $endsAt = $this->parseUtc($input->endsAt);
        if ($startsAt !== null && $endsAt !== null && $endsAt <= $startsAt) throw new CouponManagementException('invalid_coupon_period', 'The end date must be later than the start date.', 422, 'endsAt');
        foreach ($input->translations as $locale => $fields) {
            if (!in_array($locale, ['en', 'fr'], true) || !is_array($fields) || array_diff(array_keys($fields), ['label', 'description']) !== []) throw new CouponManagementException('invalid_coupon_translation', 'Translations must use en or fr and contain label and optional description.', 422, 'translations');
            if (!is_string($fields['label'] ?? null) || trim($fields['label']) === '' || iconv_strlen(trim($fields['label']), 'UTF-8') > 180) throw new CouponManagementException('invalid_coupon_translation', 'Each translation requires a label of at most 180 characters.', 422, sprintf('translations.%s.label', $locale));
            if (isset($fields['description']) && (!is_string($fields['description']) || iconv_strlen($fields['description'], 'UTF-8') > 65535)) throw new CouponManagementException('invalid_coupon_translation', 'The description must be text.', 422, sprintf('translations.%s.description', $locale));
        }
    }

    private function apply(Coupon $coupon, SaveCouponInput $input): void
    {
        $coupon->setCurrency($input->currency)->setStartsAt($this->parseUtc($input->startsAt))->setEndsAt($this->parseUtc($input->endsAt))->setUsageLimit($input->usageLimit)->setActive($input->active);
        $translations = [];
        foreach ($input->translations as $locale => $fields) {
            $translation = new CouponTranslation($locale, trim($fields['label']));
            $translation->setDescription(isset($fields['description']) ? trim($fields['description']) : null);
            $translations[] = $translation;
        }
        $coupon->replaceTranslations($translations);
    }

    /** @return array<string,mixed> */
    private function serialize(Coupon $coupon): array
    {
        $translations = [];
        foreach ($coupon->getTranslations() as $translation) $translations[$translation->getLocale()] = ['label' => $translation->getLabel(), 'description' => $translation->getDescription()];
        ksort($translations);
        $utc = new \DateTimeZone('UTC');
        return ['id' => $coupon->getId(), 'code' => $coupon->getCode(), 'discountType' => $coupon->getDiscountType(), 'discountValue' => $coupon->getDiscountValue(), 'currency' => $coupon->getCurrency(), 'startsAt' => $coupon->getStartsAt()?->setTimezone($utc)->format(DATE_ATOM), 'endsAt' => $coupon->getEndsAt()?->setTimezone($utc)->format(DATE_ATOM), 'usageLimit' => $coupon->getUsageLimit(), 'usageCount' => $coupon->getUsageCount(), 'active' => $coupon->isActive(), 'translations' => $translations];
    }

    private function parseUtc(?string $value): ?\DateTimeImmutable
    {
        if ($value === null) return null;
        try {
            $date = new \DateTimeImmutable($value);
            $errors = \DateTimeImmutable::getLastErrors();
            if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) throw new \InvalidArgumentException('Invalid date.');
            return $date->setTimezone(new \DateTimeZone('UTC'));
        }
        catch (\Throwable) { throw new CouponManagementException('invalid_coupon_period', 'Coupon dates must be valid ISO 8601 timestamps with a timezone.', 422, 'startsAt'); }
    }
}
