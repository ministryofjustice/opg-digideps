<?php

namespace Tests\OPG\Digideps\Backend\Integration\Controller;

use OPG\Digideps\Backend\Entity\Client;
use OPG\Digideps\Backend\Entity\Deputy;
use OPG\Digideps\Backend\Entity\User;
use OPG\Digideps\Backend\Fixture\CourtOrderDescriptor;
use OPG\Digideps\Backend\Fixture\DeputySet;
use OPG\Digideps\Backend\Fixture\DeputyDescriptor;
use OPG\Digideps\Backend\Fixture\Scenario;
use OPG\Digideps\Common\CourtOrder\CourtOrderReportType;
use OPG\Digideps\Common\Deputy\DeputyType;

class ClientControllerTest extends AbstractTestController
{
    private static User $deputy1;
    private static Client $client1;
    private static $deputy2;
    private static $client2;
    private static $deputy3;
    private static $deputy4;
    private static $coDeputy;
    private static $primaryUserAccount;
    private static $primaryAccountClient;
    private static $primaryAccountDischargedClient;
    private static $tokenAdmin;
    private static $tokenDeputy;
    private static $tokenCoDeputy;
    private static $tokenMultiClientPrimaryDeputy;
    private static $tokenPa;
    private static $tokenProf;

    // pa
    private static Client $pa1Client1;

    private array $updateDataLay = [
        'firstname' => 'Firstname',
        'lastname' => 'Lastname',
        'case_number' => 'CaseNumber',
        'allowed_court_order_types' => [],
        'address' => 'Address',
        'address2' => 'Address2',
        'address3' => 'Address3',
        'address4' => 'Address4',
        'address5' => 'Address5',
        'postcode' => 'Postcode',
        'country' => 'Country',
        'phone' => 'Phone',
        'court_date' => '2015-12-31',
    ];

    private array $updateDataPa = [
        'firstname' => 'f',
        'lastname' => 'l',
        'address' => 'a1',
        'address2' => 'a2',
        'address3' => 'a3',
        'address4' => 'a4',
        'address5' => 'a5',
        'postcode' => 'p',
        'phone' => 'p',
        'email' => 'e',
        'date_of_birth' => '1947-1-31',
    ];

    public static function setUpBeforeClass(): void
    {
        // This is here to prevent the default setup until tests that fail with it are altered
    }

    public function setUp(): void
    {
        parent::setUp();

        self::setupFixtures();

        self::$fixtures::deleteReportsData(['client']);

        if (self::$tokenAdmin === null) {
            self::$tokenAdmin = $this->loginAsAdmin();
            self::$tokenDeputy = $this->loginAsDeputy();
            self::$tokenMultiClientPrimaryDeputy = $this->loginAsMultiClientPrimaryDeputy();
            self::$tokenCoDeputy = $this->loginAsCoDeputy();
            self::$tokenProf = $this->loginAsProf();
        }

        ['client' => self::$client1, 'persons' => ['users' => ['lay1' => self::$deputy1]]] = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());

        // deputy 2
        self::$deputy2 = self::fixtures()->createUser();
        self::$client2 = self::fixtures()->createClient(self::$deputy2, ['setFirstname' => 'deputy2Client1']);

        // deputy 3
        self::$deputy3 = self::fixtures()->createDeputy();

        // deputy 4 w/ Co-deputy (Deputy 5)
        self::$deputy4 = self::fixtures()->getRepo(User::class)->findOneByEmail('main-deputy@example.org');
        self::$coDeputy = self::fixtures()->getRepo(User::class)->findOneByEmail('co-deputy@example.org');
        self::fixtures()->createCoDeputyClient([self::$deputy4, self::$coDeputy], ['setFirstname' => 'coDeputyClient1']);

        // multi-client deputy
        self::$primaryUserAccount = self::fixtures()->getRepo(User::class)->findOneByEmail('multi-client-primary-deputy@example.org');
        self::$primaryAccountClient = self::fixtures()->createClient(self::$primaryUserAccount, ['setFirstname' => 'Multi-Client1', 'setCaseNumber' => '34566543']);
        self::$primaryAccountDischargedClient = self::fixtures()->createClient(self::$primaryUserAccount, ['setFirstname' => 'clientName', 'setCaseNumber' => '34566544', 'setDeletedAt' => new \DateTime()]);

        ['client' => self::$pa1Client1, 'persons' => ['users' => ['admin1' => $pa1]]] = self::$fixtureService->instantiateScenario(Scenario::newSimpleAdminPaScenario());
        self::fixtures()->flush()->clear();

