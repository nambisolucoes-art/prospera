<?php

declare(strict_types=1);

namespace App\Domains\Organization\Application\Actions\Companies;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Organization\Application\Data\Companies\CreateCompanyData;
use App\Domains\Organization\Application\Queries\Codes\AvailableCompanyCodeQuery;
use App\Domains\Organization\Application\Queries\Codes\AvailableEstablishmentCodeQuery;
use App\Domains\Organization\Domain\Contracts\PrimaryCompanyUsage;
use App\Domains\Organization\Domain\DTOs\Companies\CreateCompanyDTO;
use App\Domains\Organization\Domain\DTOs\Establishments\CreateEstablishmentDTO;
use App\Domains\Organization\Domain\Models\Company;
use App\Domains\Organization\Domain\Models\Establishment;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Cria a empresa e a unidade principal na mesma transação (seção 6.5). Qualquer falha reverte as duas.
 */
final readonly class CreateCompanyAction
{
    /** @param iterable<PrimaryCompanyUsage> $primaryUsages */
    public function __construct(
        private AvailableCompanyCodeQuery $availableCompanyCode,
        private AvailableEstablishmentCodeQuery $availableEstablishmentCode,
        #[Tag('primary-company.usage')] private iterable $primaryUsages,
    ) {}

    /** @throws ValidationException */
    public function execute(CreateCompanyData $data, int $accountId): Company
    {
        return AuditLog::transaction(function () use ($data, $accountId): Company {
            // Serializa os cadastros da conta: códigos sugeridos e unicidade fiscal.
            Client::whereKey($accountId)
                ->lockForUpdate()
                ->firstOrFail();

            $companyDTO = new CreateCompanyDTO(
                name: $data->name,
                tradeName: $data->tradeName,
                personType: $data->personType,
                taxRoot: $data->taxRoot,
                individualDocument: $data->individualDocument,
                taxRegime: $data->taxRegime,
                mainCnae: $data->mainCnae,
                active: true,
            );

            $companyCode = $data->code
                ?? $this->availableCompanyCode->execute($accountId, $data->tradeName ?? $data->name);

            $company = Company::register($companyDTO, $accountId, $companyCode);
            if ($company->isOnlyActiveInAccount()) {
                $company->markAsPrimary();
            }

            try {
                $company->saveOrFail();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'document' => 'Já existe uma empresa com este código ou documento nesta conta.',
                ]);
            }

            $primary = $data->primary;

            $establishmentDTO = new CreateEstablishmentDTO(
                name: $primary->name,
                tradeName: $primary->tradeName,
                taxDocument: $primary->taxDocument,
                stateRegistration: $primary->stateRegistration,
                municipalRegistration: $primary->municipalRegistration,
                isHeadquarters: $primary->isHeadquarters,
                active: true,
                address: $primary->address,
                contacts: $primary->contacts,
            );

            $primaryCode = $this->availableEstablishmentCode->execute(
                $accountId,
                $companyCode.' '.($primary->address['city'] ?? ''),
            );

            $establishment = Establishment::register($establishmentDTO, $company, $primaryCode, primary: true);

            try {
                $establishment->saveOrFail();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'document' => 'Já existe um estabelecimento com este CNPJ nesta conta.',
                ]);
            }

            if ($company->is_primary) {
                foreach ($this->primaryUsages as $usage) {
                    $usage->primaryChanged(null, $company);
                }
            }

            return $company;
        });
    }
}
