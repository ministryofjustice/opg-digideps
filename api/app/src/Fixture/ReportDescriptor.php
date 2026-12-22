<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture;

use OPG\Digideps\Backend\Entity\Report\ReportDueDate;

final readonly class ReportDescriptor
{
    public \DateTimeImmutable $endDate;
    public \DateTimeImmutable $dueDate;

    /**
     * @param array<string> $supportingDocumentsWithoutS3Objects
     */
    public function __construct(
        public \DateTimeImmutable $startDate,
        ?\DateTimeImmutable $endDate = null,
        ?\DateTimeImmutable $dueDate = null,
        public ?\DateTimeImmutable $submitDate = null,
        public ?\DateTimeImmutable $unSubmitDate = null,
        public array $supportingDocumentsWithoutS3Objects = [],
        public bool $submitted = false
    ) {
        $this->endDate = $endDate ?? $this->startDate->add(new \DateInterval('P12M'))->sub(new \DateInterval('P1D'));
        $this->dueDate = $dueDate ?? \DateTimeImmutable::createFromInterface(
            ReportDueDate::fromReportEnd($this->endDate, isLayReport: true),
        );
    }
}
