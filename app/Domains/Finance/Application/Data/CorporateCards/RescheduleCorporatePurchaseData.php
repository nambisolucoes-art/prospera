<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CorporateCards;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use Illuminate\Support\Facades\Validator;

final readonly class RescheduleCorporatePurchaseData
{
    /** @param list<array<string,mixed>> $schedule */
    private function __construct(public array $schedule, public string $reason, public int $version) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $date = ['required', 'date_format:Y-m-d', 'before:2100-01-01'];
        $values = Validator::make($input, [
            'schedule' => ['required', 'array', 'min:1', 'max:24'],
            'schedule.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'schedule.*.closing_on' => $date,
            'schedule.*.due_on' => $date,
            'schedule.*.amount' => ['required', 'string', EntryInput::MONEY],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'version' => ['required', 'integer', 'min:1'],
        ], [
            'schedule.*.closing_on' => 'Informe uma data até 31/12/2099.', 'schedule.*.due_on' => 'Informe uma data até 31/12/2099.',
            'schedule.*.amount' => 'Informe um valor válido.', 'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
        ])->validate();

        return new self(array_values($values['schedule']), $values['reason'], (int) $values['version']);
    }
}
