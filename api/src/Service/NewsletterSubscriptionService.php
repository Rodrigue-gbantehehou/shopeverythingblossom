<?php

namespace App\Service;

use App\Entity\NewsletterSubscriber;
use Doctrine\ORM\EntityManagerInterface;

final readonly class NewsletterSubscriptionService
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function subscribe(string $email, string $locale): void
    {
        $email = mb_strtolower(trim($email));
        $repository = $this->entityManager->getRepository(NewsletterSubscriber::class);
        $subscriber = $repository->findOneBy(['email' => $email]);

        if ($subscriber instanceof NewsletterSubscriber) {
            if ($subscriber->getUnsubscribedAt() !== null) {
                $subscriber->resubscribe($locale, new \DateTimeImmutable());
                $this->entityManager->flush();
            }

            return;
        }

        $this->entityManager->persist(new NewsletterSubscriber($email, $locale, new \DateTimeImmutable()));
        $this->entityManager->flush();
    }
}
