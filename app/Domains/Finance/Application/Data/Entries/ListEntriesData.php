<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Entries;

use App\Domains\Finance\Domain\ValueObjects\Competence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class ListEntriesData
{
    public const STATUSES = ['', 'overdue', 'partial', 'open', 'settled', 'canceled', 'reversed', 'rescheduled', 'refunded', 'all'];

    private function __construct(
        public string $search,
        public string $status,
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
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:'.implode(',', array_filter(self::STATUSES))],
            'date_type' => ['nullable', 'in:due,issued,settled'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'competence_from' => ['nullable', Competence::RULE],
            'competence_to' => ['nullable', Competence::RULE],
            'method' => ['nullable', 'integer', 'min:1'],
            'plan' => ['nullable', 'integer', 'min:1'],
            'center' => ['nullable', 'integer', 'min:1'],
            'bills' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ])->validate();
        $date = static fn (string $key): ?CarbonImmutable => isset($values[$key]) ? CarbonImmutable::parse($values[$key]) : null;
        $id = static fn (string $key): ?int => isset($values[$key]) ? (int) $values[$key] : null;

        return new self(
            trim((string) ($values['search'] ?? '')),
            $values['status'] ?? '',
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
        );
    }

    /** @return array<string,string> */
    public function filters(): array
    {
        return [
            'search' => $this->search, 'status' => $this->status, 'date_type' => $this->dateType,
            'from' => (string) $this->from?->toDateString(), 'to' => (string) $this->to?->toDateString(),
            'competence_from' => $this->competenceFrom === null ? '' : Competence::text($this->competenceFrom),
            'competence_to' => $this->competenceTo === null ? '' : Competence::text($this->competenceTo),
            'method' => (string) $this->paymentMethodId, 'plan' => (string) $this->planId,
            'center' => (string) $this->centerId, 'bills' => $this->bills ? '1' : '',
        ];
    }
}
