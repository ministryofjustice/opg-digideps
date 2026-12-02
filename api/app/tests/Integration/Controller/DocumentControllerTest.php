<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Integration\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use OPG\Digideps\Backend\Entity\Report\Document;
use OPG\Digideps\Backend\Entity\Report\Report;
use OPG\Digideps\Backend\Entity\Report\ReportSubmission;
use OPG\Digideps\Backend\Entity\User;
use OPG\Digideps\Backend\Fixture\CourtOrderDescriptor;
use OPG\Digideps\Backend\Fixture\DeputyDescriptor;
use OPG\Digideps\Backend\Fixture\DeputySet;
use OPG\Digideps\Backend\Fixture\Scenario;

class DocumentControllerTest extends AbstractTestController
{
    private function createDocument(Report $report, string $filename, bool $isReportPdf = true): Document
    {
        $doc = new Document($report, $filename);
        $doc->setIsReportPdf($isReportPdf);

        self::fixtureService()->persist($doc);

        return $doc;
    }

    private function createReportSubmission(Report $report, User $user): ReportSubmission
    {
        $submission = new ReportSubmission($report, $user);
        $report->setSubmitDate(new \DateTime('-2 days'));

        self::fixtureService()->persist($submission);
        self::fixtureService()->persist($report);

        return $submission;
    }

    #[Test]
    public function addDocumentForDeputy()
    {
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [[
            'pfa' => ['reports' => [$report1]],
            'hw' => ['reports' => [$report2]],
        ]]] = self::$fixtureService->instantiateScenario(
            new Scenario(new CourtOrderDescriptor(
                new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay2')),
                single: false,
                siblingDeputySet: new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay3')),
            ))
        );

        $document1 = $this->createDocument($report1, 'file_name.pdf');
        $document2 = $this->createDocument($report1, 'another_file_name.pdf', false);
        $document3 = $this->createDocument($report2, 'and_another_file_name.pdf');

        $reportSubmission1 = $this->createReportSubmission($report1, $user1);
        $reportSubmission2 = $this->createReportSubmission($report1, $user1);

        $document1->setReportSubmission($reportSubmission1);
        $document2->setReportSubmission($reportSubmission1);
        $document3->setReportSubmission($reportSubmission2);

        self::fixtureService()->flush();

        $repo = self::fixtures()->getRepo(Document::class);
        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $type = 'report';
        $reportId = $report1->getId();
        $url = "/document/{$type}/{$reportId}";

        // assert Auth
        $this->assertEndpointNeedsAuth('POST', $url);

