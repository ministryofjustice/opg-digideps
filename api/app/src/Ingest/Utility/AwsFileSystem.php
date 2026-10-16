<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Utility;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3ClientInterface;
use OPG\Digideps\Backend\Service\File\Storage\S3Storage;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

final readonly class AwsFileSystem implements FileSystemInterface
{
    public function __construct(
        private ParameterBagInterface $parameters,
        private LoggerInterface $logger,
        private S3ClientInterface $s3
    ) {
    }

    /**
     * @template T
     * @param callable(string): T $do
     * @return T
     */
    public function withFileDo(string $key, callable $do): mixed
    {
        $uri = $this->copyFromAWS($key);
        $result = $do($uri);
        unlink($uri);
        return $result;
    }

    private function copyFromAWS(string $awsPath): string
    {
        $bucket = $this->parameters->get('s3_sirius_bucket');
        if (!is_string($bucket)) {
            throw new \Exception('AWS bucket not configured or configured in an unexpected way.');
        }
        $localPath = "/tmp/{$awsPath}";
        if (file_exists($localPath)) {
            unlink($localPath);
        }
        try {
            $this->s3->getObject([
                'Bucket' => $bucket,
                'Key' => $awsPath,
                'SaveAs' => $localPath,
            ]);
        } catch (S3Exception $e) {
            if (in_array($e->getAwsErrorCode(), S3Storage::MISSING_FILE_AWS_ERROR_CODES)) {
                $this->logger->error("File {$awsPath} not found in bucket {$bucket}");
            } else {
                $this->logger->error("Error getting file {$awsPath} from bucket {$bucket}: {$e->getMessage()}");
            }
            throw $e;
        }

        return $localPath;
    }
}
