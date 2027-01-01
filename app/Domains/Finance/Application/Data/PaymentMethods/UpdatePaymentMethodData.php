<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\PaymentMethods;

use App\Domains\Finance\Domain\Enums\CardKind;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class UpdatePaymentMethodData
{
    private function __construct(
        public string $name,
        public ?SettlementBehavior $receiptBehavior,
        public ?SettlementBehavior $paymentBehavior,
        public ?CardKind $cardKind,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, self::rules(), self::messages())->validate();

        return new self(
            $values['name'],
            SettlementBehavior::tryFrom((string) ($values['receipt_behavior'] ?? '')),
            SettlementBehavior::tryFrom((string) ($values['payment_behavior'] ?? '')),
            CardKind::tryFrom((string) ($values['card_kind'] ?? '')),
        );
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'receipt_behavior' => ['nullable', Rule::enum(SettlementBehavior::class)],
            'payment_behavior' => ['nullable', Rule::enum(SettlementBehavior::class)],
            'card_kind' => ['nullable', Rule::enum(CardKind::class)],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'name.required' => 'Informe o nome da forma.',
            'name.max' => 'Use até 80 caracteres.',
            'receipt_behavior' => 'Escolha o que acontece ao receber.',
            'card_kind' => 'Escolha o cartão aceito.',
            'payment_behavior' => 'Escolha o que acontece ao pagar.',
        ];
    }
}
