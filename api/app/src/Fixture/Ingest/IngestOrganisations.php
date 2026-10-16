<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture\Ingest;

final readonly class IngestOrganisations
{
    private array $organisations;

    /**
     * @param array<int, IngestOrganisationDescriptor> $replacements
     */
    public function __construct(?IngestOrganisationDescriptor $initial = null, array $replacements = [])
    {
        $organisations = [$initial];
        if (!empty($replacements)) {
            $lastDay = max(...array_keys($replacements));
            $current = $initial;
            for ($day = 1; $day <= $lastDay; ++$day) {
                if (array_key_exists($day, $replacements)) {
                    $current = $replacements[$day];
                }
                $organisations[] = $current;
            }
        }
        $this->organisations = $organisations;
    }

    public function organisationOn(int $day): ?IngestOrganisationDescriptor
    {
        return $this->organisations[$day] ?? $this->organisations[count($this->organisations) - 1];
    }
}
