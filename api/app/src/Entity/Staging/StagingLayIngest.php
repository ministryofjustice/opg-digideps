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

#[Entity, Table(name: 'lay_ingest', schema: 'staging')]
class StagingLayIngest
{
    public function __construct(
        #[Column(name: 'case_number', type: 'string', length: 20)]
        public readonly string $caseNumber,
        #[\SensitiveParameter, Column(name: 'client_first_name', type: 'string', length: 50)]
        public readonly string $clientFirstName,
        #[\SensitiveParameter, Column(name: 'client_last_name', type: 'string', length: 50)]
        public readonly string $clientLastName,
        #[\SensitiveParameter, Column(name: 'client_address1', type: 'string', length: 200)]
        public readonly string $clientAddress1,
        #[\SensitiveParameter, Column(name: 'client_address2', type: 'string', length: 200)]
        public readonly string $clientAddress2,
        #[\SensitiveParameter, Column(name: 'client_address3', type: 'string', length: 200)]
        public readonly string $clientAddress3,
        #[\SensitiveParameter, Column(name: 'client_address4', type: 'string', length: 200)]
        public readonly string $clientAddress4,
        #[\SensitiveParameter, Column(name: 'client_address5', type: 'string', length: 200)]
        public readonly string $clientAddress5,
        #[\SensitiveParameter, Column(name: 'client_post_code', type: 'string', length: 10)]
        public readonly string $clientPostCode,
        #[Column(name: 'deputy_uid', type: 'string', length: 20)]
        public readonly string $deputyUid,
        #[\SensitiveParameter, Column(name: 'deputy_first_name', type: 'string', length: 100)]
        public readonly string $deputyFirstName,
        #[\SensitiveParameter, Column(name: 'deputy_last_name', type: 'string', length: 100)]
        public readonly string $deputyLastName,
        #[\SensitiveParameter, Column(name: 'deputy_address1', type: 'string', length: 200)]
        public readonly string $deputyAddress1,
        #[\SensitiveParameter, Column(name: 'deputy_address2', type: 'string', length: 200)]
        public readonly string $deputyAddress2,
        #[\SensitiveParameter, Column(name: 'deputy_address3', type: 'string', length: 200)]
        public readonly string $deputyAddress3,
        #[\SensitiveParameter, Column(name: 'deputy_address4', type: 'string', length: 200)]
        public readonly string $deputyAddress4,
        #[\SensitiveParameter, Column(name: 'deputy_address5', type: 'string', length: 200)]
        public readonly string $deputyAddress5,
        #[\SensitiveParameter, Column(name: 'deputy_post_code', type: 'string', length: 10)]
        public readonly string $deputyPostCode,
        #[Column(name: 'report_type', type: 'string', length: 6, enumType: CourtOrderReportType::class)]
        public readonly CourtOrderReportType $reportType,
        #[Column(name: 'made_date', type: 'date_immutable')]
        public readonly \DateTimeImmutable $madeDate,
        #[Column(name: 'order_type', type: 'string', length: 3, enumType: CourtOrderType::class)]
        public readonly CourtOrderType $orderType,
        #[Id, GeneratedValue, Column(type: 'integer')]
        public int $id = 0,
    ) {
    }

    public static function getCsvSchema(bool $anonymise = false): CsvSchema
    {
        return new CsvSchema(
            StagingLayIngest::class,
            new CsvCellSchema('case', 8, 8, lowercase: true),
            new CsvCellSchema('clientFirstname', 50, anonymise: $anonymise),
            new CsvCellSchema('clientSurname', 50, anonymise: $anonymise),
            new CsvCellSchema('clientAddress1', 200, default: '', anonymise: $anonymise),
            new CsvCellSchema('clientAddress2', 200, default: '', anonymise: $anonymise),
            new CsvCellSchema('clientAddress3', 200, default: '', anonymise: $anonymise),
            new CsvCellSchema('clientAddress4', 200, default: '', anonymise: $anonymise),
            new CsvCellSchema('clientAddress5', 200, default: '', anonymise: $anonymise),
            new CsvCellSchema('clientPostcode', 10, default: '', static: 'W1', anonymise: $anonymise),
            new CsvCellSchema('deputyUid', 20),
            new CsvCellSchema('deputyFirstname', 100, anonymise: $anonymise),
            new CsvCellSchema('deputySurname', 100, anonymise: $anonymise),
            new CsvCellSchema('deputyAddress1', 200, default: '', anonymise: $anonymise),
            new CsvCellSchema('deputyAddress2', 200, default: '', anonymise: $anonymise),
            new CsvCellSchema('deputyAddress3', 200, default: '', anonymise: $anonymise),
            new CsvCellSchema('deputyAddress4', 200, default: '', anonymise: $anonymise),
            new CsvCellSchema('deputyAddress5', 200, default: '', anonymise: $anonymise),
            new CsvCellSchema('deputyPostcode', 10, default: '', static: 'W2', anonymise: $anonymise),
            new CsvCellSchema('reportType', 6, 6, enum: CourtOrderReportType::class, uppercase: true),
            new CsvCellSchema('madeDate', 20, date: true),
            new CsvCellSchema('orderType', 3, 2, enum: CourtOrderType::class, lowercase: true),
        );
    }

    public function asCsvRow(): CsvRow
    {
        return new CsvRow(
            new StringCell($this->caseNumber),
            new StringCell($this->clientFirstName),
            new StringCell($this->clientLastName),
            new StringCell($this->clientAddress1),
            new StringCell($this->clientAddress2),
            new StringCell($this->clientAddress3),
            new StringCell($this->clientAddress4),
            new StringCell($this->clientAddress5),
            new StringCell($this->clientPostCode),
            new StringCell($this->deputyUid),
            new StringCell($this->deputyFirstName),
            new StringCell($this->deputyLastName),
            new StringCell($this->deputyAddress1),
            new StringCell($this->deputyAddress2),
            new StringCell($this->deputyAddress3),
            new StringCell($this->deputyAddress4),
            new StringCell($this->deputyAddress5),
            new StringCell($this->deputyPostCode),
            new StringCell($this->reportType->value),
            new DateCell($this->madeDate),
            new StringCell($this->orderType->value),
        );
    }
}
