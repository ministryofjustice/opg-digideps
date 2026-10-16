<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Fixture\Ingest;

use Faker\Factory;
use Faker\Generator;
use OPG\Digideps\Backend\Entity\Staging\StagingDeputyshipIngest;
use OPG\Digideps\Backend\Entity\Staging\StagingLayIngest;
use OPG\Digideps\Backend\Entity\Staging\StagingPaProIngest;
use OPG\Digideps\Common\Deputy\DeputyType;
use OPG\Digideps\Common\Utility\Csv\CsvFile;
use OPG\Digideps\Common\Utility\Csv\CsvSection;

final class IngestFixtureService
{
    private Generator $faker;
    private \DateTimeImmutable $dayZero;

    /**
     * @var array<IngestPerson> $persons
     */
    private array $persons;

    public function __construct()
    {
        $this->faker = Factory::create('en_GB');
        $this->dayZero = new \DateTimeImmutable()->sub(new \DateInterval('P1Y'));
        $this->reset();
    }

    public function reset(): void
    {
        $this->persons = [];
    }

    /**
     * @return array<CsvFile>
     */
    public function instantiateScenarios(int $days, IngestScenario ...$scenarios): array
    {
        $files = [];

        for ($day = 0; $day < $days; ++$day) {
            $laySections = [];
            $orgSections = [];
            $courtSections = [];

            foreach ($scenarios as $scenario) {
                ['org' => $org, 'lay' => $lay, 'court' => $court] = $this->instantiateScenarioForDay($scenario, $day);
                $laySections[] = $lay;
                $orgSections[] = $org;
                $courtSections[] = $court;
            }
            $files[] = new CsvFile("lay_{$day}.csv", StagingLayIngest::getCsvSchema()->getCsvHeader(), ...$laySections);
            $files[] = new CsvFile("pa_pro_{$day}.csv", StagingPaProIngest::getCsvSchema()->getCsvHeader(), ...$orgSections);
            $files[] = new CsvFile("court_order_{$day}.csv", StagingDeputyshipIngest::getCsvSchema()->getCsvHeader(), ...$courtSections);
        }

        return $files;
    }

    /**
     * @return array<CsvSection>
     */
    private function instantiateScenarioForDay(IngestScenario $scenario, int $day): array
    {
        $layRows = [];
        $orgRows = [];
        $courtRows = [];

        $client = $this->getPerson($scenario->caseNumber->value, $scenario->detailsChanges->hasChangeOn($day));

        foreach ($scenario->descriptors as $descriptor) {
            $madeDate = $this->dayZero->add(new \DateInterval("P{$descriptor->madeDate}D"));
            if ($descriptor->orderActive->isPresentOn($day)) {
                foreach ($descriptor->deputySet->deputies as $deputyDescriptor) {
                    if ($deputyDescriptor->deputyActive->isPresentOn($day)) {
                        $deputy = $this->getPerson(
                            $deputyDescriptor->deputyUid->value,
                            $deputyDescriptor->detailsChanges->hasChangeOn($day),
                            $deputyDescriptor->organisations->organisationOn($day),
                        );

                        $courtRows[] = new StagingDeputyshipIngest(
                            $descriptor->orderUid->value,
                            $deputyDescriptor->deputyUid->value,
                            $descriptor->orderType,
                            $madeDate,
                            $descriptor->orderActive->isActiveOn($day),
                            $scenario->caseNumber->value,
                            $scenario->clientActive->isActiveOn($day),
                            $deputyDescriptor->deputyActive->isActiveOn($day),
                            $descriptor->reportType
                        )->asCsvRow();
                        if ($deputyDescriptor->deputyType === DeputyType::LAY) {
                            $layRows[] = new StagingLayIngest(
                                $scenario->caseNumber->value,
                                $client->firstName,
                                $client->lastName,
                                $client->address1,
                                $client->address2,
                                $client->address3,
                                $client->address4,
                                $client->address5,
                                $client->postCode,
                                $deputyDescriptor->deputyUid->value,
                                $deputy->firstName,
                                $deputy->lastName,
                                $deputy->address1,
                                $deputy->address2,
                                $deputy->address3,
                                $deputy->address4,
                                $deputy->address5,
                                $deputy->postCode,
                                $descriptor->reportType,
                                $madeDate,
                                $descriptor->orderType
                            )->asCsvRow();
                        } else {
                            $orgRows[] = new StagingPaProIngest(
                                $scenario->caseNumber->value,
                                $client->firstName,
                                $client->lastName,
                                $client->birthDay,
                                $client->address1,
                                $client->address2,
                                $client->address3,
                                $client->address4,
                                $client->address5,
                                $client->postCode,
                                $deputyDescriptor->deputyType,
                                $deputyDescriptor->deputyUid->value,
                                $deputy->email,
                                $deputy->organisation,
                                $deputy->firstName,
                                $deputy->lastName,
                                $deputy->address1,
                                $deputy->address2,
                                $deputy->address3,
                                $deputy->address4,
                                $deputy->address5,
                                $deputy->postCode,
                                $madeDate,
                                $descriptor->reportType,
                                $descriptor->orderType
                            )->asCsvRow();
                        }
                    }
                }
            }
        }

        return ['org' => new CsvSection(...$orgRows), 'lay' => new CsvSection(...$layRows), 'court' => new CsvSection(...$courtRows)];
    }

    private function getPerson(string $key, bool $change, ?IngestOrganisationDescriptor $organisationDescriptor = null): IngestPerson
    {
        if ($change || !array_key_exists($key, $this->persons)) {
            $firstName = $this->faker->firstName();
            $lastName = $this->faker->lastName();
            $address = explode("\n", $this->faker->streetAddress());
            $this->persons[$key] = new IngestPerson(
                $firstName,
                $lastName,
                $address[0] ?? '',
                $address[1] ?? '',
                $address[2] ?? '',
                $address[3] ?? '',
                $address[4] ?? '',
                $this->faker->postcode(),
                new \DateTimeImmutable('1962-12-18'),
                $organisationDescriptor?->emailFor($firstName, $lastName) ?? '',
                $organisationDescriptor->name ?? ''
            );
        }
        return $this->persons[$key];
    }
}
