<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** One line of the activity log. Written once by App\Activity\ActivityRecorder; nothing in the application changes it afterwards. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'activity_log')]
#[ORM\UniqueConstraint(name: 'uniq_activity_seq', columns: ['seq'])]
#[ORM\Index(name: 'idx_activity_date', columns: ['occurred_at'])]
#[ORM\Index(name: 'idx_activity_category', columns: ['category', 'id'])]
#[ORM\Index(name: 'idx_activity_actor', columns: ['actor_type', 'actor_email'])]
class ActivityLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?string $id = null;

    /** Position in the chain, given just after the change is saved. */
    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?string $seq = null;

    #[ORM\Column(name: 'chain_hash', length: 64, nullable: true)]
    private ?string $chainHash = null;

    #[ORM\Column(name: 'occurred_at')]
    private \DateTimeImmutable $occurredAt;
    #[ORM\Column(length: 20)]
    private string $category;
    #[ORM\Column(length: 40)]
    private string $action;
    #[ORM\Column(length: 60)]
    private string $source;
    #[ORM\Column(name: 'actor_type', length: 10)]
    private string $actorType;
    #[ORM\Column(name: 'actor_id', length: 36, nullable: true)]
    private ?string $actorId;
    #[ORM\Column(name: 'actor_email', length: 190, nullable: true)]
    private ?string $actorEmail;
    #[ORM\Column(name: 'actor_roles', length: 190, nullable: true)]
    private ?string $actorRoles;
    #[ORM\Column(name: 'object_type', length: 40)]
    private string $objectType;
    #[ORM\Column(name: 'object_id', length: 36, nullable: true)]
    private ?string $objectId;
    #[ORM\Column(name: 'object_label', length: 190, nullable: true)]
    private ?string $objectLabel;
    /** JSON kept as text, so that the signed bytes are the stored bytes. */
    #[ORM\Column(type: 'text')]
    private string $changes;
    #[ORM\Column(length: 45, nullable: true)]
    private ?string $ip;
    #[ORM\Column(length: 190, nullable: true)]
    private ?string $device;
    #[ORM\Column(length: 2, nullable: true)]
    private ?string $country;
    #[ORM\Column(length: 64)]
    private string $signature;

    /** @param array<string, ?string> $row columns prepared by ActivityRecorder */
    public function __construct(array $row)
    {
        $this->occurredAt = new \DateTimeImmutable((string) $row['occurred_at']);
        $this->category = (string) $row['category'];
        $this->action = (string) $row['action'];
        $this->source = (string) $row['source'];
        $this->actorType = (string) $row['actor_type'];
        $this->actorId = $row['actor_id'];
        $this->actorEmail = $row['actor_email'];
        $this->actorRoles = $row['actor_roles'];
        $this->objectType = (string) $row['object_type'];
        $this->objectId = $row['object_id'];
        $this->objectLabel = $row['object_label'];
        $this->changes = (string) $row['changes'];
        $this->ip = $row['ip'];
        $this->device = $row['device'];
        $this->country = $row['country'];
        $this->signature = (string) $row['signature'];
    }
}
