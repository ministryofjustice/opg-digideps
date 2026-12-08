<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Account\Role;

enum DeputyRole: string
{
    public const string ROLE_LAY_DEPUTY = 'ROLE_LAY_DEPUTY';
    public const string ROLE_PA_NAMED = 'ROLE_PA_NAMED';
    public const string ROLE_PROF_NAMED = 'ROLE_PROF_NAMED';

    case LayDeputy = self::ROLE_LAY_DEPUTY;
    case NamedPro = self::ROLE_PROF_NAMED;
    case NamedPa = self::ROLE_PA_NAMED;
}
