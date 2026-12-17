<?php

declare(strict_types=1);

namespace Tests\OPG\Digideps\Backend\Integration\v2\Controller;

use OPG\Digideps\Backend\Fixture\ReportList;
use OPG\Digideps\Common\CourtOrder\CourtOrderReportType;
use OPG\Digideps\Common\Deputy\DeputyType;
use OPG\Digideps\Backend\Entity\User;
use OPG\Digideps\Backend\Fixture\CourtOrderDescriptor;
use OPG\Digideps\Backend\Fixture\DeputySet;
use OPG\Digideps\Backend\Fixture\Scenario;
use OPG\Digideps\Backend\Fixture\UserType;
use Tests\OPG\Digideps\Backend\Integration\Controller\AbstractTestController;

class CourtOrderControllerTest extends AbstractTestController
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
    }

    public function testGetByUidActionNoAuthFail()
    {
        self::assertEndpointNeedsAuth('GET', '/v2/courtorder/71101111');
    }

    public function testGetByUidActionCourtOrderNotFoundFail(): void
    {
        $user = self::$fixtureService->instantiateOnlyUser(UserType::Deputy, DeputyType::LAY);

        // log in and fetch court order which doesn't exist
        $token = self::loginAsDeputy($user->getEmail());

        // make the API call
        self::assertJsonRequest(
            'GET',
            '/v2/courtorder/9292777777',
            ['AuthToken' => $token, 'mustFail' => true, 'assertResponseCode' => 404]
        );
    }

    public function testGetByUidActionUserIsNotADeputyFail(): void
    {
        // add a court order
        ['orders' => [['hw' => ['order' => $courtOrder]]]] = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario(reportType: CourtOrderReportType::OPG104));

        // log in, and fetch court order which exists, but user has no deputy record
        $user = self::$fixtureService->instantiateOnlyUser(UserType::Deputy, DeputyType::LAY);

        $token = self::loginAsDeputy($user->getEmail());

        self::assertJsonRequest(
            'GET',
            "/v2/courtorder/{$courtOrder->getId()}",
            ['AuthToken' => $token, 'mustFail' => true, 'assertResponseCode' => 404]
        );
    }

    public function testGetByUidActionUserIsNotADeputyOnCourtOrderFail(): void
    {
        // add a court order
        ['orders' => [['hw' => ['order' => $courtOrder]]]] = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario(reportType: CourtOrderReportType::OPG104));

        // create a deputy for the user, so they have a valid deputy record, but don't associate with court order
        ['persons' => ['users' => ['lay1' => $user]]] = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());

        // log in, and fetch court order which exists but for which the logged-in user is not a deputy
        $token = self::loginAsDeputy($user->getEmail());

        self::assertJsonRequest(
            'GET',
            "/v2/courtorder/{$courtOrder->getId()}",
            ['AuthToken' => $token, 'mustFail' => true, 'assertResponseCode' => 404]
        );
    }

    public function testGetByUidActionSuccess(): void
    {
        ['persons' => ['users' => ['lay1' => $user]], 'orders' => [['hw' => ['order' => $courtOrder, 'reports' => [$submitted, $open]]]]] = self::$fixtureService->instantiateScenario(
            new Scenario(new CourtOrderDescriptor(DeputySet::oneLay(), CourtOrderReportType::OPG104, reportList: ReportList::manyReports()))
        );

        // login to get the token for API calls
        $token = self::loginAsDeputy($user->getEmail());

        // make the API call
        $responseJson = self::assertJsonRequest(
            'GET',
            "/v2/courtorder/{$courtOrder->getCourtOrderUid()}",
            ['AuthToken' => $token, 'mustSucceed' => true]
        );

        // assertions
        $this->assertCount(2, $responseJson['data']['reports']);

        // check that data we need for determining the unsubmitted (current) report is available
        foreach ($responseJson['data']['reports'] as $report) {
            if ($report['submitted']) {
                // previous submitted report
                $actualSubmitDate = new \DateTime($report['submit_date']);
                $this->assertEquals($submitted->getSubmitDate()?->format(\DateTime::ATOM), $actualSubmitDate->format(\DateTime::ATOM));
                $this->assertNull($report['un_submit_date']);
            } else {
                // current report => no submit date or unsubmit date
                $this->assertNull($report['submit_date']);
                $this->assertNull($report['un_submit_date']);
            }
        }
    }
}
