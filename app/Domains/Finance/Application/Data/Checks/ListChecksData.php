<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Checks;

use App\Domains\Finance\Domain\Enums\CheckKind;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Filtros do Controle de cheques. Situação vazia é Todos. */
final readonly class ListChecksData
{
    public const DATES = ['good_on', 'registered_on', 'status_on'];

    public const SORTS = ['good_on', 'registered_on', 'status_on', 'amount'];

    private function __construct(
        public string $search,
        public ?CheckKind $kind,
        public ?CheckStatus $status,
        public ?int $bankId,
        public ?int $accountId,
        public string $dateBy,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public string $sort,
        /** @var 'asc'|'desc' */
        public string $direction,
        public int $perPage,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'search' => ['nullable', 'string', 'max:120'],
            'kind' => ['nullable', Rule::enum(CheckKind::class)],
            'status' => ['nullable', Rule::enum(CheckStatus::class)],
            'bank_id' => ['nullable', 'integer', 'min:1'],
            'account' => ['nullable', 'integer', 'min:1'],
            'date_by' => ['nullable', Rule::in(self::DATES)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'direction' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ])->validate();
        $date = static fn (string $key): ?CarbonImmutable => isset($values[$key]) ? CarbonImmutable::parse($values[$key]) : null;
        $id = static fn (string $key): ?int => isset($values[$key]) ? (int) $values[$key] : null;

        return new self(
            trim((string) ($values['search'] ?? '')),
            CheckKind::tryFrom((string) ($values['kind'] ?? '')),
            CheckStatus::tryFrom((string) ($values['status'] ?? '')),
            $id('bank_id'),
            $id('account'),
            $values['date_by'] ?? 'good_on',
            $date('from'),
            $date('to'),
            $values['sort'] ?? '',
            ($values['direction'] ?? '') === 'asc' ? 'asc' : 'desc',
            (int) ($values['per_page'] ?? 25),
        );
    }

    /** @return array<string,string> */
    public function filters(): array
    {
        return [
            'search' => $this->search, 'kind' => (string) $this->kind?->value, 'status' => (string) $this->status?->value,
            'bank_id' => (string) $this->bankId, 'account' => (string) $this->accountId, 'date_by' => $this->dateBy,
            'from' => (string) $this->from?->toDateString(), 'to' => (string) $this->to?->toDateString(), 'sort' => $this->sort,
            'direction' => $this->sort === '' ? '' : $this->direction,
        ];
    }
}
