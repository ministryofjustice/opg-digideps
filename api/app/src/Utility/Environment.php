<?php

declare(strict_types=1);

namespace OPG\Digideps\Backend\Utility;

final readonly class Environment
{
    public function __construct(
        public bool $isProduction,
        public string $validationKeyPepper,
        public string $publicUrl,
        public string $adminUrl,
        public string $layDeputySupportEmail,
        public string $paSupportEmail,
        public string $profSupportEmail,
        public string $generalSupportEmail,
        public string $helpline,
    ) {
    }

    public static function fromEnv(string $workspace, string $validationKeyPepper): Environment
    {
        return new Environment(
            $workspace === 'production',
            $validationKeyPepper,
            '',
            '',
            '',
            '',
            '',
            '',
            '',
        );
    }
}
