<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest;

use Aws\S3\S3ClientInterface;
use Doctrine\ORM\EntityManagerInterface;
use OPG\Digideps\Backend\Ingest\Sequence\Sequencer;
use OPG\Digideps\Backend\Ingest\Utility\AwsFileSystem;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

final readonly class IngestService
{
    private IngestParameters $ingestParameters;
    private AwsFileSystem $awsFileSystem;

    public function __construct(
        private LoggerInterface $verboseLogger,
        private EntityManagerInterface $entityManager,
        S3ClientInterface $s3Client,
        ParameterBagInterface $parameterBag,
    ) {
        $this->ingestParameters = IngestParameters::fromParameterBag($parameterBag);
        $this->awsFileSystem = new AwsFileSystem($parameterBag, $this->verboseLogger, $s3Client);
    }

    public function run(): void
    {
        new IngestExecutor(
            new Sequencer(
                $this->verboseLogger,
                $this->entityManager,
                $this->ingestParameters,
                $this->awsFileSystem,
            ),
            $this->verboseLogger
        )->run();
    }
}
