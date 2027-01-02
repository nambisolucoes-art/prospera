<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Data\Checks\CheckInput;
use App\Domains\Finance\Application\Queries\Checks\CheckPositionQuery;
use App\Domains\Finance\Domain\Contracts\SettlementPaymentHandler;
use App\Domains\Finance\Domain\DTOs\CheckDTO;
use App\Domains\Finance\Domain\Enums\CheckAccount;
use App\Domains\Finance\Domain\Enums\CheckKind;
use App\Domains\Finance\Domain\Enums\CheckOccurrence;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Baixa em cheque: quita o título contra a conta de cheques, nunca contra o banco. Receber leva o cheque à carteira, pagar
 * com o próprio o emite, e pagar com o de terceiro o repassa ao fornecedor (plano 008, seção 1.3).
 */
final readonly class CheckPaymentHandler implements SettlementPaymentHandler
{
    public function __construct(
        private StoreCheckAction $store,
        private EnsureCheckAccountsAction $accounts,
        private RecordCheckOccurrenceAction $record,
        private CheckPositionQuery $position,
    ) {}

    public function supports(EntryDirection $direction, SettlementBehavior $behavior): bool
    {
        return $behavior === SettlementBehavior::Instrument;
    }

    public function account(
        FinanceContext $context,
        array $line,
        Money $amount,
        CarbonImmutable $on,
        string $field,
        EntryDirection $flow,
    ): int {
        $receiving = $flow === EntryDirection::Receivable;
        if (is_array($line['check']['new'] ?? null)) {
            Gate::authorize('account.checks.create', AccessNode::tenant($context->accountId));
            $data = self::dto($line, $amount);
            if (($data->kind === CheckKind::ThirdParty) !== $receiving) {
                throw ValidationException::withMessages([$field.'.check.new.kind' => $receiving
                    ? 'No recebimento, cadastre um cheque de terceiro.'
                    : 'No pagamento, cadastre um cheque próprio. O de terceiro precisa estar em carteira.']);
            }
            $this->store->prepare($context, $data, prefix: $field.'.check.new.');

            return $this->accounts->execute($context)[($receiving ? CheckAccount::Portfolio : CheckAccount::Issued)->value];
        }

        $id = (int) ($line['check']['id'] ?? 0);
        if ($id === 0) {
            throw ValidationException::withMessages([$field.'.check' => 'Selecione ou cadastre o cheque.']);
        }
        $check = FinancialCheck::query()->where('company_id', $context->companyId)->lockForUpdate()->findOrFail($id);
        $own = $check->kind === CheckKind::Own;
        $usable = $receiving ? ! $own && $check->status === CheckStatus::Registered
            : $check->status === ($own ? CheckStatus::Registered : CheckStatus::InHand);
        if (! $usable) {
            throw ValidationException::withMessages([$field.'.check' => match (true) {
                $receiving && $own => 'Cheque próprio só paga contas da empresa.',
                ! $receiving && ! $own && $check->status === CheckStatus::Registered => 'Este cheque ainda não foi recebido em um título.',
                default => 'O '.$check->title().' está '.mb_strtolower($check->status->label()).' e não pode ser usado.',
            }]);
        }
        if ($check->money()->cents !== $amount->cents) {
            throw ValidationException::withMessages([
                $field.'.amount' => 'O valor precisa ser o do cheque, de '.$check->money()->formatted().'.',
            ]);
        }
        $check->ensureDate($on, $context->today, 'settlement.effective_on', settling: true);

        return $this->accounts->execute($context)[($own ? CheckAccount::Issued : CheckAccount::Portfolio)->value];
    }

    public function registered(FinanceContext $context, int $paymentId, array $line, Money $amount, CarbonImmutable $on): void
    {
        $settlement = DB::table('financial_settlement_payments as payment')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->where('payment.id', $paymentId)->firstOrFail(['settlement.operation_id', 'settlement.direction']);
        $receiving = $settlement->direction === EntryDirection::Receivable->value;
        $check = is_array($line['check']['new'] ?? null)
            ? $this->store->execute($context, self::dto($line, $amount), prefix: $line['field'].'.check.new.')
            : FinancialCheck::query()->where('company_id', $context->companyId)->findOrFail((int) $line['check']['id']);

        $from = $check->status;
        $check->setAttribute($receiving ? 'receipt_payment_id' : 'issue_payment_id', $paymentId);
        [$status, $occurrence] = match (true) {
            $receiving => [CheckStatus::InHand, CheckOccurrence::Received],
            $check->kind === CheckKind::Own => [CheckStatus::Issued, CheckOccurrence::Issued],
            default => [CheckStatus::Endorsed, CheckOccurrence::Endorsed],
        };
        $check->moveTo($status, $on);
        $this->record->execute($check, $occurrence, $from, $on, (int) $settlement->operation_id, reference: $line['reference'] ?? null);
        $this->position->ensure([(int) $settlement->operation_id]);
    }

    /** A correção estorna a baixa antes de refazê-la: vale a mesma regra do estorno, conferida em `ensureReversible`. */
    public function ensureCorrectable(int $paymentId): void {}

    public function ensureReversible(int $paymentId): void
    {
        $check = self::held($paymentId);
        $check?->ensureSettlementReversible(
            $check->receipt_payment_id === $paymentId ? EntryDirection::Receivable : EntryDirection::Payable,
        );
    }

    public function reversed(FinanceContext $context, int $paymentId, int $operationId): void
    {
        $check = self::held($paymentId);
        if ($check === null) {
            return;
        }
        $from = $check->status;
        $status = $check->issue_payment_id === $paymentId && $check->kind === CheckKind::ThirdParty
            ? CheckStatus::InHand : CheckStatus::Registered;
        $check->setAttribute($check->issue_payment_id === $paymentId ? 'issue_payment_id' : 'receipt_payment_id', null);
        $check->moveTo($status, $status === CheckStatus::InHand ? $check->lastIn($status) : $context->today);
        $reason = FinancialOperation::query()->whereKey($operationId)->value('reason');
        $this->record->execute($check, CheckOccurrence::Reversed, $from, $context->today, $operationId, reason: $reason);
        $this->position->ensure([$operationId]);
    }

    private static function held(int $paymentId): ?FinancialCheck
    {
        return FinancialCheck::query()->where('receipt_payment_id', $paymentId)->orWhere('issue_payment_id', $paymentId)->first();
    }

    /** @param array<string,mixed> $line O valor do cheque novo é o da linha */
    private static function dto(array $line, Money $amount): CheckDTO
    {
        return CheckInput::dto([...$line['check']['new'], 'amount' => $amount->decimal()]);
    }
}
