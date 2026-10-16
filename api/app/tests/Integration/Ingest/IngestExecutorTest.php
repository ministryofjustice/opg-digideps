<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Integration\Ingest;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\ORM\EntityManagerInterface;
use OPG\Digideps\Backend\Domain\Deputyship\DeputyshipCandidatesConverter;
use OPG\Digideps\Backend\Domain\Deputyship\DeputyshipProcessingLookupCache;
use OPG\Digideps\Backend\Domain\Deputyship\DeputyshipProcessingRawDbAccess;
use OPG\Digideps\Backend\Domain\Report\ReportTransitionService;
use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\Entity\CourtOrder;
use OPG\Digideps\Backend\Entity\CourtOrderDeputy;
use OPG\Digideps\Backend\Entity\Deputy;
use OPG\Digideps\Backend\Entity\Report\Report;
use OPG\Digideps\Backend\Entity\Staging\StagingDeputyship;
use OPG\Digideps\Backend\Entity\Staging\StagingSelectedCandidate;
use OPG\Digideps\Backend\Entity\User;
use OPG\Digideps\Backend\Factory\ChainedDataFactory;
use OPG\Digideps\Backend\Factory\FixClientOrganisationFactory;
use OPG\Digideps\Backend\Factory\ImportClientDataFactory;
use OPG\Digideps\Backend\Factory\ImportDeputyDataFactory;
use OPG\Digideps\Backend\Factory\ImportOrganisationDataFactory;
use OPG\Digideps\Backend\Factory\LayPaProCsvUploadDataFactory;
use OPG\Digideps\Backend\Factory\MissingDeputyDataFactory;
use OPG\Digideps\Backend\Factory\RequiredReport\RequiredReportDataFactory;
use OPG\Digideps\Backend\Factory\RequiredReport\RequiredReportFinder;
use OPG\Digideps\Backend\Factory\StagingSelectedCandidateFactory;
use OPG\Digideps\Backend\Factory\UpdateCourtOrderReportTypeDataFactory;
use OPG\Digideps\Backend\Factory\UpdateDeputyTypeDataFactory;
use OPG\Digideps\Backend\Factory\UpdateReportTypeDataFactory;
use OPG\Digideps\Backend\Fixture\Ingest\IngestFixtureService;
use OPG\Digideps\Backend\Fixture\Ingest\IngestScenario;
use OPG\Digideps\Backend\Ingest\IngestExecutor;
use OPG\Digideps\Backend\Ingest\IngestParameters;
use OPG\Digideps\Backend\Ingest\Sequence\Sequencer;
use OPG\Digideps\Backend\Ingest\Utility\FileSystemInterface;
use OPG\Digideps\Backend\Ingest\Utility\LocalFileSystem;
use OPG\Digideps\Backend\Repository\ClientRepository;
use OPG\Digideps\Backend\Repository\CourtOrderDeputyRepository;
use OPG\Digideps\Backend\Repository\CourtOrderRepository;
use OPG\Digideps\Backend\Repository\DeputyRepository;
use OPG\Digideps\Backend\Repository\ReportRepository;
use OPG\Digideps\Backend\Repository\StagingDeputyshipRepository;
use OPG\Digideps\Backend\Repository\StagingSelectedCandidateRepository;
use OPG\Digideps\Backend\Repository\UserRepository;
use OPG\Digideps\Backend\Service\DeputyService;
use OPG\Digideps\Backend\Service\ReportService;
use OPG\Digideps\Backend\Service\UserDeputyService;
use OPG\Digideps\Backend\v2\CSV\CSVChunkerFactory;
use OPG\Digideps\Backend\v2\Registration\DeputyshipProcessing\CourtOrder\CourtOrderRelationshipIngester;
use OPG\Digideps\Backend\v2\Registration\DeputyshipProcessing\CourtOrder\CourtOrderRelationshipReader;
use OPG\Digideps\Backend\v2\Registration\DeputyshipProcessing\CourtOrderAndDeputyCandidatesFactory;
use OPG\Digideps\Backend\v2\Registration\DeputyshipProcessing\DeputyshipBuilder;
use OPG\Digideps\Backend\v2\Registration\DeputyshipProcessing\DeputyshipsCandidatesSelector;
use OPG\Digideps\Backend\v2\Registration\DeputyshipProcessing\DeputyshipsCSVIngester;
use OPG\Digideps\Backend\v2\Registration\DeputyshipProcessing\DeputyshipsCSVLoader;
use OPG\Digideps\Backend\v2\Registration\DeputyshipProcessing\DeputyshipsIngestResultRecorder;
use OPG\Digideps\Backend\v2\Registration\DeputyshipProcessing\Report\ReportReassembler;
use OPG\Digideps\Common\Logger\AggregatingLogger;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpKernel\KernelInterface;

