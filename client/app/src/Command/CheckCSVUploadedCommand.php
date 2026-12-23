<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Command;

use OPG\Digideps\Common\Validating\ValidatingArray;
use OPG\Digideps\Frontend\Service\LayCsvProcessingLogReader;
use OPG\Digideps\Frontend\Service\Time\DateTimeProvider;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class CheckCSVUploadedCommand extends DaemonableCommand
{
    public static $defaultName = 'digideps:check-csv-uploaded';

    public function __construct(
        private readonly DateTimeProvider $dateTimeProvider,
        private readonly LayCsvProcessingLogReader $reader,
        private readonly LoggerInterface $logger,
        private readonly string $processingLogGroup
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        parent::configure();
        $this->setDescription('Checks the latest LAY CSV processing result');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = $this->dateTimeProvider->getDateTime();

        try {
            $path = realpath(__DIR__ . '/../../bank-holidays.json')
                ?: throw new \LogicException('bank-holidays.json not found');
            $raw = file_get_contents($path)
                ?: throw new \LogicException('Could not read bank-holidays.json');
            $dates = new ValidatingArray((array) json_decode($raw, true));
            $events = $dates->getValidatingArrayOrNull('england-and-wales')?->getArrayOrNull('events') ?? [];
        } catch (\Throwable $e) {
            $this->logger->warning('check_csv_uploaded - failure - Cannot read bank holidays: ' . $e->getMessage());
            return 1;
        }

        if (in_array($now->format('Y-m-d'), array_column($events, 'date'), true)) {
            $output->writeln('check_csv_uploaded - success - Bank Holiday so no uploads expected');
            return 0;
        }

        try {
            $status = $this->reader->latestStatus(
                $this->processingLogGroup,
                (int) (clone $now)->sub(new \DateInterval('PT24H'))->format('Uv'),
                (int) $now->format('Uv')
            );
        } catch (\Throwable $e) {
            $this->logger->warning('check_csv_uploaded - failure - Unable to read LAY processing logs: ' . $e->getMessage());
            return 1;
        }

        if ($status === null) {
            $this->logger->error('check_csv_uploaded - failure - No LAY CSV processing result found within the past 24 hours');
            return 1;
        }

        if ($status !== 'success') {
            $this->logger->error('check_csv_uploaded - failure - The latest LAY CSV processing run failed');
            return 1;
        }

        $output->writeln('check_csv_uploaded - success - LAY CSV processing succeeded');
        return 0;
    }
}
