<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Frontend\Unit\Command;

use OPG\Digideps\Frontend\Command\CheckCSVUploadedCommand;
use OPG\Digideps\Frontend\Service\LayCsvProcessingLogReader;
use OPG\Digideps\Frontend\Service\Time\DateTimeProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Tester\CommandTester;

class CheckCSVUploadedCommandTest extends TestCase
{
    public function testSuccessfulProcessing(): void
    {
        $reader = $this->createMock(LayCsvProcessingLogReader::class);
        $reader->expects(self::once())->method('latestStatus')->willReturn('success');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');

        self::assertSame(0, $this->runCheck($reader, $logger));
    }

    public function testMissingProcessing(): void
    {
        $reader = $this->createMock(LayCsvProcessingLogReader::class);
        $reader->method('latestStatus')->willReturn(null);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        self::assertSame(1, $this->runCheck($reader, $logger));
    }

    public function testFailedProcessing(): void
    {
        $reader = $this->createMock(LayCsvProcessingLogReader::class);
        $reader->method('latestStatus')->willReturn('failure');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        self::assertSame(1, $this->runCheck($reader, $logger));
    }

    public function testLogReadFailure(): void
    {
        $reader = $this->createMock(LayCsvProcessingLogReader::class);
        $reader->method('latestStatus')->willThrowException(new \RuntimeException('Access denied'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        self::assertSame(1, $this->runCheck($reader, $logger));
    }

    public function testBankHoliday(): void
    {
        $reader = $this->createMock(LayCsvProcessingLogReader::class);
        $reader->expects(self::never())->method('latestStatus');
        $logger = $this->createMock(LoggerInterface::class);

        self::assertSame(0, $this->runCheck($reader, $logger, '2021-12-27 12:00:00'));
    }

    private function runCheck(
        LayCsvProcessingLogReader $reader,
        LoggerInterface $logger,
        string $date = '2021-02-01 12:00:00'
    ): int {
        $clock = $this->createMock(DateTimeProvider::class);
        $clock->method('getDateTime')->willReturn(new \DateTime($date));

        $tester = new CommandTester(new CheckCSVUploadedCommand($clock, $reader, $logger, 'production'));

        return $tester->execute([]);
    }
}
