<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Entity\Sirius;

use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Table;
use OPG\Digideps\Common\CourtOrder\CourtOrderReportType;
use OPG\Digideps\Common\CourtOrder\CourtOrderType;

#[Entity(readOnly: true), Table(name: 'sirius_court_order', schema: 'staging')]
class SiriusCourtOrder
{
    public function __construct(
        #[Id, Column(name: 'court_order_uid', type: 'string', length: 30)]
        public readonly string $courtOrderUid,
        #[Column(name: 'case_number', type: 'string', length: 10)]
        public readonly string $caseNumber,
        #[Column(name: 'court_order_type', type: 'string', length: 3, enumType: CourtOrderType::class)]
        public readonly CourtOrderType $courtOrderType,
        #[Column(name: 'report_type', type: 'string', length: 6, enumType: CourtOrderReportType::class)]
        public readonly CourtOrderReportType $courtOrderReportType,
        #[Column(name: 'court_order_made_date', type: 'date_immutable')]
        public readonly \DateTimeImmutable $courtOrderMadeDate,
        #[Column(name: 'order_active', type: 'boolean')]
        public readonly bool $orderActive,
        #[Column(name: 'local_id', type: 'integer', nullable: true)]
        public ?int $localId,
    ) {
    }
}
