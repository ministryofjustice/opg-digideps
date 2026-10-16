<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Entity\Staging;

use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Table;

#[Entity, Table(name: 'court_order_sibling_transition', schema: 'staging')]
final class CourtOrderSiblingTransition
{
    public function __construct(
        #[Id, Column(name: 'order_id', type: 'integer')]
        public readonly int $orderId,
        #[Column(name: 'old_sibling_id', type: 'integer', nullable: true)]
        public readonly ?int $oldSiblingId,
        #[Column(name: 'new_sibling_id', type: 'integer', nullable: true)]
        public readonly ?int $newSiblingId,
    ) {
    }
}