class IngestExecutorTest extends KernelTestCase
{
    /**
     * @var array<IngestScenario> $scenarios
     */
    private array $scenarios;
    private int $days = 5;

    public function testRun(): void
    {
        $kernel = self::createKernel();
        $kernel->boot();
        $this->makeScenarios($this->getEntityManager($kernel->getContainer()));
        $this->writeCsv();
        $kernel->shutdown();

        for ($i = 0; $i < $this->days; ++$i) {
            [$executor, $logger, $entityManager] = $this->getIngestExecutor($kernel, $i);
            $executor->run();
            $this->assertDay($i, $logger, $entityManager);
            $kernel->shutdown();
        }
    }

    public function testLegacyRun(): void
    {
        $kernel = self::createKernel();
        $kernel->boot();
        $this->makeScenarios($this->getEntityManager($kernel->getContainer()));
        $this->writeCsv();
        $kernel->shutdown();

        for ($i = 0; $i < $this->days; ++$i) {
            [$executor, $logger, $entityManager, $fileSystem, $parameters] = $this->getLegacyIngest($kernel, $i);
            $result = $fileSystem->withFileDo($parameters->orderCsvPath, fn (string $localPath) => $executor->processCsv($localPath));
            $this->assertDay($i, $logger, $entityManager);
            $kernel->shutdown();
        }
    }

    private function assertDay(int $day, AggregatingLogger $logger, EntityManagerInterface $entityManager): void
    {
        foreach ($this->scenarios as $scenario) {
            $this->assertTrue(new ScenarioAssertions($day, $scenario, $entityManager, $this)->assert());
        }
    }

    private function getEntityManager(ContainerInterface $container): EntityManagerInterface
    {
        /**
         * @var Registry $doctrine
         */
        $doctrine = $container->get('doctrine');
        /**
         * @var EntityManagerInterface $entityManager
         */
        $entityManager = $doctrine->getManager();
        return $entityManager;
    }

    /**
     * @return array{IngestExecutor, AggregatingLogger, EntityManagerInterface}
     */
    private function getIngestExecutor(KernelInterface $kernel, int $day): array
    {
        $kernel->boot();
        $container = $kernel->getContainer();
        $logger = new AggregatingLogger();
        $root = realpath(__DIR__ . '/../../csv') ?: '';
        $dirPath = "{$root}/tmp";
        if (!is_dir($dirPath)) {
            mkdir("{$root}/tmp", recursive: true);
        }
        $fileSystem = new LocalFileSystem("{$root}/tmp");
        $entityManager = $this->getEntityManager($container);

        return [new IngestExecutor(
            new Sequencer(
                $logger,
                $entityManager,
                new IngestParameters("{$root}/lay_{$day}.csv", "{$root}/pa_pro_{$day}.csv", "{$root}/court_order_{$day}.csv", false, 'gmail.com', 'nhs.net'),
                $fileSystem
            ),
            $logger
        ), $logger, $entityManager];
    }

    private function writeCsv(): void
    {
        $root = realpath(__DIR__ . '/../../csv') ?: '';
        $fixtureService = new IngestFixtureService();
        $files = $fixtureService->instantiateScenarios($this->days, ...$this->scenarios);
        foreach ($files as $file) {
            file_put_contents("{$root}/{$file->name}", "{$file}");
        }
    }

