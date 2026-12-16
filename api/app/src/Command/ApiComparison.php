<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Command;

use OPG\Digideps\Backend\Entity\User;
use Doctrine\DBAL\ArrayParameterType;
use OPG\Digideps\Backend\Service\ResponseComparison\ResponseComparer;
use Doctrine\ORM\EntityManagerInterface;
use GuzzleHttp\ClientInterface;
use Predis\Client;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Doctrine\DBAL\ParameterType;

class ApiComparison extends Command
{
    public static $defaultName = 'digideps:api:api-comparison';

    private EntityManagerInterface $entityManager;
    protected ClientInterface $httpClient;
    private readonly Client $redis;
    private string $baseurl;

    /** @var array<string, ResponseComparer> */
    private array $comparerMap = [];

    /**
     * @param iterable<ResponseComparer> $comparers
     */
    public function __construct(
        EntityManagerInterface $entityManager,
        ClientInterface $httpClient,
        Client $redis,
        iterable $comparers,
    ) {
        parent::__construct();
        $this->entityManager = $entityManager;
        $this->httpClient = $httpClient;
        $this->redis = $redis;

        foreach ($comparers as $comparer) {
            $this->comparerMap[$comparer->getRoute()] = $comparer;
        }

        $url = getenv('API_URL');
        if (!is_string($url) || empty($url)) {
            throw new \RuntimeException('Invalid or missing API_URL env variable');
        }
        $this->baseurl = $url;
    }

    protected function configure(): void
    {
        $this
            ->addArgument('legacyRoute', InputArgument::REQUIRED, 'Legacy URI')
            ->addArgument('newRoute', InputArgument::REQUIRED, 'New URI')
            ->addArgument('userIds', InputArgument::REQUIRED, 'User IDs');
    }


