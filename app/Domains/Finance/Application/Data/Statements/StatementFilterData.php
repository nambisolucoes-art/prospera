<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Statements;

use Carbon\CarbonImmutable;

/** Filtros do extrato. Data ausente ou inválida volta ao mês corrente. */
final readonly class StatementFilterData
{
    private function __construct(
        public ?int $financialAccountId,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public bool $showReversals,
        public bool $onlyTransfers,
        public int $perPage,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input, CarbonImmutable $today): self
    {
        $from = self::date($input['from'] ?? null) ?? $today->startOfMonth();
        $to = self::date($input['to'] ?? null) ?? $today;
        $account = $input['account'] ?? null;
        $perPage = is_scalar($input['per_page'] ?? null) ? (int) $input['per_page'] : 50;

        return new self(
            is_numeric($account) ? (int) $account : null,
            $from->min($to),
            $to->max($from),
            ($input['reversals'] ?? '0') === '1',
            ($input['transfers'] ?? '0') === '1',
            in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 50,
        );
    }

    public static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) !== 1
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return CarbonImmutable::parse($value);
    }

    /** @return array<string,string> */
    public function filters(): array
    {
        return [
            'account' => (string) ($this->financialAccountId ?? ''), 'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(), 'reversals' => $this->showReversals ? '1' : '0',
            'transfers' => $this->onlyTransfers ? '1' : '0',
        ];
    }
}
