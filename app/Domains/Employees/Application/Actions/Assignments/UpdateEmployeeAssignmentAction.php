<?php

declare(strict_types=1);

namespace App\Domains\Employees\Application\Actions\Assignments;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Employees\Application\Data\Assignments\UpdateEmployeeAssignmentData;
use App\Domains\Employees\Domain\DTOs\Assignments\UpdateEmployeeAssignmentDTO;
use App\Domains\Employees\Domain\Models\Employee;
use App\Domains\Employees\Domain\Models\EmployeeAssignment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Corrige uma lotação (função, departamento e datas), sem criar período novo. É a regra do mesmo dia: trocar a função
 * de um período que começa hoje é correção auditada, e não uma lotação nova.
 */
final readonly class UpdateEmployeeAssignmentAction
{
    public function __construct(private GuardEmployeeAssignmentPeriodAction $guard) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(UpdateEmployeeAssignmentData $data, EmployeeAssignment $assignment): EmployeeAssignment
    {
        return AuditLog::transaction(function () use ($data, $assignment): EmployeeAssignment {
            Employee::where('account_id', $assignment->account_id)
                ->where('company_id', $assignment->company_id)
                ->lockForUpdate()
                ->findOrFail($assignment->employee_id);

            $locked = EmployeeAssignment::where('account_id', $assignment->account_id)
                ->where('company_id', $assignment->company_id)
                ->lockForUpdate()
                ->findOrFail($assignment->id);

            Gate::authorize('account.employees.assign', AccessNode::establishment(
                $locked->account_id,
                $locked->company_id,
                $locked->establishment_id,
            ));

            $this->guard->execute(
                $locked->employee_id,
                $locked->establishment_id,
                $data->startsOn,
                $data->endsOn,
                $locked->is_primary,
                $locked->id,
            );

            $assignmentDTO = new UpdateEmployeeAssignmentDTO(
                departmentId: $data->departmentId,
                jobTitleId: $data->jobTitleId,
                startsOn: $data->startsOn,
                endsOn: $data->endsOn,
                contactMode: $data->contacts->mode ?? $locked->contact_mode,
                workContacts: $data->contacts->contacts ?? [
                    'email' => $locked->work_contacts['email'] ?? null,
                    'phone' => $locked->work_contacts['phone'] ?? null,
                    'whatsapp' => $locked->work_contacts['whatsapp'] ?? null,
                ],
            );

            $locked->revise($assignmentDTO);

            if ($locked->isDirty()) {
                $locked->saveOrFail();
            }

            return $locked;
        });
    }
}
