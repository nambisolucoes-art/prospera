<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CorporateCards;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class ListCardBillsData
{
    public const STATUSES = ['', 'pending', 'cycle', 'closed', 'partial', 'paid', 'reopened', 'all'];

    private function __construct(
        public string $search,
        public string $status,
        public string $due,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public ?int $cardId,
        public int $perPage,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:'.implode(',', array_filter(self::STATUSES))],
            'due' => ['nullable', 'in:overdue,upcoming'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'card' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ])->validate();

        return new self(
            trim((string) ($values['search'] ?? '')),
            ($values['status'] ?? '') === 'all' ? '' : $values['status'] ?? '',
            $values['due'] ?? '',
            isset($values['from']) ? CarbonImmutable::parse($values['from']) : null,
            isset($values['to']) ? CarbonImmutable::parse($values['to']) : null,
            isset($values['card']) ? (int) $values['card'] : null,
            (int) ($values['per_page'] ?? 25),
        );
    }

    /** @return array<string,string> */
    public function filters(): array
    {
        return [
            'search' => $this->search, 'status' => $this->status, 'due' => $this->due, 'from' => (string) $this->from?->toDateString(),
            'to' => (string) $this->to?->toDateString(), 'card' => (string) $this->cardId,
        ];
    }
}
