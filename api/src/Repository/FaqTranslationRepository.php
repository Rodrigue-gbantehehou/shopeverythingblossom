<?php

namespace App\Repository;

use App\Entity\FaqTranslation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<FaqTranslation> */
final class FaqTranslationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FaqTranslation::class);
    }

    /** @param list<string> $faqIds @param list<string> $locales @return array<string, FaqTranslation> */
    public function findForFaqItems(array $faqIds, array $locales): array
    {
        if ($faqIds === []) return [];

        $translations = $this->createQueryBuilder('translation')
            ->innerJoin('translation.faqItem', 'faq')->addSelect('faq')
            ->andWhere('faq.id IN (:faqIds)')
            ->andWhere('translation.locale IN (:locales)')
            ->setParameter('faqIds', $faqIds)
            ->setParameter('locales', $locales)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($translations as $translation) {
            $indexed[$translation->getFaqItem()->getId() . ':' . $translation->getLocale()] = $translation;
        }

        return $indexed;
    }
}
