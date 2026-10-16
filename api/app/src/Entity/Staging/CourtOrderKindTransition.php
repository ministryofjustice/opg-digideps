<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Entity\Staging;

use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Table;
use OPG\Digideps\Common\CourtOrder\CourtOrderKind;

#[Entity, Table(name: 'court_order_kind_transition', schema: 'staging')]
final class CourtOrderKindTransition
{
    public function __construct(
        #[Id, Column(name: 'order_id', type: 'integer')]
        public readonly int $orderId,
        #[Column(name: 'old_kind', type: 'string', length: 6, enumType: CourtOrderKind::class)]
        public readonly CourtOrderKind $oldKind,
        #[Column(name: 'new_kind', type: 'string', length: 6, enumType: CourtOrderKind::class)]
        public readonly CourtOrderKind $newKind,
    ) {
    }
}
