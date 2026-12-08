<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Account\Role;

enum ProRole: string
{
    public const string ROLE_PROF_ADMIN = 'ROLE_PROF_ADMIN';
    public const string ROLE_PROF_TEAM_MEMBER = 'ROLE_PROF_TEAM_MEMBER';

    case Admin = self::ROLE_PROF_ADMIN;
    case Member = self::ROLE_PROF_TEAM_MEMBER;
}