        // assert POST for deputy
        $data = $this->assertJsonRequest('POST', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'file_name' => 'testfile.pdf',
                'storage_reference' => 's3StorageKey',
                'is_report_pdf' => true,
            ],
        ])['data'];

        $document = $repo->find($data['id']);
        $this->assertNotNull($document);
        $this->assertEquals($data['id'], $document->getId());
        $this->assertEquals($user1->getId(), $document->getCreatedBy()->getId());
        $this->assertInstanceof(\DateTime::class, $document->getCreatedOn());
        $this->assertEquals('s3StorageKey', $document->getStorageReference());
        $this->assertEquals('testfile.pdf', $document->getFilename());
        $this->assertTrue($document->isReportPdf());

        return $document->getId();
    }

    #[Test]
    public function getQueuedDocumentsUsesSecretAuth(): void
    {
        $return = $this->assertJsonRequest('GET', '/document/queued', [
            'mustFail' => true,
            'ClientSecret' => 'WRONG CLIENT SECRET',
            'assertCode' => 403,
            'assertResponseCode' => 403,
            'data' => ['row_limit' => 100],
        ]);

        $this->assertStringContainsString('client secret not accepted', $return['message']);

        $return = $this->assertJsonRequest('GET', '/document/queued', [
            'mustSucceed' => true,
            'ClientSecret' => API_TOKEN_DEPUTY,
            'data' => ['row_limit' => 100],
        ]);

        self::assertCount(0, json_decode($return['data'], true));
    }

    #[Test]
    public function getQueuedDocuments(): void
    {
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [[
            'pfa' => ['reports' => [$report1]],
            'hw' => ['reports' => [$report2]],
        ]]] = self::$fixtureService->instantiateScenario(
            new Scenario(new CourtOrderDescriptor(
                new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay2')),
                single: false,
                siblingDeputySet: new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay3')),
            ))
        );

        $document1 = $this->createDocument($report1, 'file_name.pdf');
        $document2 = $this->createDocument($report1, 'another_file_name.pdf', false);
        $document3 = $this->createDocument($report2, 'and_another_file_name.pdf');

        $reportSubmission1 = $this->createReportSubmission($report1, $user1);
        $reportSubmission2 = $this->createReportSubmission($report1, $user1);

        $document1->setReportSubmission($reportSubmission1);
        $document2->setReportSubmission($reportSubmission1);
        $document3->setReportSubmission($reportSubmission2);

        self::fixtureService()->flush();

        $repo = self::fixtures()->getRepo(Document::class);

        // Queue a document
        $document = $repo->find($document1->getId());
        self::assertInstanceOf(Document::class, $document);

        $document->setSynchronisationStatus(Document::SYNC_STATUS_QUEUED);
        self::fixtures()->flush();

        $return = $this->assertJsonRequest('GET', '/document/queued', [
            'mustSucceed' => true,
            'ClientSecret' => API_TOKEN_DEPUTY,
            'data' => ['row_limit' => 100],
        ]);

        self::assertCount(1, json_decode($return['data'], true));
    }

    #[Test]
    public function updateDocumentSyncSuccess(): void
    {
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [[
            'pfa' => ['reports' => [$report1]],
            'hw' => ['reports' => [$report2]],
        ]]] = self::$fixtureService->instantiateScenario(
            new Scenario(new CourtOrderDescriptor(
                new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay2')),
                single: false,
                siblingDeputySet: new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay3')),
            ))
        );

        $document1 = $this->createDocument($report1, 'file_name.pdf');
        $document2 = $this->createDocument($report1, 'another_file_name.pdf', false);
        $document3 = $this->createDocument($report2, 'and_another_file_name.pdf');

        $reportSubmission1 = $this->createReportSubmission($report1, $user1);
        $reportSubmission2 = $this->createReportSubmission($report1, $user1);

        $document1->setReportSubmission($reportSubmission1);
        $document2->setReportSubmission($reportSubmission1);
        $document3->setReportSubmission($reportSubmission2);

        self::fixtureService()->flush();

        $url = sprintf('/document/%s', $document1->getId());

        $syncTime = new \DateTime();

        $response = $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'ClientSecret' => API_TOKEN_DEPUTY,
            'data' => ['syncStatus' => Document::SYNC_STATUS_SUCCESS],
        ]);

        self::assertEquals($document1->getId(), $response['data']['id']);
        self::assertEquals(Document::SYNC_STATUS_SUCCESS, $response['data']['synchronisation_status']);
        self::assertEqualsWithDelta($syncTime->getTimeStamp(), new \DateTime($response['data']['synchronisation_time'])->getTimestamp(), 5);
    }

    #[Test]
    #[DataProvider('statusProvider')]
    public function updateDocumentNotSuccess(string $providedStatus, string $expectedStatus, ?string $error): void
    {
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [[
            'pfa' => ['reports' => [$report1]],
            'hw' => ['reports' => [$report2]],
        ]]] = self::$fixtureService->instantiateScenario(
            new Scenario(new CourtOrderDescriptor(
                new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay2')),
                single: false,
                siblingDeputySet: new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay3')),
            ))
        );

        $document1 = $this->createDocument($report1, 'file_name.pdf');
        $document2 = $this->createDocument($report1, 'another_file_name.pdf', false);
        $document3 = $this->createDocument($report2, 'and_another_file_name.pdf');

        $reportSubmission1 = $this->createReportSubmission($report1, $user1);
        $reportSubmission2 = $this->createReportSubmission($report1, $user1);

        $document1->setReportSubmission($reportSubmission1);
        $document2->setReportSubmission($reportSubmission1);
        $document3->setReportSubmission($reportSubmission2);

        self::fixtureService()->flush();

        $url = sprintf('/document/%s', $document1->getId());

        $response = $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'ClientSecret' => API_TOKEN_DEPUTY,
            'data' => ['syncStatus' => $providedStatus, 'syncError' => $error],
        ]);

        self::assertEquals($document1->getId(), $response['data']['id']);
        self::assertEquals($expectedStatus, $response['data']['synchronisation_status']);
        self::assertEquals($error, $response['data']['synchronisation_error']);
    }

    public static function statusProvider(): array
    {
        return [
            'Permanent error' => [Document::SYNC_STATUS_PERMANENT_ERROR, Document::SYNC_STATUS_PERMANENT_ERROR, 'Permanent error occurred'],
            'Temporary error' => [Document::SYNC_STATUS_TEMPORARY_ERROR, Document::SYNC_STATUS_QUEUED, 'Temporary error occurred'],
            'In progress' => [Document::SYNC_STATUS_IN_PROGRESS, Document::SYNC_STATUS_IN_PROGRESS, null],
            'Queued' => [Document::SYNC_STATUS_QUEUED, Document::SYNC_STATUS_QUEUED, null],
        ];
    }

    #[Test]
    public function updateDocumentTempErrorsIncreasesSyncAttemptCounterAndSetsToQueued(): void
    {
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [[
            'pfa' => ['reports' => [$report1]],
            'hw' => ['reports' => [$report2]],
        ]]] = self::$fixtureService->instantiateScenario(
            new Scenario(new CourtOrderDescriptor(
                new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay2')),
                single: false,
                siblingDeputySet: new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay3')),
            ))
        );

        $document1 = $this->createDocument($report1, 'file_name.pdf');
        $document2 = $this->createDocument($report1, 'another_file_name.pdf', false);
        $document3 = $this->createDocument($report2, 'and_another_file_name.pdf');

        $reportSubmission1 = $this->createReportSubmission($report1, $user1);
        $reportSubmission2 = $this->createReportSubmission($report1, $user1);

        $document1->setReportSubmission($reportSubmission1);
        $document2->setReportSubmission($reportSubmission1);
        $document3->setReportSubmission($reportSubmission2);

        self::fixtureService()->flush();

        $url = sprintf('/document/%s', $document1->getId());

        for ($i = 1; $i < 3; ++$i) {
            $response = $this->assertJsonRequest('PUT', $url, [
                'mustSucceed' => true,
                'ClientSecret' => API_TOKEN_DEPUTY,
                'data' => ['syncStatus' => Document::SYNC_STATUS_TEMPORARY_ERROR, 'syncError' => 'Temp error occurred'],
            ]);

            self::assertEquals($i, $response['data']['sync_attempts']);
            self::assertEquals(Document::SYNC_STATUS_QUEUED, $response['data']['synchronisation_status']);
        }
    }

    #[Test]
    public function updateDocumentPermErrorReturnsAfter4Attempts(): void
    {
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [[
            'pfa' => ['reports' => [$report1]],
            'hw' => ['reports' => [$report2]],
        ]]] = self::$fixtureService->instantiateScenario(
            new Scenario(new CourtOrderDescriptor(
                new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay2')),
                single: false,
                siblingDeputySet: new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay3')),
            ))
        );

        $document1 = $this->createDocument($report1, 'file_name.pdf');
        $document2 = $this->createDocument($report1, 'another_file_name.pdf', false);
        $document3 = $this->createDocument($report2, 'and_another_file_name.pdf');

        $reportSubmission1 = $this->createReportSubmission($report1, $user1);
        $reportSubmission2 = $this->createReportSubmission($report1, $user1);

        $document1->setReportSubmission($reportSubmission1);
        $document2->setReportSubmission($reportSubmission1);
        $document3->setReportSubmission($reportSubmission2);

        self::fixtureService()->flush();

        $repo = self::fixtures()->getRepo(Document::class);

        $document = $repo->find($document1->getId());
        self::assertInstanceOf(Document::class, $document);

        $document->incrementSyncAttempts();
        $document->incrementSyncAttempts();
        $document->incrementSyncAttempts();
        $document->incrementSyncAttempts();

        self::fixtures()->flush();

        $url = sprintf('/document/%s', $document->getId());
        $response = $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'ClientSecret' => API_TOKEN_DEPUTY,
            'data' => ['syncStatus' => Document::SYNC_STATUS_PERMANENT_ERROR, 'syncError' => 'Temp error occurred'],
        ]);

        self::assertEquals('Document failed to sync after 4 attempts', $response['data']['synchronisation_error']);
        self::assertEquals(0, $response['data']['sync_attempts']);
    }

    #[Test]
    public function updateRelatedStatusesSuccess(): void
    {
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [[
            'pfa' => ['reports' => [$report1]],
            'hw' => ['reports' => [$report2]],
        ]]] = self::$fixtureService->instantiateScenario(
            new Scenario(new CourtOrderDescriptor(
                new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay2')),
                single: false,
                siblingDeputySet: new DeputySet(new DeputyDescriptor('lay1'), new DeputyDescriptor('lay3')),
            ))
        );

        $document1 = $this->createDocument($report1, 'file_name.pdf');
        $document2 = $this->createDocument($report1, 'another_file_name.pdf', false);
        $document3 = $this->createDocument($report2, 'and_another_file_name.pdf');

        $reportSubmission1 = $this->createReportSubmission($report1, $user1);
        $reportSubmission2 = $this->createReportSubmission($report1, $user1);

        $document1->setReportSubmission($reportSubmission1);
        $document2->setReportSubmission($reportSubmission1);
        $document3->setReportSubmission($reportSubmission2);

        self::fixtureService()->flush();

        $response = $this->assertJsonRequest(
            'PUT',
            '/document/update-related-statuses',
            [
                'mustSucceed' => true,
                'ClientSecret' => API_TOKEN_DEPUTY,
                'data' => ['submissionIds' => [$reportSubmission1->getId(), $reportSubmission2->getId()], 'errorMessage' => 'An error message'],
            ]
        );

        self::assertEquals(1, $response['data']);
    }
}
