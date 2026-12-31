<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Single row: both ends of the chain of the activity log. Handled by App\Activity\ActivityChainKeeper with SQL. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'activity_chain')]
class ActivityChain
{
    #[ORM\Id]
    #[ORM\Column]
    private int $id = 1;
    #[ORM\Column(name: 'head_seq', type: 'bigint')]
    private string $headSeq = '0';
    #[ORM\Column(name: 'head_hash', length: 64)]
    private string $headHash = '';
    /** Last line removed by the 12-month purge: the chain is checked from there. */
    #[ORM\Column(name: 'anchor_seq', type: 'bigint')]
    private string $anchorSeq = '0';
    #[ORM\Column(name: 'anchor_hash', length: 64)]
    private string $anchorHash = '';
    #[ORM\Column(length: 64)]
    private string $signature = '';
}
