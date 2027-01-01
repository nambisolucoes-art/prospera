<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Cards;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Domain\Enums\CardPendingNature;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Depósitos a gravar, da compensação ou da conciliação. A conta nunca vem daqui: é a da maquineta. `open`, `expected_fee` e `account` são o que a tela mostrava: se mudaram, a gravação é recusada.
 *
 * @phpstan-type Item array{receivable_id:int,account:?int,open:Money,expected_fee:Money,fee:Money,refund:Money,pending:Money,nature:?string,note:?string}
 * @phpstan-type Deposit array{effective_on:CarbonImmutable,reference:?string,amount:Money,fee_confirmed:bool,
 *     fee_reason:?string,refunds:array<int,array{amount:Money,open:Money}>,items:list<Item>}
 */
final readonly class CreateCardClearingsData
{
    public const LIMIT = 500;

    /** @param list<Deposit> $deposits */
    private function __construct(
        public array $deposits,
        public string $submissionKey,
        public bool $acknowledged,
        public ?int $replacesId,
        public ?string $replaceReason,
    ) {}

    /**
     * Compensação convencional: cada recebível entra inteiro, com a taxa prevista, sem ajuste nenhum.
     *
     * @param  list<list<array{id:int,open:Money,fee:Money,account:int}>>  $groups  Um depósito para cada maquineta
     */
    public static function whole(array $groups, CarbonImmutable $on, string $submissionKey, bool $acknowledged): self
    {
        return new self(array_map(static fn (array $rows): array => [
            'effective_on' => $on, 'reference' => null, 'fee_confirmed' => false, 'fee_reason' => null, 'refunds' => [],
            'amount' => Money::sum(array_column($rows, 'open'))->minus(Money::sum(array_column($rows, 'fee'))),
            'items' => array_map(static fn (array $row): array => [
                'receivable_id' => $row['id'], 'account' => $row['account'], 'open' => $row['open'], 'expected_fee' => $row['fee'], 'fee' => $row['fee'],
                'refund' => Money::zero(), 'pending' => Money::zero(), 'nature' => null, 'note' => null,
            ], $rows),
        ], $groups), $submissionKey, $acknowledged, null, null);
    }

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $money = ['required', 'string', EntryInput::MONEY];
        $deposit = 'deposits.*.';
        $item = $deposit.'items.*.';
        $values = Validator::make($input, [
            'deposits' => ['required', 'array', 'min:1', 'max:'.self::LIMIT],
            $deposit.'effective_on' => ['required', 'date_format:Y-m-d'],
            $deposit.'reference' => ['nullable', 'string', 'max:60'],
            $deposit.'amount' => $money,
            $deposit.'fee_confirmed' => ['sometimes', 'boolean'],
            $deposit.'fee_reason' => ['nullable', 'string', 'max:500'],
            $deposit.'refunds' => ['sometimes', 'array', 'max:100'],
            $deposit.'refunds.*.entry_id' => ['required', 'integer', 'min:1', 'distinct'],
            $deposit.'refunds.*.amount' => $money,
            $deposit.'refunds.*.open' => $money,
            $deposit.'items' => ['required', 'array', 'min:1', 'max:'.self::LIMIT],
            $item.'receivable_id' => ['required', 'integer', 'min:1', 'distinct'],
            // A correção fica na conta original, e por isso não a confere.
            $item.'account_id' => ['nullable', 'required_without:replaces_id', 'integer', 'min:1'],
            $item.'open' => $money,
            $item.'expected_fee' => $money,
            $item.'fee' => $money,
            $item.'refund' => $money,
            $item.'pending' => $money,
            $item.'nature' => ['nullable', 'in:'.implode(',', array_column(CardPendingNature::cases(), 'value'))],
            $item.'note' => ['nullable', 'string', 'max:500'],
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
            'replaces_id' => ['nullable', 'integer', 'min:1'],
            'replace_reason' => ['nullable', 'required_with:replaces_id', 'string', 'min:5', 'max:500'],
        ], [
            $deposit.'effective_on' => 'Informe a data do depósito.',
            $deposit.'reference' => 'Use até 60 caracteres.',
            $deposit.'amount' => 'Informe quanto caiu na conta.',
            $deposit.'fee_reason' => 'Use até 500 caracteres.',
            $deposit.'refunds.*.amount' => 'Informe um valor válido.',
            $deposit.'refunds.*.entry_id.distinct' => 'Esta devolução já está em outro depósito.',
            $item.'receivable_id.distinct' => 'Este recebível já está em outro depósito.',
            $item.'account_id' => 'Recarregue a página e tente de novo.',
            $item.'fee' => 'Informe um valor válido.', $item.'refund' => 'Informe um valor válido.',
            $item.'pending' => 'Informe um valor válido.', $item.'nature' => 'Escolha o motivo da diferença.',
            'replace_reason' => 'Explique o motivo, com ao menos 5 caracteres.',
            'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        if (array_sum(array_map(static fn (array $row): int => count($row['items']), $values['deposits'])) > self::LIMIT) {
            throw ValidationException::withMessages(['_form' => 'Compense até '.self::LIMIT.' recebíveis por vez.']);
        }

        return new self(
            array_values(array_map(static fn (array $row): array => [
                'effective_on' => CarbonImmutable::parse($row['effective_on']), 'reference' => $row['reference'] ?? null,
                'amount' => Money::of($row['amount']), 'fee_confirmed' => (bool) ($row['fee_confirmed'] ?? false),
                'fee_reason' => $row['fee_reason'] ?? null,
                'refunds' => array_map(static fn (array $refund): array => [
                    'amount' => Money::of($refund['amount']), 'open' => Money::of($refund['open']),
                ], array_column($row['refunds'] ?? [], null, 'entry_id')),
                'items' => array_values(array_map(static fn (array $part): array => [
                    'receivable_id' => (int) $part['receivable_id'],
                    'account' => isset($part['account_id']) ? (int) $part['account_id'] : null, 'open' => Money::of($part['open']),
                    'expected_fee' => Money::of($part['expected_fee']), 'fee' => Money::of($part['fee']),
                    'refund' => Money::of($part['refund']), 'pending' => Money::of($part['pending']),
                    'nature' => $part['nature'] ?? null, 'note' => $part['note'] ?? null,
                ], $row['items'])),
            ], $values['deposits'])),
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
            isset($values['replaces_id']) ? (int) $values['replaces_id'] : null,
            $values['replace_reason'] ?? null,
        );
    }
}
