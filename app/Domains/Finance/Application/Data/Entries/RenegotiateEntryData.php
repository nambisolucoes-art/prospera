<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Entries;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Novo acordo sobre o saldo das parcelas escolhidas de um título. Os valores calculados pela tela nunca são lidos. */
final readonly class RenegotiateEntryData
{
    /**
     * @param  list<int>  $installmentIds  Parcelas a renegociar
     * @param  array{percent:bool,value:Money}  $correction  Valor em reais ou percentual com duas casas
     * @param  array{percent:bool,value:Money}  $discount
     * @param  array<string,mixed>  $values  Ficha do novo título, já validada
     */
    private function __construct(
        public int $version,
        public array $installmentIds,
        public string $submissionKey,
        public CarbonImmutable $on,
        public string $reason,
        public array $correction,
        public array $discount,
        public Money $interest,
        public Money $fine,
        public array $values,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $entry = EntryInput::rules();
        $money = ['nullable', 'string', EntryInput::MONEY];
        $values = Validator::make($input, [
            ...array_intersect_key($entry, array_flip(['competence', 'description', 'document_number', 'notes'])),
            ...array_filter($entry, static fn (string $key): bool => str_starts_with($key, 'items') || str_starts_with($key, 'installments'), ARRAY_FILTER_USE_KEY),
            'items' => ['nullable', 'array', 'max:100'],
            'installment_ids' => ['required', 'array', 'list', 'max:1000'],
            'installment_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'renegotiated_on' => ['required', 'date_format:Y-m-d'],
            'correction_mode' => ['nullable', 'in:amount,percent'],
            'correction' => $money,
            'discount_mode' => ['nullable', 'in:amount,percent'],
            'discount' => $money,
            'interest' => $money,
            'fine' => $money,
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'confirmed' => ['accepted'],
            'version' => ['required', 'integer', 'min:1'],
            'submission_key' => ['required', 'string', 'max:64'],
        ], [
            ...EntryInput::messages(),
            'installment_ids' => 'Selecione as parcelas que deseja renegociar.',
            'renegotiated_on' => 'Informe a data da renegociação.',
            'correction' => 'Informe uma correção válida.',
            'discount' => 'Informe um desconto válido.',
            'interest' => 'Informe um valor válido.',
            'fine' => 'Informe um valor válido.',
            'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
            'confirmed' => 'Confirme que o saldo atual será encerrado.',
            'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        $adjustment = static fn (string $key): array => [
            'percent' => ($values[$key.'_mode'] ?? 'amount') === 'percent', 'value' => Money::of($values[$key] ?? '0'),
        ];
        $errors = [];
        foreach (['correction' => 99999, 'discount' => 10000] as $key => $limit) {
            $part = $adjustment($key);
            if ($part['percent'] && $part['value']->cents > $limit) {
                $errors[$key] = $key === 'discount' ? 'O desconto não pode passar de 100%.' : 'Use até 999,99%.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return new self(
            (int) $values['version'],
            array_values(array_map(intval(...), $values['installment_ids'])),
            $values['submission_key'],
            CarbonImmutable::parse($values['renegotiated_on']),
            $values['reason'],
            $adjustment('correction'),
            $adjustment('discount'),
            Money::of($values['interest'] ?? '0'),
            Money::of($values['fine'] ?? '0'),
            [...$values, 'items' => $values['items'] ?? []],
        );
    }

    /** @return array{correction:Money,interest:Money,fine:Money,discount:Money} O percentual incide sobre o saldo transportado */
    public function adjustments(Money $carried): array
    {
        $amount = static fn (array $part): Money => $part['percent'] ? $carried->percentage($part['value']->cents) : $part['value'];

        return [
            'correction' => $amount($this->correction), 'interest' => $this->interest, 'fine' => $this->fine,
            'discount' => $amount($this->discount),
        ];
    }

    public function entry(int $counterpartyId): EntryInput
    {
        return EntryInput::from([...$this->values, 'counterparty_id' => $counterpartyId, 'issued_on' => $this->on->toDateString()]);
    }
}