    private function makeScenarios(EntityManagerInterface $entityManager): void
    {
        $this->purgeDatabase($entityManager);
        $scenarios = new IngestScenarios($entityManager);
        $this->scenarios = [
            ...$scenarios->staticSingles(),
            $scenarios->detailChange(),
            $scenarios->kindsRoundTrip(),
        ];
        $scenarios->flushCounter();
    }

    /**
     * @return array{DeputyshipsCSVIngester, AggregatingLogger, EntityManagerInterface, FileSystemInterface, IngestParameters}
     */
    private function getLegacyIngest(KernelInterface $kernel, int $day): array
    {
        $kernel->boot();
        $container = $kernel->getContainer();
        $logger = new AggregatingLogger();
        $root = realpath(__DIR__ . '/../../csv') ?: '';
        $dirPath = "{$root}/tmp";
        if (!is_dir($dirPath)) {
            mkdir("{$root}/tmp", recursive: true);
        }
        $fileSystem = new LocalFileSystem("{$root}/tmp");
        $entityManager = $this->getEntityManager($container);

        $parameters = new IngestParameters("{$root}/lay_{$day}.csv", "{$root}/pa_pro_{$day}.csv", "{$root}/court_order_{$day}.csv", false, 'gmail.com', 'nhs.net');

        $parameterBag = $this->createStub(ParameterBagInterface::class);
        $parameterBag->method('get')->willReturnMap([['shared_email_domains', $parameters->sharedEmailDomains]]);

        $chunkerFactory = new CSVChunkerFactory();
        /**
         * @var StagingDeputyshipRepository $stagingDeputyshipRepository
         */
        $stagingDeputyshipRepository = $entityManager->getRepository(StagingDeputyship::class);
        /**
         * @var StagingSelectedCandidateRepository $stagingSelectedCandidateRepository
         */
        $stagingSelectedCandidateRepository = $entityManager->getRepository(StagingSelectedCandidate::class);
        /**
         * @var CourtOrderDeputyRepository $courtOrderDeputyRepository
         */
        $courtOrderDeputyRepository = $entityManager->getRepository(CourtOrderDeputy::class);
        /**
         * @var CourtOrderRepository $courtOrderRepository
         */
        $courtOrderRepository = $entityManager->getRepository(CourtOrder::class);
        /**
         * @var DeputyRepository $deputyRepository
         */
        $deputyRepository = $entityManager->getRepository(Deputy::class);
        /**
         * @var ClientRepository $clientRepository
         */
        $clientRepository = $entityManager->getRepository(Client::class);
        /**
         * @var ReportRepository $reportRepository
         */
        $reportRepository = $entityManager->getRepository(Report::class);
        /**
         * @var UserRepository $userRepository
         */
        $userRepository = $entityManager->getRepository(User::class);

        $deputyshipLookupCache = new DeputyshipProcessingLookupCache(
            $courtOrderRepository,
            $deputyRepository,
            $clientRepository,
        );
        $candidateFactory = new StagingSelectedCandidateFactory();
        $courtOrderAndDeputyCandidatesFactory = new CourtOrderAndDeputyCandidatesFactory(
            $courtOrderDeputyRepository,
            $deputyshipLookupCache,
            $candidateFactory
        );
        $deputyService = new DeputyService(
            $deputyRepository,
            $courtOrderRepository,
            $entityManager
        );

        $userDeputyService = new UserDeputyService(
            $deputyService,
            $userRepository,
            $deputyRepository,
            $logger
        );
        $reportService = new ReportService(
            $entityManager,
            $logger
        );

        $requiredReportFinder = new RequiredReportFinder($entityManager);
        $deputyshipsCSVLoader = new DeputyshipsCSVLoader(
            $entityManager,
            $chunkerFactory,
            $logger
        );
        $deputyshipsCandidatesSelector = new DeputyshipsCandidatesSelector(
            $entityManager,
            $stagingDeputyshipRepository,
            $courtOrderAndDeputyCandidatesFactory,
            $stagingSelectedCandidateRepository,
            $logger,
        );
        $deputyshipBuilder = new DeputyshipBuilder(new DeputyshipCandidatesConverter(new DeputyshipProcessingRawDbAccess($entityManager)));
        $relationshipReader = new CourtOrderRelationshipReader($entityManager->getConnection());

        $reportTransitionService = new ReportTransitionService(
            $reportService,
            $courtOrderRepository
        );
        $reportReassembler = new ReportReassembler(
            $reportTransitionService,
            $entityManager
        );
        $courtOrderRelationshipIngester = new CourtOrderRelationshipIngester(
            $relationshipReader,
            $reportReassembler,
            $entityManager
        );
        $deputyshipsIngestResultRecorder = new DeputyshipsIngestResultRecorder($logger);

        return [new DeputyshipsCSVIngester(
            $deputyshipsCSVLoader,
            $deputyshipsCandidatesSelector,
            $deputyshipBuilder,
            new ChainedDataFactory(
                $logger,
                'preCSVDataFactory',
                [
                    [new LayPaProCsvUploadDataFactory(
                        $entityManager,
                        $parameterBag,
                        $fileSystem,
                        $parameters
                    ), 'active'],
                    [new ImportOrganisationDataFactory(
                        $entityManager,
                        $parameterBag,
                    ), 'active'],
                    [new ImportDeputyDataFactory(
                        $entityManager
                    ), 'active'],
                    [new ImportClientDataFactory(
                        $entityManager,
                    ), 'active'],
                    [new MissingDeputyDataFactory(
                        $userDeputyService
                    ), 'active'],
                ]
            ),
            new ChainedDataFactory(
                $logger,
                'postCSVDataFactory',
                [
                    [new UpdateCourtOrderReportTypeDataFactory(
                        $entityManager
                    ), 'active'],
                    [new UpdateDeputyTypeDataFactory(
                        $entityManager
                    ), 'active'],
                    [new FixClientOrganisationFactory(
                        $entityManager
                    ), 'active'],
                    [new RequiredReportDataFactory(
                        $entityManager,
                        $requiredReportFinder,
                        $reportService,
                        $logger
                    ), 'active'],
                    [new UpdateReportTypeDataFactory(
                        $entityManager,
                        $reportRepository,
                        $logger
                    ), 'active'],
                ]
            ),
            $deputyshipsIngestResultRecorder,
            $courtOrderRelationshipIngester,
        ), $logger, $entityManager, $fileSystem, $parameters];
    }

