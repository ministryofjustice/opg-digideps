<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Account\Role;

enum AdminRole: string
{
    public const string ROLE_ADMIN = 'ROLE_ADMIN';
    public const string ROLE_SUPER_ADMIN = 'ROLE_SUPER_ADMIN';
    public const string ROLE_ADMIN_MANAGER = 'ROLE_ADMIN_MANAGER';

    case CaseWorker = self::ROLE_ADMIN;
    case Manager = self::ROLE_ADMIN_MANAGER;
    case SuperAdmin = self::ROLE_SUPER_ADMIN;
}
