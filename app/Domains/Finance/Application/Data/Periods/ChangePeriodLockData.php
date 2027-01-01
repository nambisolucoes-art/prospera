<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Periods;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class ChangePeriodLockData
{
    private function __construct(
        public ?CarbonImmutable $lockedThrough,
        public string $reason,
        public bool $clear,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, self::rules(), self::messages())->validate();

        return new self(
            isset($values['locked_through']) ? CarbonImmutable::parse($values['locked_through']) : null,
            $values['reason'],
            (bool) ($values['clear'] ?? false),
        );
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        return [
            'locked_through' => ['nullable', 'date_format:Y-m-d'],
            'clear' => ['sometimes', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'locked_through' => 'Informe a data do bloqueio.',
            'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
        ];
    }
}
