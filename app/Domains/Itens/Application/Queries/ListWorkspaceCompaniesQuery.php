<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Queries;

use App\Domains\Acessos\Application\Context\OrganizationContext;
use App\Domains\Acessos\Domain\ValueObjects\AuthorizedNodes;
use App\Domains\Organizacao\Domain\ValueObjects\NavigableCompany;
use App\Models\User;

final readonly class ListWorkspaceCompaniesQuery
{
    /** @return array<int,NavigableCompany> */
    public function execute(OrganizationContext $context, User $user, AuthorizedNodes $nodes): array
    {
        if ($context->mode() === 'company') {
            $company = $context->company();

            return $company !== null && ($nodes->tenant || in_array($company->id, $nodes->companies, true))
                ? [$company->id => $company]
                : [];
        }

        $selected = array_fill_keys($context->selectedCodes(), true);
        $companies = [];
        foreach ($context->navigable($user) as $establishment) {
            $company = $establishment->company;
            if (isset($selected[$establishment->code])
                && ($nodes->tenant || in_array($company->id, $nodes->companies, true))) {
                $companies[$company->id] = $company;
            }
        }

        return $companies;
    }
}
