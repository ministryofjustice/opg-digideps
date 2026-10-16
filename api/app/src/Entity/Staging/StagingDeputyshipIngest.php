<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Entity\Staging;

use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Table;
use OPG\Digideps\Backend\Ingest\Utility\CsvCellSchema;
use OPG\Digideps\Backend\Ingest\Utility\CsvSchema;
use OPG\Digideps\Common\CourtOrder\CourtOrderReportType;
use OPG\Digideps\Common\CourtOrder\CourtOrderType;
use OPG\Digideps\Common\Utility\Csv\CsvRow;
use OPG\Digideps\Common\Utility\Csv\DateCell;
use OPG\Digideps\Common\Utility\Csv\StringCell;

#[Entity, Table(name: 'deputyship_ingest', schema: 'staging')]
class StagingDeputyshipIngest
{
    public function __construct(
        #[Column(name: 'order_uid', type: 'string', length: 30)]
        public string $orderUid,
        #[Column(name: 'deputy_uid', type: 'string', length: 30)]
        public string $deputyUid,
        #[Column(name: 'order_type', type: 'string', length: 3, enumType: CourtOrderType::class)]
        public CourtOrderType $orderType,
        #[Column(name: 'order_made_date', type: 'date_immutable')]
        public \DateTimeImmutable $orderMadeDate,
        #[Column(name: 'order_active', type: 'boolean', length: 30)]
        public bool $orderStatus,
        #[Column(name: 'case_number', type: 'string', length: 20)]
        public string $caseNumber,
        #[Column(name: 'client_active', type: 'boolean', length: 30)]
        public bool $clientStatus,
        #[Column(name: 'deputy_active', type: 'boolean', length: 30)]
        public bool $deputyStatusOnOrder,
        #[Column(name: 'report_type', type: 'string', length: 6, enumType: CourtOrderReportType::class)]
        public CourtOrderReportType $reportType,
        #[Id, GeneratedValue, Column(type: 'integer')]
        public int $id = 0
    ) {
    }

    public static function getCsvSchema(bool $anonymise = false): CsvSchema
    {
        return new CsvSchema(
            StagingDeputyshipIngest::class,
            new CsvCellSchema('orderUid', 36),
            new CsvCellSchema('deputyUid', 20),
            new CsvCellSchema('orderType', 3, enum: CourtOrderType::class, lowercase: true),
            new CsvCellSchema('orderMadeDate', 20, date: true),
            new CsvCellSchema('orderStatus', 10, is: 'ACTIVE'),
            new CsvCellSchema('caseNumber', 8, 8, lowercase: true),
            new CsvCellSchema('clientStatus', 10, is: 'ACTIVE'),
            new CsvCellSchema('deputyStatusOnOrder', 10, is: 'ACTIVE'),
            new CsvCellSchema('reportType', 6, 6, enum: CourtOrderReportType::class, uppercase: true),
        );
    }

    public function asCsvRow(): CsvRow
    {
        return new CsvRow(
            new StringCell($this->orderUid),
            new StringCell($this->deputyUid),
            new StringCell($this->orderType->value),
            new DateCell($this->orderMadeDate),
            new StringCell($this->orderStatus ? 'ACTIVE' : 'CLOSED'),
            new StringCell($this->caseNumber),
            new StringCell($this->clientStatus ? 'ACTIVE' : 'INACTIVE'),
            new StringCell($this->deputyStatusOnOrder ? 'ACTIVE' : 'INACTIVE'),
            new StringCell($this->reportType->value),
        );
    }
}
