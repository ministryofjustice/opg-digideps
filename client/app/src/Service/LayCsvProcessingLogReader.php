<?php

declare(strict_types=1);

namespace OPG\Digideps\Frontend\Service;

use Aws\CloudWatchLogs\CloudWatchLogsClient;

class LayCsvProcessingLogReader
{
    public function __construct(private readonly CloudWatchLogsClient $client)
    {
    }

    public function latestStatus(string $group, int $start, int $end): ?string
    {
        $pages = $this->client->getPaginator('FilterLogEvents', [
            'logGroupName' => $group,
            'startTime' => $start,
            'endTime' => $end,
            'filterPattern' => '"lay_csv_processing"',
        ]);

        $latest = null;
        $status = null;

        foreach ($pages as $page) {
            $events = $page['events'] ?? [];

            if (!is_array($events)) {
                throw new \UnexpectedValueException('Invalid CloudWatch events response');
            }

            foreach ($events as $event) {
                if (!is_array($event)
                    || !isset($event['message'], $event['timestamp'])
                    || !is_string($event['message'])
                    || !is_int($event['timestamp'])) {
                    throw new \UnexpectedValueException('Invalid CloudWatch log event');
                }

                if (!preg_match('/\blay_csv_processing\s+-\s+(success|failure)\s+-/i', $event['message'], $matches)) {
                    continue;
                }

                $timestamp = $event['timestamp'];

                if ($latest === null || $timestamp > $latest ||
                    ($timestamp === $latest && strtolower($matches[1]) === 'failure')) {
                    $latest = $timestamp;
                    $status = strtolower($matches[1]);
                }
            }
        }

        return $status;
    }
}