    /**
     * @param array<int<0, max>|string, mixed> $params
     * @return array<array<string, mixed>>
     */
    protected function getIdsToUse(string $sqlStatement, array $params = []): array
    {
        try {
            $conn = $this->entityManager->getConnection();


            // SQL is provided by trusted ResponseComparer implementations.
            // User-controlled values are passed separately as bound parameters.
            // nosemgrep: php.doctrine.security.audit.doctrine-dbal-dangerous-query.doctrine-dbal-dangerous-query
            $result = $conn->executeQuery(
                $sqlStatement,
                $params,
                [
                    'allUsers' => ParameterType::BOOLEAN,
                    'userIds' => ArrayParameterType::INTEGER,
                ]
            );

            $rows = $result->fetchAllAssociative();

            assert(count($rows) > 0, 'Expected at least one row from the SQL query');

            foreach ($rows as $row) {
                assert(array_key_exists('user_id', $row));
            }

            return $rows;
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                'Database query failed: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    protected function getAuthToken(int $user_id): string
    {
        $user = $this->entityManager->getRepository(User::class)->find($user_id);

        assert($user !== null, "User with ID {$user_id} not found");
        assert($user instanceof User, "Expected instance of User for {$user_id}");

        try {
            $token = new UsernamePasswordToken($user, 'none', $user->getRoles());
            $authToken = 'frontend_' . $user->getId() . '_' . sha1(microtime() . spl_object_hash($user) . rand(1, 999));
        } catch (\Throwable $e) {
            throw new \RuntimeException("Error generating auth token for user_id {$user_id}: " . $e->getMessage(), 0, $e);
        }

        try {
            $this->redis->set($authToken, serialize($token));
        } catch (\Throwable $e) {
            throw new \RuntimeException("Error setting redis record for user {$user_id}: " . $e->getMessage(), 0, $e);
        }

        return $authToken;
    }

    protected function getUrls(string $baseUrl, string $legacyRoute, string $newRoute, array $ids): array
    {
        assert(
            preg_match('#^https?://#', $baseUrl) === 1,
            sprintf('Base URL "%s" must start with http:// or https://', $baseUrl)
        );

        $legacyUrl = $this->injectIdsIntoRoute($legacyRoute, $ids);
        $newUrl = $this->injectIdsIntoRoute($newRoute, $ids);

        $fullLegacyUrl = rtrim($baseUrl, '/') . '/' . ltrim($legacyUrl, '/');
        $fullNewUrl = rtrim($baseUrl, '/') . '/' . ltrim($newUrl, '/');

        assert(
            !str_contains($fullLegacyUrl, $legacyUrl . '//'),
            sprintf('URL "%s" contains more than one slash after base URL', $fullLegacyUrl)
        );

        return [
            'legacyUrl' => $fullLegacyUrl,
            'newUrl' => $fullNewUrl,
        ];
    }

    private function injectIdsIntoRoute(string $route, array $ids): string
    {
        preg_match_all('/\{[^}]+\}/', $route, $matches);
        $placeholderCount = count($matches[0]);
        $idCount = count($ids);

        assert(
            $placeholderCount === $idCount,
            sprintf(
                'Mismatched ID count: expected %d IDs to match %d placeholders in route "%s"',
                $placeholderCount,
                $idCount,
                $route
            )
        );

        $result = preg_replace_callback('/\{[^}]+\}/', function () use (&$ids): string {
            return (string) array_shift($ids);
        }, $route);

        assert(is_string($result), 'preg_replace_callback must return string');

        return $result;
    }

    private function extractNonUserIds(array $row): array
    {
        try {
            $extracted_ids = array_values(array_filter($row, fn ($key): bool => $key !== 'user_id', ARRAY_FILTER_USE_KEY));
        } catch (\Throwable $e) {
            throw new \RuntimeException('Error extracting ids from row: ' . $e->getMessage(), 0, $e);
        }

        assert(count($extracted_ids) > 0, 'No ids other than user_id exist in row');

        return $extracted_ids;
    }

    protected function getApiResponse(string $authToken, string $url): ResponseInterface
    {
        try {
            return $this->httpClient->request('GET', $url, [
                'headers' => [
                    'AuthToken' => $authToken,
                    'ClientSecret' => getenv('SECRETS_FRONT_KEY'),
                    'Accept' => 'application/json',
                ],
            ]);
        } catch (\Throwable $e) {
            throw new \RuntimeException(sprintf('Failed to fetch API response from URL "%s": %s', $url, $e->getMessage()), 0, $e);
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $failed = false;

        $legacyRoute = $input->getArgument('legacyRoute');
        if (!is_string($legacyRoute)) {
            throw new \InvalidArgumentException('Expected legacyRoute argument to be a string.');
        }

        $newRoute = $input->getArgument('newRoute');
        if (!is_string($newRoute)) {
            throw new \InvalidArgumentException('Expected newRoute argument to be a string.');
        }

        $userIds = $input->getArgument('userIds');
        if (!is_string($userIds)) {
            throw new \InvalidArgumentException('Expected userIds argument to be a string.');
        }

        $comparer = $this->comparerMap[$legacyRoute] ?? throw new \InvalidArgumentException("No comparer defined for route: $legacyRoute");

        $allUsers = strtolower(trim($userIds)) === 'all';

        $userIdsArray = $allUsers
            ? [0]
            : array_map('trim', explode(',', $userIds));

        if (!$allUsers) {
            foreach ($userIdsArray as $id) {
                if (!ctype_digit($id)) {
                    throw new \InvalidArgumentException(
                        'User IDs must be integers or "all".'
                    );
                }
            }
        }

        $userIdsArray = array_map('intval', $userIdsArray);

        $rows = $this->getIdsToUse(
            $comparer->getSqlStatement(),
            [
                'allUsers' => $allUsers,
                'userIds' => $userIdsArray,
            ]
        );

        $counts = [
            'success' => 0,
            'failure' => 0,
        ];

        foreach ($rows as $row) {
            try {
                $user_id = $row['user_id'];
                $authToken = $this->getAuthToken($user_id);
                $ids = $this->extractNonUserIds($row);
                $urls = $this->getUrls($this->baseurl, $legacyRoute, $newRoute, $ids);

                $resultLegacy = $this->getApiResponse($authToken, $urls['legacyUrl']);
                $resultNew = $this->getApiResponse($authToken, $urls['newUrl']);

                $compareResult = $comparer->compare(
                    $resultLegacy,
                    $resultNew,
                    $this->baseurl,
                    fn (string $url) => $this->getApiResponse($authToken, $url)
                );

                if (!$compareResult['matching']) {
                    ++$counts['failure'];
                    $output->writeln('<comment>Differences detected for user_id: </comment>' . $user_id);
                    $output->writeln('<comment>Comparison: </comment>' . $compareResult['legacy'] . ' <--OLD #### NEW --> ' . $compareResult['new']);
                } else {
                    ++$counts['success'];
                    $output->writeln('<info>No differences found for user_id: </info>' . $user_id);
                }
            } catch (\Exception $e) {
                $output->writeln('<error>' . $e->getMessage() . '</error>');
                $failed = true;
                continue;
            }
        }

        $output->writeln('<comment>Total success: </comment>' . $counts['success'] . '<comment> Total failure: </comment>' . $counts['failure']);

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
