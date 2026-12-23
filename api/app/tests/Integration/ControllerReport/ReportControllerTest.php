<?php

namespace Tests\OPG\Digideps\Backend\Integration\ControllerReport;

use OPG\Digideps\Backend\Fixture\ReportList;
use OPG\Digideps\Common\CourtOrder\CourtOrderReportType;
use OPG\Digideps\Backend\Entity\Report\Document;
use OPG\Digideps\Backend\Entity\Report\Fee;
use OPG\Digideps\Backend\Entity\Report\Report;
use OPG\Digideps\Backend\Fixture\CourtOrderDescriptor;
use OPG\Digideps\Backend\Fixture\DeputyDescriptor;
use OPG\Digideps\Backend\Fixture\DeputySet;
use OPG\Digideps\Backend\Fixture\Scenario;
use Tests\OPG\Digideps\Backend\Integration\Controller\AbstractTestController;
use PHPUnit\Framework\Attributes\Test;

class ReportControllerTest extends AbstractTestController
{
    public function testGetByIdAuth(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1]]]]] = $result;
        $tokenAdmin = $this->loginAsAdmin();
        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $url = '/report/' . $report1->getId();
        $this->assertEndpointNeedsAuth('GET', $url);
        $this->assertEndpointAllowedFor('GET', $url, $tokenAdmin);
        $this->assertEndpointAllowedFor('GET', $url, $tokenDeputy);
    }

    public function testRestoreSwapsCourtOrderLinksAndUpdatesReportTypes(): void
    {
        $deputies = DeputySet::oneLay();
        ['orders' => [
            ['pfa' => ['order' => $activePfa, 'reports' => [$active]]],
            ['pfa' => ['order' => $closedPfa, 'reports' => [$archived]], 'hw' => ['order' => $closedHw]],
        ]] = self::$fixtureService->instantiateScenario(new Scenario(
            new CourtOrderDescriptor($deputies),
            new Scenario(new CourtOrderDescriptor($deputies, active: false, single: false))
        ));
        // The archived report still has both links even if the orders are no longer siblings.
        $closedPfa->setSibling(null);
        $closedHw->setSibling(null);
        self::$em->flush();
        self::assertSame('103', $active->getType());
        self::assertSame('103-4', $archived->getType());

        $options = [
            'AuthToken' => $this->loginAsAdmin(),
            'data' => ['replaceReportId' => $active->getId(), 'withReportId' => $archived->getId()],
        ];
        $result = $this->assertJsonRequest('POST', '/report/restore', $options);
        self::assertEquals(['success' => true, 'error' => null], $result);
        $this->assertJsonRequest('POST', '/report/restore', $options + ['mustFail' => true]);

        $connection = self::$em->getConnection();
        $sql = 'SELECT pfa_court_order_id, hw_court_order_id, type FROM report WHERE id = ?';
        self::assertSame([$activePfa->getId(), null, '103'], $connection->fetchNumeric($sql, [$archived->getId()]));
        self::assertSame([$closedPfa->getId(), $closedHw->getId(), '103'], $connection->fetchNumeric($sql, [$active->getId()]));
    }

    public function testRestoreRejectsInvalidRequests(): void
    {
        $this->assertEndpointNotAllowedFor('POST', '/report/restore', $this->loginAsDeputy());
        $options = ['AuthToken' => $this->loginAsAdmin(), 'mustFail' => true];

        $this->assertJsonRequest('POST', '/report/restore', $options + ['data' => [], 'assertResponseCode' => 400]);

        $deputySet = DeputySet::oneLay();

        ['orders' => [
            ['pfa' => ['reports' => $activePfaReports]],
            ['hw' => ['reports' => $activeHwReports]],
        ]] = self::$fixtureService->instantiateScenario(new Scenario(
            new CourtOrderDescriptor($deputySet, reportType: CourtOrderReportType::OPG102, active: true),
            new Scenario(new CourtOrderDescriptor($deputySet, reportType: CourtOrderReportType::OPG104, active: true))
        ));

        $id = $activeHwReports[0]->getId();

        // a report cannot replace itself, and IDs must be positive.
        foreach ([$id, -1] as $otherId) {
            $this->assertJsonRequest('POST', '/report/restore', $options + [
                'data' => ['replaceReportId' => $id, 'withReportId' => $otherId],
                'assertResponseCode' => 400,
            ]);
        }

        // PFA cannot replace an HW
        $result = $this->assertJsonRequest('POST', '/report/restore', $options + [
            'data' => ['replaceReportId' => $id, 'withReportId' => $activePfaReports[0]->getId()],
            'assertResponseCode' => 400
        ]);

        self::assertSame('These reports are not eligible for restoration.', $result['error']);
    }

    public function testGetByIdAuthPa(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimplePaScenario(reportType: CourtOrderReportType::OPG102));
        ['persons' => ['users' => ['pa1' => $pa1]], 'orders' => [['pfa' => ['reports' => [$pa1Client1Report1]]]]] = $result;
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleAdminPaScenario(reportType: CourtOrderReportType::OPG102));
        ['persons' => ['users' => ['admin1' => $pa2Admin]], 'orders' => [['pfa' => ['reports' => [$pa2Client1Report1]]]]] = $result;
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleTeamMemberPaScenario(reportType: CourtOrderReportType::OPG102));
        ['persons' => ['users' => ['team1' => $pa3TeamMember]], 'orders' => [['pfa' => ['reports' => [$pa3Client1Report1]]]]] = $result;

        self::$fixtureService->flush();

        $tokenPa = $this->loginAsPa($pa1->getEmail());
        $tokenPaAdmin = $this->loginAsPaAdmin($pa2Admin->getEmail());
        $tokenPaTeamMember = $this->loginAsPaTeamMember($pa3TeamMember->getEmail());

        $urlReport1 = '/report/' .$pa1Client1Report1->getId();
        $urlReport2 = '/report/' .$pa2Client1Report1->getId();
        $urlReport3 = '/report/' .$pa3Client1Report1->getId();

        $this->assertEndpointAllowedFor('GET', $urlReport1, $tokenPa);
        $this->assertEndpointAllowedFor('GET', $urlReport2, $tokenPaAdmin);
        $this->assertEndpointAllowedFor('GET', $urlReport3, $tokenPaTeamMember);

        $this->assertEndpointNotAllowedFor('GET', $urlReport2, $tokenPa);
        $this->assertEndpointNotAllowedFor('GET', $urlReport3, $tokenPaAdmin);
        $this->assertEndpointNotAllowedFor('GET', $urlReport1, $tokenPaTeamMember);
    }

    public function testGetByIdAcl(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1]]]]] = $result;
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['orders' => [['pfa' => ['reports' => [$report2]]]]] = $result;

        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());
        $url2 = '/report/' . $report2->getId();
        $this->assertEndpointNotAllowedFor('GET', $url2, $tokenDeputy);
    }

    public function testGetById(): void
    {
        $result = self::$fixtureService->instantiateScenario(new Scenario(
            new CourtOrderDescriptor(new DeputySet(new DeputyDescriptor('lay1')), CourtOrderReportType::OPG102, reportList: ReportList::manyReports()),
        ));
        ['client' => $client1, 'persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1]]]]] = $result;

        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $clientReportData = $this->assertJsonRequest(
            'GET',
            sprintf('/report/%s?%s', $report1->getId(), http_build_query(['groups' => ['report', 'report-client', 'client']])),
            ['mustSucceed' => true, 'AuthToken' => $tokenDeputy]
        )['data'];

        $this->assertIsArray($clientReportData);
        $this->assertArrayNotHasKey('transactions', $clientReportData);
        $this->assertArrayNotHasKey('debts', $clientReportData);
        $this->assertArrayNotHasKey('fees', $clientReportData);
        $this->assertEquals($report1->getId(), $clientReportData['id']);
        $this->assertEquals($client1->getId(), $clientReportData['client']['id']);
        $this->assertTrue($clientReportData['submitted']);
        $this->assertArrayHasKey('start_date', $clientReportData);
        $this->assertArrayHasKey('end_date', $clientReportData);

        // assert decisions
        $decisionData = $this->assertJsonRequest(
            'GET',
            sprintf('/report/%s?%s', $report1->getId(), http_build_query(['groups' => ['decision']])),
            ['mustSucceed' => true, 'AuthToken' => $tokenDeputy]
        )['data'];

        $this->assertIsArray($decisionData);
        $this->assertArrayHasKey('decisions', $decisionData);

        // assert assets
        $assetsData = $this->assertJsonRequest(
            'GET',
            sprintf('/report/%s?%s', $report1->getId(), http_build_query(['groups' => ['asset']])),
            ['mustSucceed' => true, 'AuthToken' => $tokenDeputy]
        )['data'];
        $this->assertIsArray($assetsData);
        $this->assertArrayHasKey('assets', $assetsData);

        // assert debts
        $debtsData = $this->assertJsonRequest(
            'GET',
            sprintf('/report/%s?%s', $report1->getId(), http_build_query(['groups' => ['debt']])),
            ['mustSucceed' => true, 'AuthToken' => $tokenDeputy]
        )['data'];
        $this->assertIsArray($debtsData);
        $this->assertArrayHasKey('debts', $debtsData);

        // assert fees
        $feesData = $this->assertJsonRequest(
            'GET',
            sprintf('/report/%s?%s', $report1->getId(), http_build_query(['groups' => ['fee']])),
            ['mustSucceed' => true, 'AuthToken' => $tokenDeputy]
        )['data'];
        $this->assertIsArray($feesData);
        $this->assertArrayHasKey('fees', $feesData);

        // assert report-submitted-by + user info
        $submittedByData = $this->assertJsonRequest(
            'GET',
            sprintf('/report/%s?%s', $report1->getId(), http_build_query(['groups' => ['report-submitted-by']])),
            ['mustSucceed' => true, 'AuthToken' => $tokenDeputy]
        )['data'];

        $this->assertEquals($user1->getId(), $submittedByData['submitted_by']['id']);
        $this->assertEquals($user1->getEmail(), $submittedByData['submitted_by']['email']);

        // assert status
        $statusData = $this->assertJsonRequest(
            'GET',
            sprintf('/report/%s?%s', $report1->getId(), http_build_query(['groups' => ['status']])),
            ['mustSucceed' => true, 'AuthToken' => $tokenDeputy]
        )['data']['status'];

        foreach (
            [
            // add here the jms_serialised_version of the ReportStatus getters
            'decisions_state',
            'contacts_state',
            'visits_care_state',
            'bank_accounts_state',
            'money_transfers_state',
            'money_in_state',
            'money_out_state',
            'money_in_short_state',
            'money_out_short_state',
            'balance_state',
            'assets_state',
            'debts_state',
            'pa_fees_expenses_state',
            'actions_state',
            'other_info_state',
            'expenses_state',
            'gifts_state',
            ] as $key
        ) {
            $this->assertIsArray($statusData[$key]);
            $this->assertArrayHasKey('state', $statusData[$key]);
            $this->assertArrayHasKey('nOfRecords', $statusData[$key]);
        }
        $this->assertIsArray($statusData);
        $this->assertArrayHasKey('status', $statusData);
    }

    public function testSubmit(): void
    {
        $result = self::$fixtureService->instantiateScenario(new Scenario(
            new CourtOrderDescriptor(new DeputySet(new DeputyDescriptor('lay1')), CourtOrderReportType::OPG102, reportList: ReportList::manyReports()),
            new Scenario(new CourtOrderDescriptor(new DeputySet(new DeputyDescriptor('lay1'))))
        ));
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1, $reportEdit]]]]] = $result;
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['orders' => [['pfa' => ['reports' => [$report2]]]]] = $result;

        $report1->setWishToProvideDocumentation('yes');

        $document = new Document($report1, 'test.pdf')->setIsReportPdf(false);
        self::fixtureService()->persist($report1);
        self::fixtureService()->persist($document);
        self::$fixtureService->flush();

        $tokenAdmin = $this->loginAsAdmin();
        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $url = '/report/' . $reportEdit->getId() . '/submit';
        $this->assertEndpointNeedsAuth('PUT', $url);
        $this->assertEndpointNotAllowedFor('PUT', $url, $tokenAdmin);
        $this->assertEndpointNotAllowedFor('PUT', '/report/' . $report2->getId() . '/submit', $tokenDeputy);

        $report = self::fixtures()->clear()->getReportById($reportEdit->getId());
        $this->assertNotNull($report);

        // add one document
        $document = new Document($report, 'file2.pdf')->setStorageReference('storageref1');
        self::fixtures()->persist($document)->flush();
        $this->assertFalse($report->getSubmitted());

        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'submit_date' => '2015-12-30',
                'agreed_behalf_deputy' => 'only_deputy',
                'agreed_behalf_deputy_explanation' => 'should not be saved',
            ],
        ]);

        // assert account created with transactions
        $report = self::fixtures()->clear()->getReportById($reportEdit->getId());
        $this->assertNotNull($report);

        $this->assertTrue($report->getSubmitted());
        $this->assertEquals($user1->getId(), $report->getSubmittedBy()?->getId());
        $this->assertEquals('only_deputy', $report->getAgreedBehalfDeputy());
        $this->assertEquals(null, $report->getAgreedBehalfDeputyExplanation());
        $this->assertEquals('2015-12-30', $report->getSubmitDate()?->format('Y-m-d'));

        // assert submission is created
        $data = $this->assertJsonRequest('GET', '/report-submission?status=pending', [
            'mustSucceed' => true,
            'AuthToken' => $tokenAdmin,
        ])['data'];
        $this->assertEquals(1, $data['counts']['pending']);
        $this->assertEquals('file2.pdf', $data['records'][0]['documents'][0]['file_name']);
    }

    public function testUnsubmit(): void
    {
        $result = self::$fixtureService->instantiateScenario(new Scenario(
            new CourtOrderDescriptor(new DeputySet(new DeputyDescriptor('lay1')), CourtOrderReportType::OPG102, reportList: ReportList::manyReports()),
            new Scenario(new CourtOrderDescriptor(new DeputySet(new DeputyDescriptor('lay1'))))
        ));
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1, $reportEdit]]]]] = $result;

        $report1->setWishToProvideDocumentation('yes');

        $document = new Document($report1, 'test.pdf')->setIsReportPdf(false);
        self::fixtureService()->persist($report1);
        self::fixtureService()->persist($document);
        self::$fixtureService->flush();

        $tokenAdmin = $this->loginAsAdmin();
        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $urlSubmit = '/report/' . $reportEdit->getId() . '/submit';

        // submit
        $this->assertJsonRequest('PUT', $urlSubmit, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'submit_date' => '2015-12-30',
                'agreed_behalf_deputy' => 'only_deputy',
                'agreed_behalf_deputy_explanation' => 'should not be saved',
            ],
        ]);

        $url = '/report/' . $reportEdit->getId() . '/unsubmit';

        $this->assertEndpointNeedsAuth('PUT', $url);
        $this->assertEndpointNotAllowedFor('PUT', $url, $tokenDeputy);

        // assert get
        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenAdmin,
            'data' => [
                'un_submit_date' => '2018-01-01',
                'due_date' => '2019-01-01',
                'start_date' => '2019-02-01',
                'end_date' => '2019-03-01',
                'unsubmitted_sections_list' => 'decisions,contacts',
            ],
        ]);

        // both
        $q = http_build_query(['groups' => ['report']]);
        // assert both groups (quick)
        $data = $this->assertJsonRequest('GET', '/report/' . $reportEdit->getId() . '?' . $q, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
        ])['data'];
        $this->assertEquals('2018-01-01', $data['un_submit_date']);
        $this->assertEquals('2019-01-01', $data['due_date']);
        $this->assertEquals('2019-02-01', $data['start_date']);
        $this->assertEquals('2019-03-01', $data['end_date']);
        $this->assertEquals('decisions,contacts', $data['unsubmitted_sections_list']);
        $this->assertFalse($data['submitted']);
        $this->assertNotNull($data['submit_date']);
    }

    public function testUpdateAuth(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['orders' => [['pfa' => ['reports' => [$report1]]]]] = $result;
        $url = '/report/' . $report1->getId();
        $this->assertEndpointNeedsAuth('PUT', $url);
    }

    public function testUpdateAcl(): void
    {
        $result = self::$fixtureService->instantiateScenario(new Scenario(
            new CourtOrderDescriptor(new DeputySet(new DeputyDescriptor('lay1')), CourtOrderReportType::OPG102),
            new Scenario(new CourtOrderDescriptor(new DeputySet(new DeputyDescriptor('lay1'))))
        ));
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1]]]]] = $result;
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['orders' => [['pfa' => ['reports' => [$report2]]]]] = $result;

        $report1->setWishToProvideDocumentation('yes');

        $document = new Document($report1, 'test.pdf')->setIsReportPdf(false);
        self::fixtureService()->persist($report1);
        self::fixtureService()->persist($document);
        self::$fixtureService->flush();

        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $url2 = '/report/' . $report2->getId();

        $this->assertEndpointNotAllowedFor('PUT', $url2, $tokenDeputy);
    }

    public function testUpdate(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1]]]]] = $result;
        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $reportId = $report1->getId();
        $url = '/report/' . $reportId;

        self::fixtures()->getReportById($reportId)->setDueDate(new \DateTime('2016-11-30'));

        // assert get
        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'start_date' => '2016-01-01',
                'end_date' => '2016-11-30',
                'balance_mismatch_explanation' => 'bme',
            ],
        ]);

        // both
        $q = http_build_query(['groups' => ['report']]);
        // assert both groups (quick)
        $data = $this->assertJsonRequest('GET', $url . '?' . $q, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
        ])['data'];
        $this->assertEquals('2016-01-01', $data['start_date']);
        $this->assertEquals('2016-11-30', $data['end_date']);
        $this->assertEquals('2016-12-21', $data['due_date']);

        // repeat test with new end date beyond 13th November 2019
        // assert put new end date
        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'start_date' => '2019-01-01',
                'end_date' => '2019-11-30',
                'balance_mismatch_explanation' => 'bme',
            ],
        ]);
        // assert both groups (quick)
        $data = $this->assertJsonRequest('GET', $url . '?' . $q, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
        ])['data'];
        $this->assertEquals('2019-01-01', $data['start_date']);
        $this->assertEquals('2019-11-30', $data['end_date']);
        $this->assertEquals('2019-12-21', $data['due_date']);
    }

    public function testDebts(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1]]]]] = $result;

        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $reportId = $report1->getId();
        $url = '/report/' . $reportId;

        // "yes"
        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'has_debts' => 'yes',
                'debts' => [
                    ['debt_type_id' => 'care-fees', 'amount' => 1, 'more_details' => 'should not be saved'],
                    ['debt_type_id' => 'credit-cards', 'amount' => 2, 'more_details' => ''],
                    ['debt_type_id' => 'loans', 'amount' => 3, 'more_details' => ''],
                    ['debt_type_id' => 'other', 'amount' => 4, 'more_details' => 'md'],
                ],
            ],
        ]);

        $q = http_build_query(['groups' => ['debt']]);
        // assert both groups (quick)
        $data = $this->assertJsonRequest('GET', $url . '?' . $q, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
        ])['data'];
        $debt = array_shift($data['debts']);
        $this->assertEquals('care-fees', $debt['debt_type_id']);
        $this->assertEquals(1, $debt['amount']);
        $this->assertEquals('', $debt['more_details']);
        $debt = array_shift($data['debts']);
        $this->assertEquals('credit-cards', $debt['debt_type_id']);
        $this->assertEquals(2.00, $debt['amount']);
        $this->assertEquals('', $debt['more_details']);
        $debt = array_shift($data['debts']);
        $this->assertEquals('loans', $debt['debt_type_id']);
        $this->assertEquals(3.00, $debt['amount']);
        $this->assertEquals('', $debt['more_details']);
        $debt = array_shift($data['debts']);
        $this->assertEquals('other', $debt['debt_type_id']);
        $this->assertEquals(4.00, $debt['amount']);
        $this->assertEquals('md', $debt['more_details']);
        $this->assertEquals(10, $data['debts_total_amount']);
        $this->assertEquals('yes', $data['has_debts']);

        // "no"
        self::fixtures()->flush()->clear();
        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'has_debts' => 'no',
                'debts' => [],
            ],
        ]);
        $data = $this->assertJsonRequest('GET', $url . '?' . $q, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
        ])['data'];
        $debt = array_shift($data['debts']);
        $this->assertEquals('care-fees', $debt['debt_type_id']);
        $this->assertEquals(0, $debt['amount']);
        $this->assertEquals('', $debt['more_details']);
        $this->assertEquals(0, $data['debts_total_amount']);
        $this->assertEquals('no', $data['has_debts']);
    }

    public function testPaFeesEditResetAndTotals(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimplePaScenario(reportType: CourtOrderReportType::OPG102));
        ['persons' => ['users' => ['pa1' => $pa1]], 'orders' => [['pfa' => ['reports' => [$pa1Client1Report1]]]]] = $result;

        self::$fixtureService->flush();

        $tokenPa = $this->loginAsPa($pa1->getEmail());

        $reportId = $pa1Client1Report1->getId();
        $url = '/report/' . $reportId;

        // save 2 fees and check they are retrieved
        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenPa,
            'data' => [
                'reason_for_no_fees' => null,
                'fees' => [
                    ['fee_type_id' => 'annual-management-fee', 'amount' => 1.1, 'more_details' => 'should be ignored'],
                    ['fee_type_id' => 'travel-costs', 'amount' => 1.2, 'more_details' => 'tc.md'],
                ],
            ],
        ]);

        $q = http_build_query(['groups' => ['fee']]);
        // assert both groups (quick)
        $data = $this->assertJsonRequest('GET', $url . '?' . $q, [
            'mustSucceed' => true,
            'AuthToken' => $tokenPa,
        ])['data'];

        $this->assertCount(7, $data['fees']);
        $this->assertEquals(1.1 + 1.2, $data['fees_total']);
        $this->assertEquals('yes', $data['has_fees']);

        $row = $data['fees'][1];
        $this->assertEquals('annual-management-fee', $row['fee_type_id']);
        $this->assertEquals(1.1, $row['amount']);
        $this->assertFalse($row['has_more_details']);
        $this->assertEquals(null, $row['more_details']);

        $row = $data['fees'][5];
        $this->assertEquals('travel-costs', $row['fee_type_id']);
        $this->assertEquals(1.2, $row['amount']);
        $this->assertTrue($row['has_more_details']);
        $this->assertEquals('tc.md', $row['more_details']);

        // "add reason. And assert fees are reset
        self::fixtures()->flush()->clear();
        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenPa,
            'data' => [
                'reason_for_no_fees' => 'rfnf',
                'fees' => [],
            ],
        ]);
        $data = $this->assertJsonRequest('GET', $url . '?' . $q, [
            'mustSucceed' => true,
            'AuthToken' => $tokenPa,
        ])['data'];

        $this->assertEquals('rfnf', $data['reason_for_no_fees']);
        $this->assertCount(count(Fee::$feeTypeIds), $data['fees']);
        $this->assertEquals(0, $data['fees_total']);
        $this->assertEquals('no', $data['has_fees']);
    }

    public function testActions(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1]]]]] = $result;

        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $url = '/report/' . $report1->getId();

        // PUT
        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'action_more_info' => 'yes',
                'action_more_info_details' => 'md2',
            ],
        ]);

        // GET and assert
        $q = http_build_query(['groups' => [
            'action-more-info',
        ]]);

        $data = $this->assertJsonRequest('GET', $url . '?' . $q, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
        ])['data'];

        $this->assertEquals('yes', $data['action_more_info']);
        $this->assertEquals('md2', $data['action_more_info_details']);
    }

    public function testMoneyInLowAssetDoesNotExist(): void
    {
        $result = self::$fixtureService->instantiateScenario(new Scenario(
            new CourtOrderDescriptor(new DeputySet(new DeputyDescriptor('lay1')), CourtOrderReportType::OPG102),
            new Scenario(new CourtOrderDescriptor(new DeputySet(new DeputyDescriptor('lay1'))))
        ));
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1]]], ['pfa' => ['reports' => [$report103]]]]] = $result;

        self::$em->clear();

        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $reportId = $report103->getId();

        $url = '/report/' . $reportId;
        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'money_in_exists' => 'No',
            ]])['data'];

        $report103 = self::fixtures()->getReportById($reportId) ?? throw new \LogicException('Bad fixture setup');

        $moneyInSectionStateStatusShort = self::fixtures()->getReportFreshSectionStatus($report103, Report::SECTION_MONEY_IN_SHORT)['state'];

        $this->assertEquals('No', $report103->getMoneyInExists());
        $this->assertEquals('incomplete', $moneyInSectionStateStatusShort);
    }

    public function testMoneyInLowAssetDoesNotExistWithReason(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report103]]]]] = $result;

        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $report = self::fixtures()->getReportById($report103->getId());
        $this->assertNotNull($report);
        $reportId = $report->getId();

        $report->setMoneyInExists('No');
        self::fixtures()->persist($report)->flush();

        $url = '/report/' . $reportId;

        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'reason_for_no_money_in' => 'No money in',
            ]])['data'];

        self::fixtures()->clear();
        $report = self::fixtures()->getReportById($report103->getId());

        $moneyInSectionStateStatusShort = self::fixtures()->getReportFreshSectionStatus($report, Report::SECTION_MONEY_IN_SHORT)['state'];

        $this->assertEquals('No money in', $report->getReasonForNoMoneyIn());
        $this->assertEquals('done', $moneyInSectionStateStatusShort);
    }

    public function testMoneyOutHighAssetExists(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimplePaScenario(reportType: CourtOrderReportType::OPG102));
        ['persons' => ['users' => ['pa1' => $pa1]], 'orders' => [['pfa' => ['reports' => [$pa1Client1Report1]]]]] = $result;

        self::$fixtureService->flush();

        $tokenPa = $this->loginAsPa($pa1->getEmail());

        $reportId = $pa1Client1Report1->getId();

        $url = '/report/' . $reportId;
        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenPa,
            'data' => [
                'money_out_exists' => 'Yes',
            ]])['data'];

        self::fixtures()->clear();
        $pa1Client1Report1 = self::fixtures()->getReportById($reportId) ?? throw new \LogicException('Bad fixture setup');

        $moneyOutSectionStateStatus = self::fixtures()->getReportFreshSectionStatus($pa1Client1Report1, Report::SECTION_MONEY_OUT)['state'];

        $this->assertEquals('Yes', $pa1Client1Report1->getMoneyOutExists());
        $this->assertEquals('incomplete', $moneyOutSectionStateStatus);
    }

    public function testMoneyCategories(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report103]]]]] = $result;

        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $report103 = self::fixtures()->getReportById($report103->getId()) ?? throw new \LogicException('Bad fixture setup');

        $url = '/report/' . $report103->getId();

        $this->assertCount(15, $report103->getMoneyShortCategories());

        // check default
        $q = http_build_query(['groups' => [
            'moneyShortCategoriesIn',
            'moneyShortCategoriesOut',
        ]]);
        $data = $this->assertJsonRequest('GET', $url . '?' . $q, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
        ])['data'];

        $this->assertCount(7, $data['money_short_categories_in']);
        $this->assertCount(8, $data['money_short_categories_out']);

        // PUT
        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'money_short_categories_in' => [
                    ['type_id' => 'state_pension_and_benefit', 'present' => true],
                    ['type_id' => 'bequests', 'present' => false],
                ],
                'money_short_categories_out' => [
                    ['type_id' => 'accomodation_costs', 'present' => true],
                    ['type_id' => 'care_fees', 'present' => false],
                ],
            ],
        ]);

        // GET and assert
        $q = http_build_query(['groups' => [
            'moneyShortCategoriesIn',
            'moneyShortCategoriesOut',
        ]]);
        $data = $this->assertJsonRequest('GET', $url . '?' . $q, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
        ])['data'];

        $this->assertEquals('state_pension_and_benefit', $data['money_short_categories_in'][0]['type_id']);
        $this->assertTrue($data['money_short_categories_in'][0]['present']);

        $this->assertEquals('accomodation_costs', $data['money_short_categories_out'][7]['type_id']);
        $this->assertTrue($data['money_short_categories_out'][7]['present']);

        $this->assertEquals('care_fees', $data['money_short_categories_out'][8]['type_id']);
        $this->assertFalse($data['money_short_categories_out'][8]['present']);
    }

    public function testAddChecklistWithSaveProgress(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1]]]]] = $result;
        self::$em->clear();

        $tokenAdmin = $this->loginAsAdmin();
        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $reportId = $report1->getId();
        $url = '/report/' . $reportId . '/checked';

        $urlSubmit = '/report/' . $report1->getId() . '/submit';
        // submit
        $this->assertJsonRequest('PUT', $urlSubmit, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'submit_date' => '2015-12-30',
                'agreed_behalf_deputy' => 'only_deputy',
                'agreed_behalf_deputy_explanation' => 'should not be saved',
            ],
        ]);

        // add new report checklist
        $checklistId = $this->assertJsonRequest('POST', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenAdmin,
            'data' => [
                'button_clicked' => 'save', // Save further information
                'reporting_period_accurate' => 'yes',
                'contact_details_upto_date' => 'yes',
                'deputy_full_name_accurate_in_sirius' => 'yes',
                'decisions_satisfactory' => 'yes',
                'consultations_satisfactory' => 'yes',
                'care_arrangements' => 'yes',
                'assets_declared_and_managed' => null,
                'debts_managed' => 'yes',
                'open_closing_balances_match' => 'yes',
                'accounts_balance' => 'yes',
                'money_movements_acceptable' => 'yes',
                'bond_adequate' => 'yes',
                'bond_order_match_sirius' => 'yes',
                'future_significant_decisions' => 'yes',
                'has_deputy_raised_concerns' => 'no',
                'case_worker_satisified' => 'yes',
            ],
        ])['data']['checklist'];

        // assert creation
        $report = self::fixtures()->getReportById($reportId);

        $checklist = $report->getChecklist();
        $this->assertNotNull($checklist);

        $this->assertEquals($checklistId, $checklist->getId());
        $this->assertEquals('yes', $checklist->getReportingPeriodAccurate());
        $this->assertEquals('yes', $checklist->getContactDetailsUptoDate());
        $this->assertEquals('yes', $checklist->getDeputyFullNameAccurateInSirius());
        $this->assertEquals('yes', $checklist->getDecisionsSatisfactory());
        $this->assertEquals('yes', $checklist->getConsultationsSatisfactory());
        $this->assertEquals('yes', $checklist->getCareArrangements());
        $this->assertEquals(null, $checklist->getAssetsDeclaredAndManaged());
        $this->assertEquals('yes', $checklist->getDebtsManaged());
        $this->assertEquals('yes', $checklist->getOpenClosingBalancesMatch());
        $this->assertEquals('yes', $checklist->getAccountsBalance());
        $this->assertEquals('yes', $checklist->getMoneyMovementsAcceptable());
        $this->assertEquals('yes', $checklist->getBondAdequate());
        $this->assertEquals('yes', $checklist->getBondOrderMatchSirius());
        $this->assertEquals('yes', $checklist->getFutureSignificantDecisions());
        $this->assertEquals('no', $checklist->getHasDeputyRaisedConcerns());
        $this->assertEquals('yes', $checklist->getCaseWorkerSatisified());
    }

    public function testAddChecklistWithFurtherInformation(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1]]]]] = $result;
        self::$em->clear();

        $tokenAdmin = $this->loginAsAdmin();
        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $reportId = $report1->getId();
        $url = '/report/' . $reportId . '/checked';

        $urlSubmit = '/report/' . $reportId . '/submit';
        // submit
        $this->assertJsonRequest('PUT', $urlSubmit, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'submit_date' => '2015-12-30',
                'agreed_behalf_deputy' => 'only_deputy',
                'agreed_behalf_deputy_explanation' => 'should not be saved',
            ],
        ]);

        // add new report checklist
        $this->assertJsonRequest('POST', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenAdmin,
            'data' => [
                'button_clicked' => 'save', // Save further information
                'reporting_period_accurate' => 'yes',
                'contact_details_upto_date' => 'yes',
                'deputy_full_name_accurate_in_sirius' => 'yes',
                'decisions_satisfactory' => 'yes',
                'consultations_satisfactory' => 'yes',
                'care_arrangements' => 'yes',
                'assets_declared_and_managed' => 'na',
                'debts_managed' => 'yes',
                'open_closing_balances_match' => 'yes',
                'accounts_balance' => 'yes',
                'money_movements_acceptable' => 'yes',
                'bond_adequate' => 'yes',
                'bond_order_match_sirius' => 'yes',
                'future_significant_decisions' => 'yes',
                'has_deputy_raised_concerns' => 'no',
                'case_worker_satisified' => 'yes',
            ],
        ])['data']['checklist'];

        // add new report checklist
        $report = self::fixtures()->getReportById($reportId);
        $checklist = $report->getChecklist();
        $this->assertNotNull($checklist);
        $checklistId = $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenAdmin,
            'data' => [
                'id' => $checklist->getId(),
                'button_clicked' => 'saveFurtherInformation',
                'save_further_information' => '', // Save further information
                'further_information_received' => 'Some more info',
                'reporting_period_accurate' => 'yes',
                'contact_details_upto_date' => 'yes',
                'deputy_full_name_accuratein_casrec' => 'yes',
                'decisions_satisfactory' => 'yes',
                'consultations_satisfactory' => 'yes',
                'care_arrangements' => 'yes',
                'assets_declared_and_managed' => 'na',
                'debts_managed' => 'yes',
                'open_closing_balances_match' => 'yes',
                'accounts_balance' => 'yes',
                'money_movements_acceptable' => 'yes',
                'bond_adequate' => 'yes',
                'bond_order_match_sirius' => 'yes',
                'future_significant_decisions' => 'yes',
                'has_deputy_raised_concerns' => 'no',
                'case_worker_satisified' => 'yes',
            ],
        ])['data']['checklist'];

        // assert creation
        $report = self::fixtures()->getReportById($reportId);
        $this->assertNotNull($report);
        $checklist = $report->getChecklist();
        $this->assertNotNull($checklist);
        $this->assertEquals($checklistId, $checklist->getId());
        $this->assertEquals('yes', $checklist->getReportingPeriodAccurate());
        $this->assertEquals('yes', $checklist->getContactDetailsUptoDate());
        $this->assertEquals('yes', $checklist->getDeputyFullNameAccurateInSirius());
        $this->assertEquals('yes', $checklist->getDecisionsSatisfactory());
        $this->assertEquals('yes', $checklist->getConsultationsSatisfactory());
        $this->assertEquals('yes', $checklist->getCareArrangements());
        $this->assertEquals('na', $checklist->getAssetsDeclaredAndManaged());
        $this->assertEquals('yes', $checklist->getDebtsManaged());
        $this->assertEquals('yes', $checklist->getOpenClosingBalancesMatch());
        $this->assertEquals('yes', $checklist->getAccountsBalance());
        $this->assertEquals('yes', $checklist->getMoneyMovementsAcceptable());
        $this->assertEquals('yes', $checklist->getBondAdequate());
        $this->assertEquals('yes', $checklist->getBondOrderMatchSirius());
        $this->assertEquals('yes', $checklist->getFutureSignificantDecisions());
        $this->assertEquals('no', $checklist->getHasDeputyRaisedConcerns());
        $this->assertEquals('yes', $checklist->getCaseWorkerSatisified());

        // assert checklist information created
        $checklistInfo = $checklist->getChecklistInformation();
        $this->assertCount(1, $checklistInfo);

        // assert checklist information saved correctly
        $checklistInfo = $checklistInfo[0];
        $this->assertEquals($checklist->getId(), $checklistInfo->getChecklist()->getId());
        $this->assertNotEmpty($checklistInfo->getId());
        $this->assertNotEmpty($checklistInfo->getCreatedBy());
        $this->assertNotEmpty($checklistInfo->getCreatedOn());
        $this->assertEquals('Some more info', $checklistInfo->getInformation());
    }

    public function testUpdateAndCompleteChecklist(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['persons' => ['users' => ['lay1' => $user1]], 'orders' => [['pfa' => ['reports' => [$report1]]]]] = $result;
        self::$em->clear();

        $tokenAdmin = $this->loginAsAdmin();
        $tokenDeputy = $this->loginAsDeputy($user1->getEmail());

        $reportId = $report1->getId();
        $url = '/report/' . $reportId . '/checked';

        // submit
        $urlSubmit = '/report/' . $reportId . '/submit';
        $this->assertJsonRequest('PUT', $urlSubmit, [
            'mustSucceed' => true,
            'AuthToken' => $tokenDeputy,
            'data' => [
                'submit_date' => '2015-12-30',
                'agreed_behalf_deputy' => 'only_deputy',
                'agreed_behalf_deputy_explanation' => 'should not be saved',
            ],
        ]);

        // add new report checklist
        $this->assertJsonRequest('POST', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenAdmin,
            'data' => [
                'button_clicked' => 'save', // Save further information
                'reporting_period_accurate' => 'yes',
                'contact_details_upto_date' => 'yes',
                'deputy_full_name_accurate_in_sirius' => 'yes',
                'further_information_received' => 'Some more info',
                'decisions_satisfactory' => 'yes',
                'consultations_satisfactory' => 'yes',
                'care_arrangements' => 'yes',
                'assets_declared_and_managed' => 'na',
                'debts_managed' => 'yes',
                'open_closing_balances_match' => 'yes',
                'accounts_balance' => 'yes',
                'money_movements_acceptable' => 'yes',
                'bond_adequate' => 'yes',
                'bond_order_match_sirius' => 'yes',
                'future_significant_decisions' => 'yes',
                'has_deputy_raised_concerns' => 'no',
                'case_worker_satisified' => 'yes',
            ],
        ])['data']['checklist'];

        // assert submit fails due to missing fields
        $report = self::fixtures()->getReportById($reportId);
        $this->assertNotNull($report);
        $checklist = $report->getChecklist();
        $this->assertNotNull($checklist);

        $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => false,
            'AuthToken' => $tokenAdmin,
            'data' => [
                'id' => $checklist->getId(),
                'button_clicked' => 'saveAndDownload',
            ],
        ]);

        // clear cache between updates
        self::fixtures()->clear();

        // update report checklist with missing fields
        $checklistId = $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $tokenAdmin,
            'data' => [
                'id' => $checklist->getId(),
                'button_clicked' => 'saveAndDownload',
                'lodging_summary' => 'All complete',
                'final_decision' => 'for-review',
            ],
        ])['data']['checklist'];

        // assert creation
        $report = self::fixtures()->getReportById($reportId);
        $this->assertNotNull($report);
        $checklist = $report->getChecklist();
        $this->assertNotNull($checklist);

        $this->assertEquals($checklistId, $checklist->getId());
        $this->assertEquals('yes', $checklist->getReportingPeriodAccurate());
        $this->assertEquals('yes', $checklist->getContactDetailsUptoDate());
        $this->assertEquals('yes', $checklist->getDeputyFullNameAccurateInSirius());
        $this->assertEquals('yes', $checklist->getDecisionsSatisfactory());
        $this->assertEquals('yes', $checklist->getConsultationsSatisfactory());
        $this->assertEquals('yes', $checklist->getCareArrangements());
        $this->assertEquals('na', $checklist->getAssetsDeclaredAndManaged());
        $this->assertEquals('yes', $checklist->getDebtsManaged());
        $this->assertEquals('yes', $checklist->getOpenClosingBalancesMatch());
        $this->assertEquals('yes', $checklist->getAccountsBalance());
        $this->assertEquals('yes', $checklist->getMoneyMovementsAcceptable());
        $this->assertEquals('yes', $checklist->getBondAdequate());
        $this->assertEquals('yes', $checklist->getBondOrderMatchSirius());
        $this->assertEquals('yes', $checklist->getFutureSignificantDecisions());
        $this->assertEquals('no', $checklist->getHasDeputyRaisedConcerns());
        $this->assertEquals('yes', $checklist->getCaseWorkerSatisified());
        $this->assertEquals('All complete', $checklist->getLodgingSummary());
        $this->assertEquals('for-review', $checklist->getFinalDecision());

        // assert checklist information created
        $checklistInfo = $checklist->getChecklistInformation();
        $this->assertCount(1, $checklistInfo);

        // assert checklist information saved correctly
        $checklistInfo = $checklistInfo[0];
        $this->assertEquals($checklist->getId(), $checklistInfo->getChecklist()->getId());
        $this->assertNotEmpty($checklistInfo->getId());
        $this->assertNotEmpty($checklistInfo->getCreatedBy());
        $this->assertNotEmpty($checklistInfo->getCreatedOn());
        $this->assertEquals('Some more info', $checklistInfo->getInformation());

        self::fixtures()->clear();
    }

    #[Test]
    public function getQueuedDocumentsUsesSecretAuth(): void
    {
        $return = $this->assertJsonRequest('GET', '/report/all-with-queued-checklists', [
            'mustFail' => true,
            'ClientSecret' => 'WRONG CLIENT SECRET',
            'assertCode' => 403,
            'assertResponseCode' => 403,
            'data' => ['row_limit' => 100],
        ]);

        $this->assertStringContainsString('client secret not accepted', $return['message']);

        $return = $this->assertJsonRequest('GET', '/report/all-with-queued-checklists', [
            'mustSucceed' => true,
            'ClientSecret' => API_TOKEN_DEPUTY,
            'data' => ['row_limit' => 100],
        ]);

        $this->assertSame([], $return['data']);
    }

    public function testRefreshReportCache(): void
    {
        $result = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());
        ['orders' => [['pfa' => ['reports' => [$report1]]]]] = $result;

        $report1->setWishToProvideDocumentation('yes');

        $document = new Document($report1, 'test.pdf')->setIsReportPdf(false);
        self::fixtureService()->persist($report1);
        self::fixtureService()->persist($document);
        self::$fixtureService->flush();
        self::$em->clear();

        $tokenAdmin = $this->loginAsAdmin();

        $initialCache = $report1->getSectionStatusesCached();
        $this->assertEquals(['state' => 'not-started', 'nOfRecords' => 0], $initialCache['documents']);
        $this->assertEquals('notStarted', $report1->getReportStatusCached());

        $reportId = $report1->getId();
        $uri = sprintf('/report/%s/refresh-cache', $reportId);

        $return = $this->assertJsonRequest('POST', $uri, [
            'mustSucceed' => true,
            'AuthToken' => $tokenAdmin,
            'data' => ['sectionIds' => ['documents']],
        ]);

        // We get the same report back that we updated the cache of
        $this->assertEquals($reportId, $return['data']['id']);

        // Cache is updated
        $updatedReport = self::fixtures()->getReportById($reportId);
        $updatedCache = $updatedReport->getSectionStatusesCached();

        $this->assertEquals(['state' => 'done', 'nOfRecords' => 1], $updatedCache['documents']);
        $this->assertEquals('notFinished', $updatedReport->getReportStatusCached());
    }
}
