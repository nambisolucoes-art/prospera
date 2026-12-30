<?php

declare(strict_types=1);

namespace App\Domains\Employees\Application\Actions\Departments;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Employees\Application\Data\Departments\UpdateDepartmentData;
use App\Domains\Employees\Domain\DTOs\Departments\UpdateDepartmentDTO;
use App\Domains\Employees\Domain\Models\Department;
use App\Domains\Organization\Domain\Models\Company;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Altera o nome e a situação de um departamento da própria empresa.
 *
 * Ativar e inativar têm permissão própria, conferida só quando a situação muda.
 */
final readonly class UpdateDepartmentAction
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(UpdateDepartmentData $data, Department $department): void
    {
        AuditLog::transaction(function () use ($data, $department): void {
            // Serializa as escritas da empresa, de modo que a unicidade do nome seja decidida uma de cada vez.
            Company::where('account_id', $department->account_id)
                ->whereKey($department->company_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedDepartment = Department::where('account_id', $department->account_id)
                ->where('company_id', $department->company_id)
                ->lockForUpdate()
                ->findOrFail($department->id);

            $node = AccessNode::company($lockedDepartment->account_id, $lockedDepartment->company_id);

            Gate::authorize('account.departments.update', $node);

            $departmentDTO = new UpdateDepartmentDTO(
                name: $data->name,
                active: $data->active ?? $lockedDepartment->active,
            );

            $lockedDepartment->revise($departmentDTO);

            if ($lockedDepartment->isDirty('active')) {
                if ($lockedDepartment->active) {
                    Gate::authorize('account.departments.activate', $node);
                } else {
                    Gate::authorize('account.departments.deactivate', $node);
                }
            }

            if (! $lockedDepartment->isDirty()) {
                return;
            }

            try {
                $lockedDepartment->saveOrFail();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['name' => 'Já existe um departamento com este nome nesta empresa.']);
            }
        });
    }
}
