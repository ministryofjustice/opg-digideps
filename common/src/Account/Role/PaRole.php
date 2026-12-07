<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Account\Role;

enum PaRole: string
{
    public const string ROLE_PA_ADMIN = 'ROLE_PA_ADMIN';
    public const string ROLE_PA_TEAM_MEMBER = 'ROLE_PA_TEAM_MEMBER';

    case Admin = self::ROLE_PA_ADMIN;
    case Member = self::ROLE_PA_TEAM_MEMBER;
}
