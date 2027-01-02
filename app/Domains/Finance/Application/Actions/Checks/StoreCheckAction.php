<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Finance\Domain\DTOs\CheckDTO;
use App\Domains\Finance\Domain\Enums\CheckKind;
use App\Domains\Finance\Domain\Enums\CheckOccurrence;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Confere e grava os dados do cheque. Interna ao cadastro, à edição e à baixa com cheque novo: quem chama autoriza. */
final readonly class StoreCheckAction
{
    private const DUPLICATE = 'Este cheque já está cadastrado.';

    public function __construct(private RecordCheckOccurrenceAction $record) {}

    /** @param string $prefix Caminho dos campos de erro, com ponto no fim */
    public function execute(FinanceContext $context, CheckDTO $data, ?FinancialCheck $check = null, string $prefix = ''): FinancialCheck
    {
        $prepared = $this->prepare($context, $data, $check, $prefix);
        try {
            return DB::transaction(function () use ($prepared, $check): FinancialCheck {
                if ($check === null) {
                    $this->record->execute($prepared, CheckOccurrence::Registered, null, $prepared->registered_on);
                } else {
                    $prepared->saveOrFail();
                }

                return $prepared;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([$prefix.'number' => self::DUPLICATE]);
        }
    }

    /** Todas as recusas, sem gravar: a baixa confere o cheque novo antes de lançar. */
    public function prepare(FinanceContext $context, CheckDTO $data, ?FinancialCheck $check = null, string $prefix = ''): FinancialCheck
    {
        $errors = $this->references($context, $data, $check);
        $prepared = $check;
        try {
            if ($prepared === null) {
                $prepared = FinancialCheck::register($data, $context->accountId, $context->companyId, $context->today);
            } else {
                $prepared->revise($data, $context->today);
            }
            $taken = FinancialCheck::query()->where('company_id', $context->companyId)
                ->where('identity_key', $prepared->identity_key)->whereKeyNot($prepared->id ?? 0)->exists();
            if ($taken) {
                $errors['number'] = self::DUPLICATE;
            }
        } catch (ValidationException $exception) {
            $errors += array_map(static fn (array $messages): string => (string) $messages[0], $exception->errors());
        }
        if ($errors !== [] || $prepared === null) {
            $fields = array_map(static fn (string $field): string => $field === '_form' ? $field : $prefix.$field, array_keys($errors));
            throw ValidationException::withMessages(array_combine($fields, $errors));
        }

        return $prepared;
    }

    /** @return array<string,string> */
    private function references(FinanceContext $context, CheckDTO $data, ?FinancialCheck $check): array
    {
        $errors = [];
        $third = $data->kind === CheckKind::ThirdParty;
        $account = DB::table('financial_accounts as account')
            ->join('financial_account_types as type', 'type.id', '=', 'account.type_id')
            ->where('account.company_id', $context->companyId)->where('account.system_managed', false)
            ->where('type.nature', ($third ? FinancialAccountNature::Cash : FinancialAccountNature::Institution)->value)
            ->where('account.id', $data->financialAccountId)->first(['account.active']);
        if ($account === null || (! $account->active && $check?->financial_account_id !== $data->financialAccountId)) {
            $errors['financial_account_id'] = $third ? 'Selecione um caixa ativo.' : 'Selecione uma conta bancária ativa.';
        }
        if ($third) {
            $bank = DB::table('banks')->where('id', $data->bankId)
                ->where(fn ($query) => $query->whereNull('account_id')->orWhere('account_id', $context->accountId))->first(['active']);
            if ($bank === null || (! $bank->active && $check?->bank_id !== $data->bankId)) {
                $errors['bank_id'] = 'Selecione um banco ativo.';
            }
        }

        return $errors;
    }
}
