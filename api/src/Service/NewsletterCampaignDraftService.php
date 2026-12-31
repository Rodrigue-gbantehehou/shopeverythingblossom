<?php

namespace App\Service;

use App\Dto\SaveNewsletterCampaignInput;
use App\Entity\NewsletterCampaign;
use App\Entity\NewsletterCampaignTranslation;
use App\Entity\NewsletterSubscriber;
use Doctrine\ORM\EntityManagerInterface;

final class NewsletterCampaignDraftService
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** @return array{items:list<array<string,mixed>>,total:int} */
    public function list(int $page, int $size): array
    {
        $repository = $this->entityManager->getRepository(NewsletterCampaign::class);
        $items = $repository->findBy([], ['updatedAt' => 'DESC', 'id' => 'ASC'], $size, ($page - 1) * $size);

        return ['items' => array_map($this->serialize(...), $items), 'total' => $repository->count([])];
    }

    public function get(string $id): ?array
    {
        $campaign = $this->entityManager->find(NewsletterCampaign::class, $id);
        return $campaign instanceof NewsletterCampaign ? $this->serialize($campaign) : null;
    }

    public function create(SaveNewsletterCampaignInput $input): array
    {
        $this->validateTranslations($input->translations);
        $campaign = new NewsletterCampaign($input->name);
        $this->applyTranslations($campaign, $input->translations);
        $this->entityManager->persist($campaign);
        $this->entityManager->flush();

        return $this->serialize($campaign);
    }

    public function update(string $id, SaveNewsletterCampaignInput $input): ?array
    {
        $campaign = $this->entityManager->find(NewsletterCampaign::class, $id);
        if (!$campaign instanceof NewsletterCampaign) {
            return null;
        }
        $this->validateTranslations($input->translations);
        $campaign->setName($input->name);
        $this->applyTranslations($campaign, $input->translations);
        $this->entityManager->flush();

        return $this->serialize($campaign);
    }

    public function delete(string $id): bool
    {
        $campaign = $this->entityManager->find(NewsletterCampaign::class, $id);
        if (!$campaign instanceof NewsletterCampaign) {
            return false;
        }
        $this->entityManager->remove($campaign);
        $this->entityManager->flush();
        return true;
    }

    /**
     * Counts eligible opt-in recipients without returning or sending to addresses.
     * Eligibility is fixed to confirmed and not unsubscribed; campaign send is deliberately unavailable.
     *
     * @return array{campaign:array<string,mixed>,sendEnabled:false,eligibleRecipients:int,eligibleByLocale:array<string,int>}
     */
    public function preview(string $id): ?array
    {
        $campaign = $this->entityManager->find(NewsletterCampaign::class, $id);
        if (!$campaign instanceof NewsletterCampaign) {
            return null;
        }

        $counts = [];
        foreach (['en', 'fr'] as $locale) {
            $counts[$locale] = (int) $this->entityManager->createQueryBuilder()
                ->select('COUNT(subscriber.id)')
                ->from(NewsletterSubscriber::class, 'subscriber')
                ->andWhere('subscriber.locale = :locale')
                ->andWhere('subscriber.confirmedAt IS NOT NULL')
                ->andWhere('subscriber.unsubscribedAt IS NULL')
                ->setParameter('locale', $locale)
                ->getQuery()
                ->getSingleScalarResult();
        }

        return [
            'campaign' => $this->serialize($campaign),
            'sendEnabled' => false,
            'eligibleRecipients' => array_sum($counts),
            'eligibleByLocale' => $counts,
        ];
    }

    /** @param array<string, mixed> $translations */
    private function validateTranslations(array $translations): void
    {
        if (!isset($translations['en']) || array_diff(array_keys($translations), ['en', 'fr']) !== []) {
            throw new \InvalidArgumentException('English translation is required; only en and fr are supported.');
        }
        foreach ($translations as $locale => $translation) {
            if (!is_array($translation)
                || !is_string($translation['subject'] ?? null)
                || trim($translation['subject']) === ''
                || mb_strlen($translation['subject']) > 180
                || !is_string($translation['body'] ?? null)
                || trim($translation['body']) === ''
                || mb_strlen($translation['body']) > 20000) {
                throw new \InvalidArgumentException(sprintf('The %s campaign translation is invalid.', $locale));
            }
        }
    }

    /** @param array<string, array{subject:string,body:string}> $translations */
    private function applyTranslations(NewsletterCampaign $campaign, array $translations): void
    {
        $list = [];
        foreach ($translations as $locale => $translation) $list[] = new NewsletterCampaignTranslation($locale, $translation['subject'], $translation['body']);
        $campaign->replaceTranslations($list);
    }

    /** @return array<string,mixed> */
    private function serialize(NewsletterCampaign $campaign): array
    {
        $translations = [];
        foreach ($campaign->getTranslations() as $translation) {
            $translations[$translation->getLocale()] = ['subject' => $translation->getSubject(), 'body' => $translation->getBody()];
        }

        return [
            'id' => $campaign->getId(),
            'name' => $campaign->getName(),
            'status' => 'draft',
            'sendEnabled' => false,
            'translations' => $translations,
            'createdAt' => $campaign->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $campaign->getUpdatedAt()->format(DATE_ATOM),
        ];
    }
}