        self::$tokenPa = $this->loginAsPa($pa1->getEmail());
    }

    /**
     * clear fixtures.
     */
    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();

        self::fixtures()->clear();
    }

    public function testUpsertAuth(): void
    {
        $url = '/client/upsert';
        $this->assertEndpointNeedsAuth('POST', $url);
        $this->assertEndpointNeedsAuth('PUT', $url);

        $this->assertEndpointNotAllowedFor('POST', $url, self::$tokenAdmin);
        $this->assertEndpointNotAllowedFor('PUT', $url, self::$tokenAdmin);
    }

    public function testUpsertPostLayDeputy(): void
    {
        $url = '/client/upsert';

        $return = $this->assertJsonRequest('POST', $url, [
            'mustSucceed' => true,
            'AuthToken' => $this->loginAsDeputy(self::$deputy1->getEmail()),
            'data' => ['users' => [0 => self::$deputy1->getId()]] + $this->updateDataLay,
        ]);
        self::fixtures()->clear();

        $client = self::fixtures()->getRepo(Client::class)->find($return['data']['id']); /* @var $client Client */
        $this->assertEquals('Firstname', $client->getFirstname());
        $this->assertCount(1, $client->getUsers());
        $this->assertEquals(self::$deputy1->getId(), $client->getUsers()->first()->getId());
    }

    public function testUpsertPutLayDeputy(): void
    {
        $url = '/client/upsert';

        $this->assertEndpointNotAllowedFor('PUT', $url, self::$tokenAdmin);

        // Lay deputy
        $return = $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => $this->loginAsDeputy(self::$deputy1->getEmail()),
            'data' => ['id' => self::$client1->getId()] + $this->updateDataLay,
        ]);
        self::fixtures()->clear();
        $client = self::fixtures()->getRepo(Client::class)->find($return['data']['id']); /* @var $client Client */
        $this->assertEquals('Firstname', $client->getFirstname());
        $this->assertEquals('Lastname', $client->getLastname());
        $this->assertEquals('Address', $client->getAddress());
        $this->assertEquals('Address2', $client->getAddress2());
        $this->assertEquals('Postcode', $client->getPostcode());
        $this->assertEquals('Address3', $client->getAddress3());
        $this->assertEquals('Address4', $client->getAddress4());
        $this->assertEquals('Address5', $client->getAddress5());
        $this->assertEquals('Phone', $client->getPhone());
        $this->assertEquals(self::$client1->getDateOfBirth()?->format('Y-m-d'), $client->getDateOfBirth()?->format('Y-m-d'));
        $this->assertEquals('2015-12-31', $client->getCourtDate()?->format('Y-m-d'));
        $this->assertEquals(self::$deputy1->getId(), $client->getUsers()->first()->getId());
    }

    public function testUpsertPutPA(): void
    {
        $url = '/client/upsert';

        $this->assertEndpointNotAllowedFor('PUT', $url, self::$tokenAdmin);

        // PA
        $return = $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => self::$tokenPa,
            'data' => ['id' => self::$pa1Client1->getId()] + $this->updateDataPa,
        ]);
        self::fixtures()->clear();
        $client = self::fixtures()->getRepo(Client::class)->find($return['data']['id']); /* @var $client Client */
        $this->assertEquals('f', $client->getFirstname());
        $this->assertEquals('l', $client->getLastname());
        $this->assertEquals('a1', $client->getAddress());
        $this->assertEquals('a2', $client->getAddress2());
        $this->assertEquals('a3', $client->getAddress3());
        $this->assertEquals('a4', $client->getAddress4());
        $this->assertEquals('a5', $client->getAddress5());
        $this->assertEquals('p', $client->getPostcode());
        $this->assertEquals('p', $client->getPhone());
        $this->assertEquals('1947-01-31', $client->getDateOfBirth()->format('Y-m-d'));
        $this->assertEquals(self::$pa1Client1->getCaseNumber(), $client->getCaseNumber()); // assert not changed
    }

    public function testFindByIdAuth(): void
    {
        $url = '/client/' . self::$client1->getId();
        $this->assertEndpointNeedsAuth('GET', $url);
    }

    public function testFindByIdAclNotAllowed(): void
    {
        $url = '/client/' . self::$primaryAccountClient->getId();

        $this->assertEndpointNotAllowedFor('GET', $url, self::$tokenDeputy);
        $this->assertEndpointNotAllowedFor('GET', $url, self::$tokenCoDeputy);
        $this->assertEndpointNotAllowedFor('GET', $url, self::$tokenPa);
        $this->assertEndpointNotAllowedFor('GET', $url, self::$tokenProf);
    }

    public function testFindByIdDischargedClientNotFound(): void
    {
        $url = '/client/' . self::$primaryAccountDischargedClient->getId();

        $this->assertEndpointNotFoundFor('GET', $url, self::$tokenMultiClientPrimaryDeputy);
    }

    public function testFindByIdAclAllowed(): void
    {
        $url = '/client/' . self::$primaryAccountClient->getId();
        $url3 = '/client/' . self::$pa1Client1->getId();

        $this->assertEndpointAllowedFor('GET', $url, self::$tokenMultiClientPrimaryDeputy);

        $this->assertEndpointAllowedFor('GET', $url3, self::$tokenPa);
    }

    public function testFindById(): void
    {
        ['persons' => ['users' => ['lay1' => $layUser]], 'client' => $client] = self::$fixtureService->instantiateScenario(Scenario::newSimpleLayScenario());

        // Lay
        $url = '/client/' . $client->getId();
        $token = $this->loginAsDeputy($layUser->getEmail());
        $data = $this->assertJsonRequest('GET', $url, [
            'mustSucceed' => true,
            'AuthToken' => $token,
        ])['data'];
        $this->assertEquals($client->getId(), $data['id']);
        $this->assertEquals($client->getFirstname(), $data['firstname']);

        ['persons' => ['users' => ['admin1' => $adminUser]], 'client' => $client, 'orders' => [['pfa' => ['reports' => [$report]]]]] = self::$fixtureService->instantiateScenario(Scenario::newSimpleAdminPaScenario());

        // PA
        $url = '/client/' . $client->getId() . '?' . http_build_query(['groups' => ['client', 'report-id', 'current-report']]);
        $token = $this->loginAsPaAdmin($adminUser->getEmail());
        $data = $this->assertJsonRequest('GET', $url, [
            'mustSucceed' => true,
            'AuthToken' => $token,
        ])['data'];
        $this->assertEquals($client->getId(), $data['id']);
        $this->assertEquals($client->getFirstname(), $data['firstname']);
        $this->assertEquals($report->getId(), $data['current_report']['id']);
    }

    public function testV2FindByIdReturnsAllOrganisationsForClient(): void
    {
        $scenario = new Scenario(new CourtOrderDescriptor(
            new DeputySet(
                new DeputyDescriptor('first-pro', DeputyType::PRO, emailDomain: 'first-org'),
                new DeputyDescriptor('second-pro', DeputyType::PRO, emailDomain: 'second-org'),
            ),
            CourtOrderReportType::OPG103
        ));
        $fixture = self::$fixtureService->instantiateScenario($scenario);
        $client = $fixture['client'];
        $expectedOrganisations = array_values(array_map(
            static fn ($organisation) => $organisation->getName(),
            $fixture['persons']['organisations']
        ));

        /** @var array $data */
        $data = $this->assertJsonRequest('GET', '/v2/client/' . $client->getId(), [
            'mustSucceed' => true,
            'AuthToken' => $this->loginAsAdmin(),
        ])['data'];

        /** @var array $orgs */
        $orgs = $data['organisations'] ?? [];

        self::assertArrayHasKey('organisations', $data);
        self::assertSame($expectedOrganisations, array_column($orgs, 'name'));
        self::assertArrayNotHasKey('organisation', $data);
    }

    public function testArchiveClientAuth(): void
    {
        $url = '/client/' . self::$pa1Client1->getId() . '/archive';

        $this->assertEndpointNeedsAuth('PUT', $url);
        $this->assertEndpointNotAllowedFor('PUT', $url, self::$tokenDeputy);
        $this->assertEndpointNotAllowedFor('PUT', $url, self::$tokenAdmin);
    }

    public function testArchiveClient(): void
    {
        $url = '/client/' . self::$pa1Client1->getId() . '/archive';
        $return = $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => self::$tokenPa,
            'data' => [],
        ]);
        $client = self::fixtures()->clear()->getRepo(Client::class)->find($return['data']['id']);

        $this->assertInstanceOf(Client::class, $client);
        $this->assertInstanceOf(\DateTime::class, $client->getArchivedAt());
    }

    public function testDetailsAction(): void
    {
        $url = '/client/' . self::$client1->getId() . '/details';

        $this->assertJsonRequest('GET', $url, [
            'mustFail' => true,
            'AuthToken' => self::$tokenDeputy,
        ])['data'];

        $this->assertJsonRequest('GET', $url, [
            'mustFail' => true,
            'AuthToken' => self::$tokenPa,
        ])['data'];

        $data = $this->assertJsonRequest('GET', $url, [
            'mustSucceed' => true,
            'AuthToken' => self::$tokenAdmin,
        ])['data'];

        $this->assertEquals(self::$client1->getFirstName(), $data['firstname']);
        $this->assertCount(1, $data['users']);
        $this->assertCount(1, $data['reports']);
    }

    public function testGetAllAction(): void
    {
        $url = '/client/get-all';

        $this->assertJsonRequest('GET', $url, [
            'mustFail' => true,
            'AuthToken' => self::$tokenDeputy,
        ])['data'];

        $this->assertJsonRequest('GET', $url, [
            'mustFail' => true,
            'AuthToken' => self::$tokenPa,
        ])['data'];

        $data = (array)$this->assertJsonRequest('GET', $url, [
            'mustSucceed' => true,
            'AuthToken' => self::$tokenAdmin,
        ])['data'];

        $this->assertCount(6, $data);
    }

    public function testUpdateDeputy(): void
    {
        $url = '/client/' . self::$client2->getId() . '/update-deputy/' . self::$deputy3->getId();

        $return = $this->assertJsonRequest('PUT', $url, [
            'mustSucceed' => true,
            'AuthToken' => self::$tokenDeputy,
            'data' => [],
        ]);
        $client = self::fixtures()->clear()->getRepo(Client::class)->find($return['data']['clientId']);

        $this->assertInstanceOf(Client::class, $client);
        $this->assertInstanceOf(Deputy::class, $client->getDeputy());
    }
}
