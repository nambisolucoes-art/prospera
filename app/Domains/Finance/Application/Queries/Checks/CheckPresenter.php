<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Domain\Enums\CheckKind;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\Gate;

/** Linha do cheque como a tela recebe, com as ações que a situação e a permissão aceitam. */
final readonly class CheckPresenter
{
    /** @return list<string> Ações que este usuário pode executar, e de que lado pode estornar baixa */
    public function allowed(FinanceContext $context): array
    {
        $node = AccessNode::tenant($context->accountId);

        return array_keys(array_filter([
            'reverse_receipt' => Gate::allows('account.receivables.reverse', $node),
            'reverse_payment' => Gate::allows('account.payables.reverse', $node),
            'deposit' => Gate::allows('account.checks.deposit', $node),
            'clear' => Gate::allows('account.checks.clear', $node),
            'transfer' => Gate::allows('account.checks.transfer', $node),
            'return' => Gate::allows('account.checks.return', $node),
            'lose' => Gate::allows('account.checks.lose', $node),
            'reverse' => Gate::allows('account.checks.reverse', $node),
            'update' => Gate::allows('account.checks.update', $node),
            'delete' => Gate::allows('account.checks.delete', $node),
        ]));
    }

    /**
     * @param  list<string>  $allowed
     * @return array<string,mixed>
     */
    public function row(\stdClass $row, array $allowed): array
    {
        $kind = CheckKind::from($row->kind);
        $status = CheckStatus::from($row->status);
        $own = $kind === CheckKind::Own;
        $digit = static fn (?string $number, ?string $check): ?string => blank($number) ? null : $number.(blank($check) ? '' : '-'.$check);

        return [
            'id' => (int) $row->id, 'version' => (int) $row->version,
            'kind' => $kind->value, 'kind_label' => $kind->label(),
            'status' => $status->value, 'status_label' => $status->label(), 'status_on' => self::day($row->status_on),
            'registered_on' => self::day($row->registered_on), 'good_on' => self::day($row->good_on),
            'number' => $row->number, 'bank' => $row->bank_name === null ? null : trim($row->bank_code.' '.$row->bank_name),
            'bank_id' => $row->used_bank_id === null ? null : (int) $row->used_bank_id,
            'branch' => $own ? $digit($row->own_branch, $row->own_branch_digit) : $row->branch,
            'account_number' => $own ? $digit($row->own_number, $row->own_number_digit) : $row->account_number,
            'holder' => $row->holder, 'amount' => Money::of($row->amount)->decimal(),
            'financial_account_id' => (int) $row->financial_account_id, 'account_name' => $row->account_name,
            'counterparty' => $row->counterparty,
            'entry' => $row->installment_id === null ? null : [
                'direction' => $row->entry_direction, 'installment_id' => (int) $row->installment_id, 'number' => (int) $row->entry_number,
            ],
            'actions' => array_values(array_intersect(self::accepted($kind, $status, (int) $row->occurrences, $allowed), $allowed)),
        ];
    }

    public static function day(mixed $value): string
    {
        return substr((string) $value, 0, 10);
    }

    /**
     * O que a situação aceita (plano 008, 1.3). Sem poder estornar a baixa, some o que a desfaria.
     *
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private static function accepted(CheckKind $kind, CheckStatus $status, int $occurrences, array $allowed): array
    {
        $own = $kind === CheckKind::Own;
        $undo = in_array($own || $status === CheckStatus::Endorsed ? 'reverse_payment' : 'reverse_receipt', $allowed, true);

        return match ($status) {
            CheckStatus::Registered => [
                ...($own ? [] : ['transfer']), 'return', 'lose', 'update', ...($occurrences > 1 ? [] : ['delete']),
            ],
            CheckStatus::InHand => ['deposit', 'transfer', ...($undo ? ['return', 'lose'] : [])],
            CheckStatus::Issued => ['clear', ...($undo ? ['return', 'lose'] : [])],
            CheckStatus::Deposited => ['clear', 'return', 'reverse'],
            CheckStatus::Cleared => [...($own && ! $undo ? [] : ['return']), 'reverse'],
            CheckStatus::Endorsed => $undo ? ['return'] : [],
            CheckStatus::Returned, CheckStatus::Lost => ['reverse'],
        };
    }
}
