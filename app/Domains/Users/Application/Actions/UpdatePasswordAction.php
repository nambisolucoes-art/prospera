<?php

declare(strict_types=1);

namespace App\Domains\Users\Application\Actions;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Users\Application\Data\PasswordData;
use App\Models\User;

final readonly class UpdatePasswordAction
{
    public function __construct(private EndOtherIdentitySessionsAction $sessions) {}

    public function execute(#[\SensitiveParameter] PasswordData $data, User $user): void
    {
        AuditLog::transaction(function () use ($user, $data): void {
            $user->forceFill(['password' => $data->password, 'password_setup_pending' => false]);
            $this->sessions->execute($user, request()->hasSession() ? request()->session()->getId() : null);
        });
    }
}
