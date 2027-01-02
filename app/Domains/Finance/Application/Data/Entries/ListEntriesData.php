<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Entries;

use App\Domains\Finance\Domain\ValueObjects\Competence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class ListEntriesData
{
    /** Cada parcela está em exatamente uma, a mesma que a listagem mostra. */
    public const STATUSES = ['open', 'partial', 'settled', 'renegotiated', 'canceled'];

    /** O que já aconteceu com a parcela, em qualquer situação. */
    public const MARKS = ['generated', 'reversed'];

    /**
     * @param  list<string>  $statuses  Vazio traz todas
     * @param  list<string>  $marks
     */
    private function __construct(
        public string $search,
        public array $statuses,
        public array $marks,
        public string $dateType,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public ?int $competenceFrom,
        public ?int $competenceTo,
        public ?int $paymentMethodId,
        public ?int $planId,
        public ?int $centerId,
        public bool $bills,
        public int $perPage,
        public string $description,
        public ?int $counterpartyId,
        public string $counterpartyStatus,
        public ?int $tagId,
        public ?int $itemId,
        public ?int $sellerId,
        public ?int $paidMethodId,
        public ?int $accountId,
        public string $due,
        public string $valueType,
        public ?string $valueFrom,
        public ?string $valueTo,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', self::listOf([...self::STATUSES, 'all'])],
            'mark' => ['nullable', 'string', self::listOf(self::MARKS)],
            'date_type' => ['nullable', 'in:due,issued,settled,canceled,renegotiated'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'competence_from' => ['nullable', Competence::RULE],
            'competence_to' => ['nullable', Competence::RULE],
            'method' => ['nullable', 'integer', 'min:1'],
            'plan' => ['nullable', 'integer', 'min:1'],
            'center' => ['nullable', 'integer', 'min:1'],
            'bills' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:120'],
            'counterparty' => ['nullable', 'integer', 'min:1'],
            'counterparty_status' => ['nullable', 'in:active,inactive'],
            'tag' => ['nullable', 'integer', 'min:1'],
            'item' => ['nullable', 'integer', 'min:1'],
            'seller' => ['nullable', 'integer', 'min:1'],
            'paid_method' => ['nullable', 'integer', 'min:1'],
            'account' => ['nullable', 'integer', 'min:1'],
            'due' => ['nullable', 'in:overdue,upcoming'],
            'value_type' => ['nullable', 'in:amount,balance,paid'],
            'value_from' => ['nullable', 'regex:/\A\d{1,12}(\.\d{1,2})?\z/'],
            'value_to' => ['nullable', 'regex:/\A\d{1,12}(\.\d{1,2})?\z/'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ])->validate();
        $date = static fn (string $key): ?CarbonImmutable => isset($values[$key]) ? CarbonImmutable::parse($values[$key]) : null;
        $id = static fn (string $key): ?int => isset($values[$key]) ? (int) $values[$key] : null;

        return new self(
            trim((string) ($values['search'] ?? '')),
            self::chosen(self::STATUSES, $values['status'] ?? ''),
            self::chosen(self::MARKS, $values['mark'] ?? '', false),
            $values['date_type'] ?? 'due',
            $date('from'),
            $date('to'),
            isset($values['competence_from']) ? Competence::parse($values['competence_from']) : null,
            isset($values['competence_to']) ? Competence::parse($values['competence_to']) : null,
            $id('method'),
            $id('plan'),
            $id('center'),
            (bool) ($values['bills'] ?? false),
            (int) ($values['per_page'] ?? 25),
            trim((string) ($values['description'] ?? '')),
            $id('counterparty'),
            $values['counterparty_status'] ?? '',
            $id('tag'),
            $id('item'),
            $id('seller'),
            $id('paid_method'),
            $id('account'),
            $values['due'] ?? '',
            $values['value_type'] ?? 'amount',
            isset($values['value_from']) ? (string) $values['value_from'] : null,
            isset($values['value_to']) ? (string) $values['value_to'] : null,
        );
    }

    /** @param list<string> $options */
    private static function listOf(array $options): string
    {
        $option = '('.implode('|', $options).')';

        return 'regex:/\A'.$option.'(,'.$option.')*\z/';
    }

    /**
     * Marcar todas as situações é o mesmo que não filtrar.
     *
     * @param  list<string>  $options
     * @return list<string>
     */
    private static function chosen(array $options, string $value, bool $allMeansNone = true): array
    {
        $chosen = array_values(array_intersect($options, explode(',', $value)));

        return $allMeansNone && count($chosen) === count($options) ? [] : $chosen;
    }

    public function hasPeriod(): bool
    {
        return $this->from !== null || $this->to !== null;
    }

    /** Filtros que só existem na despesa ou na receita. Com um deles, as faturas de cartão saem da lista. */
    public function restrictsToInstallments(): bool
    {
        return $this->marks !== [] || $this->description !== '' || $this->counterpartyStatus !== '' || $this->valueFrom !== null || $this->valueTo !== null
            || array_filter([
                $this->competenceFrom, $this->competenceTo, $this->planId, $this->centerId, $this->paymentMethodId, $this->counterpartyId,
                $this->tagId, $this->itemId, $this->sellerId, $this->paidMethodId, $this->accountId,
            ], static fn (?int $value): bool => $value !== null) !== [];
    }

    /** @return array<string,string> */
    public function filters(): array
    {
        return [
            'search' => $this->search, 'status' => implode(',', $this->statuses), 'mark' => implode(',', $this->marks), 'date_type' => $this->dateType,
            'from' => (string) $this->from?->toDateString(), 'to' => (string) $this->to?->toDateString(),
            'competence_from' => $this->competenceFrom === null ? '' : Competence::text($this->competenceFrom),
            'competence_to' => $this->competenceTo === null ? '' : Competence::text($this->competenceTo),
            'method' => (string) $this->paymentMethodId, 'plan' => (string) $this->planId,
            'center' => (string) $this->centerId, 'bills' => $this->bills ? '1' : '',
            'description' => $this->description, 'counterparty' => (string) $this->counterpartyId,
            'counterparty_status' => $this->counterpartyStatus, 'tag' => (string) $this->tagId, 'item' => (string) $this->itemId,
            'seller' => (string) $this->sellerId, 'paid_method' => (string) $this->paidMethodId, 'account' => (string) $this->accountId,
            'due' => $this->due, 'value_type' => $this->valueType, 'value_from' => (string) $this->valueFrom, 'value_to' => (string) $this->valueTo,
        ];
    }
}
