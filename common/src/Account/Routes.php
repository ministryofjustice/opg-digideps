<?php

declare(strict_types=1);

namespace OPG\Digideps\Common\Account;

enum Routes: string
{
    case Request = '/account/request';
    case Reset = '/account/reset';
    case Activate = '/account/activate/{key}/{token}';
    case Password = '/account/password/{key}/{token}';
    case Accept = '/account/accept';
}
