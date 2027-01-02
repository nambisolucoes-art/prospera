<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CorporateCards;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class ListCardChargesData
{
    public const STATUSES = ['', 'open', 'billed', 'credit', 'cancelled', 'all'];

    private function __construct(
        public string $search,
        public string $status,
        public string $due,
        public string $dateType,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public ?int $cardId,
        public ?string $reference,
        public int $perPage,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:'.implode(',', array_filter(self::STATUSES))],
            'due' => ['nullable', 'in:overdue,upcoming'],
            'date_type' => ['nullable', 'in:due,closing,purchase'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'card' => ['nullable', 'integer', 'min:1'],
            'reference' => ['nullable', 'date_format:Y-m'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ])->validate();
        $date = static fn (string $key): ?CarbonImmutable => isset($values[$key]) ? CarbonImmutable::parse($values[$key]) : null;
        $id = static fn (string $key): ?int => isset($values[$key]) ? (int) $values[$key] : null;

        return new self(
            trim((string) ($values['search'] ?? '')),
            ($values['status'] ?? '') === 'all' ? '' : $values['status'] ?? '',
            $values['due'] ?? '',
            $values['date_type'] ?? 'due',
            $date('from'),
            $date('to'),
            $id('card'),
            $values['reference'] ?? null,
            (int) ($values['per_page'] ?? 25),
        );
    }

    /** @return array<string,string> */
    public function filters(): array
    {
        return [
            'search' => $this->search, 'status' => $this->status, 'due' => $this->due, 'date_type' => $this->dateType,
            'from' => (string) $this->from?->toDateString(), 'to' => (string) $this->to?->toDateString(),
            'card' => (string) $this->cardId, 'reference' => (string) $this->reference,
        ];
    }
}
