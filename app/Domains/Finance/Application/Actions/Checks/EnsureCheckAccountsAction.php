<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Finance\Application\Queries\Checks\CheckAccountsQuery;
use App\Domains\Finance\Domain\DTOs\FinancialAccountDTO;
use App\Domains\Finance\Domain\DTOs\FinancialAccountTypeDTO;
use App\Domains\Finance\Domain\Enums\CheckAccount;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Finance\Domain\Models\FinancialAccountType;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\NormalizedName;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Garante as contas do sistema dos cheques no primeiro uso. Interna: roda antes das travas da baixa. Duas gravações ao
 * mesmo tempo não criam contas repetidas: a segunda espera o índice único, desfaz só a própria tentativa e lê de novo.
 */
final readonly class EnsureCheckAccountsAction
{
    public function __construct(private CheckAccountsQuery $accounts) {}

    /** @return array<string,int> Chave técnica => conta financeira */
    public function execute(FinanceContext $context): array
    {
        $found = $this->accounts->execute($context);
        foreach (CheckAccount::cases() as $account) {
            if (isset($found[$account->value])) {
                continue;
            }
            $type = $this->type($context->accountId, $account->nature());
            try {
                DB::transaction(function () use ($context, $account, $type): void {
                    $taken = FinancialAccount::query()->where('company_id', $context->companyId)
                        ->where('normalized_name', NormalizedName::key($account->label()))->exists();
                    FinancialAccount::register(
                        new FinancialAccountDTO(
                            $account->label().($taken ? ' (sistema)' : ''), $type->id, null, null, null, null, null, null, true,
                        ),
                        $type,
                        null,
                        $context->companyId,
                        $account->value,
                        systemManaged: true,
                    )->saveOrFail();
                });
            } catch (UniqueConstraintViolationException) {
                // Outra gravação acabou de criar.
            }
        }

        return $this->accounts->execute($context);
    }

    private function type(int $accountId, FinancialAccountNature $nature): FinancialAccountType
    {
        $find = static fn (): ?FinancialAccountType => FinancialAccountType::query()->where('account_id', $accountId)
            ->where('technical_key', $nature->value)->first();
        $type = $find();
        if ($type !== null) {
            return $type;
        }
        try {
            return DB::transaction(function () use ($accountId, $nature): FinancialAccountType {
                $taken = FinancialAccountType::query()->where('account_id', $accountId)
                    ->where('normalized_name', NormalizedName::key($nature->label()))->exists();
                $type = FinancialAccountType::register(
                    new FinancialAccountTypeDTO($nature->label().($taken ? ' (sistema)' : ''), $nature, false, false),
                    $accountId,
                    $nature->value,
                );
                $type->saveOrFail();

                return $type;
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $find() ?? throw $exception;
        }
    }
}
