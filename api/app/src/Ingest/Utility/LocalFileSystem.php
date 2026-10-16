<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Utility;

final readonly class LocalFileSystem implements FileSystemInterface
{
    public function __construct(private string $root = '/tmp')
    {
    }

    /**
     * @template T
     * @param callable(string): T $do
     * @return T
     */
    public function withFileDo(string $key, callable $do): mixed
    {
        $uri = $this->copyToTmp($key);
        $result = $do($uri);
        unlink($uri);
        return $result;
    }

    private function copyToTmp(string $key): string
    {
        $path = realpath($key) ?: throw new \Exception("Path could not be normalised not found: {$key}");
        if (!is_file($path)) {
            throw new \Exception("File not found: {$path}");
        }
        $file = pathinfo($path, PATHINFO_FILENAME);
        $localPath = "{$this->root}/{$file}.csv";
        if (file_exists($localPath)) {
            unlink($localPath);
        }
        if (!copy($path, $localPath)) {
            throw new \Exception("Error while copying file from {$path} to {$localPath}");
        }
        return $localPath;
    }
}