    private function purgeDatabase(EntityManagerInterface $entityManager): void
    {
        $connection = $entityManager->getConnection();
        $connection->executeStatement('DELETE FROM staging.deputyship WHERE TRUE');
        $connection->executeStatement('DELETE FROM staging.selectedcandidates WHERE TRUE');
        $connection->executeStatement('DELETE FROM staging.deputyship_ingest WHERE TRUE');
        $connection->executeStatement('DELETE FROM staging.lay_ingest WHERE TRUE');
        $connection->executeStatement('DELETE FROM staging.pa_pro_ingest WHERE TRUE');
        $connection->executeStatement('DELETE FROM staging.court_order_kind_transition WHERE TRUE');
        $connection->executeStatement('DELETE FROM staging.court_order_sibling_transition WHERE TRUE');
        $connection->executeStatement('DELETE FROM staging.sirius_client WHERE TRUE');
        $connection->executeStatement('DELETE FROM staging.sirius_deputy WHERE TRUE');
        $connection->executeStatement('DELETE FROM staging.sirius_court_order WHERE TRUE');
        $connection->executeStatement('DELETE FROM staging.sirius_organisation WHERE TRUE');

        $connection->executeStatement('DELETE FROM public.report WHERE TRUE');
        $connection->executeStatement('DELETE FROM public.deputy WHERE TRUE');
        $connection->executeStatement('DELETE FROM public.court_order WHERE TRUE');
        $connection->executeStatement('DELETE FROM public.organisation WHERE TRUE');
        $connection->executeStatement('DELETE FROM public.client WHERE TRUE');
    }
}
