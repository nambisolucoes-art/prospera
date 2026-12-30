<?php

declare(strict_types=1);

namespace App\Domains\Users\Domain\Enums;

enum UserRole: string
{
    case PlatformAdministrator = 'platform-admin';
    case AccountAdministrator = 'account-admin';
    case AccountMember = 'account-member';

    public function requiresAccount(): bool
    {
        return $this !== self::PlatformAdministrator;
    }
}
