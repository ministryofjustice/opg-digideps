<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Ingest\Utility;

interface FileSystemInterface
{
    /**
     * @template T
     * @param callable(string): T $do
     * @return T
     */
    public function withFileDo(string $key, callable $do): mixed;
}
