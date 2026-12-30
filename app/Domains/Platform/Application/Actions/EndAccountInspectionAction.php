<?php

declare(strict_types=1);

namespace App\Domains\Platform\Application\Actions;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Platform\Application\Queries\Inspections\ShowInspectionAdministratorQuery;
use App\Domains\Platform\Domain\Models\Client;
use App\Domains\Platform\Infrastructure\Session\AccountInspectionSession;
use App\Models\User;
use App\Support\Exceptions\OperationNotAllowed;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

final readonly class EndAccountInspectionAction
{
    public function __construct(private ShowInspectionAdministratorQuery $showInspectionAdministrator) {}

    public function execute(User $inspectedUser, Session $session): bool
    {
        $inspection = AccountInspectionSession::current($session);
        if (! ($inspection !== null && $inspection->userId === $inspectedUser->id)) {
            throw new OperationNotAllowed;
        }

        $accountName = Client::whereKey($inspection->accountId)->value('name');

        AuditLog::record(
            'account',
            $inspection->accountId,
            $inspection->accountId,
            'inspection-ended',
            $accountName ?? 'Conta #'.$inspection->accountId,
            ['ending' => ['label' => 'Encerramento', 'before' => null, 'after' => 'Solicitado pelo administrador']],
        );

        $administrator = $this->showInspectionAdministrator->execute($inspection->administratorId);

        $session->invalidate();
        $session->regenerateToken();

        Log::notice('Inspeção de conta encerrada.', AccountInspectionSession::context($inspection));

        if ($administrator === null) {
            Auth::guard('web')->logoutCurrentDevice();

            return false;
        }

        Auth::guard('web')->login($administrator);

        return true;
    }
}
