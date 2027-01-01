<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries;

use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Organization\Domain\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A empresa vem sempre da marca de principal, lida no servidor. Sem ela, o financeiro não grava nada. */
final readonly class FindFinanceContextQuery
{
    public const PENDING = 'Defina a empresa principal em Empresas para usar o financeiro.';

    public function execute(int $accountId): ?FinanceContext
    {
        $company = Company::query()->where('account_id', $accountId)->where('is_primary', true)->first();
        if ($company === null) {
            return null;
        }

        $timezone = DB::table('establishments')->where('company_id', $company->id)->where('is_primary', true)
            ->value('timezone') ?? 'America/Sao_Paulo';

        return new FinanceContext(
            $accountId,
            $company->id,
            $company->name,
            $company->taxDocument()?->formatted(),
            CarbonImmutable::parse(CarbonImmutable::now($timezone)->toDateString()),
            $timezone,
        );
    }

    public function require(int $accountId): FinanceContext
    {
        return $this->execute($accountId) ?? throw ValidationException::withMessages(['_form' => self::PENDING]);
    }
}
