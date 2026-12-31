<?php

namespace App\Service;

use App\Entity\SiteSetting;
use Doctrine\ORM\EntityManagerInterface;

/** Who is warned when an order is paid. Nothing is sent until the owner has entered an address. */
final readonly class OrderAlertSettingsService
{
    private const KEY = 'order.alerts';
    public const MAX_RECIPIENTS = 5;

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /** @return array{enabled: bool, recipients: list<string>, locale: string} */
    public function get(): array
    {
        $value = $this->entityManager->getRepository(SiteSetting::class)->findOneBy(['key' => self::KEY])?->getValue();
        $value = is_array($value) ? $value : [];

        return [
            'enabled' => ($value['enabled'] ?? false) === true,
            'recipients' => array_values(array_filter($value['recipients'] ?? [], 'is_string')),
            'locale' => ($value['locale'] ?? 'fr') === 'en' ? 'en' : 'fr',
        ];
    }

    /** @return list<string> */
    public function activeRecipients(): array
    {
        $settings = $this->get();

        return $settings['enabled'] ? $settings['recipients'] : [];
    }

    /** @param array<string, mixed> $input */
    public function save(array $input): void
    {
        if (!is_bool($input['enabled'] ?? null) || !is_array($input['recipients'] ?? null) || !in_array($input['locale'] ?? null, ['en', 'fr'], true)) {
            throw new \InvalidArgumentException('enabled, recipients and locale are required.');
        }
        $recipients = [];
        foreach ($input['recipients'] as $recipient) {
            $address = is_string($recipient) ? mb_strtolower(trim($recipient)) : '';
            if (mb_strlen($address) > 190 || filter_var($address, FILTER_VALIDATE_EMAIL) === false) throw new \InvalidArgumentException('Each recipient must be a valid e-mail address.');
            $recipients[$address] = $address;
        }
        if (count($recipients) > self::MAX_RECIPIENTS) throw new \InvalidArgumentException(sprintf('No more than %d recipients are allowed.', self::MAX_RECIPIENTS));
        if ($input['enabled'] && $recipients === []) throw new \InvalidArgumentException('Add a recipient before turning the alerts on.');

        $value = ['enabled' => $input['enabled'], 'recipients' => array_values($recipients), 'locale' => $input['locale']];
        $setting = $this->entityManager->getRepository(SiteSetting::class)->findOneBy(['key' => self::KEY]);
        $setting instanceof SiteSetting ? $setting->setValue($value) : $this->entityManager->persist(new SiteSetting(self::KEY, $value));
        $this->entityManager->flush();
    }
}
