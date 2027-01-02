<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CorporateCards;

use App\Domains\Finance\Domain\DTOs\CorporateCardDTO;
use Illuminate\Support\Facades\Validator;

/** Campos do cartão de crédito, iguais no cadastro e na edição. Número completo, código e senha não existem aqui. */
final readonly class CorporateCardInput
{
    /** @param array<string,mixed> $input */
    public static function from(array $input): CorporateCardDTO
    {
        $day = ['required', 'integer', 'between:1,31'];
        $id = ['nullable', 'integer', 'min:1'];
        $values = Validator::make($input, [
            'name' => ['required', 'string', 'max:50'],
            'last_digits' => ['required', 'string', 'regex:/^\d{4}$/D'],
            'brand_id' => $id,
            'supplier_id' => ['required', 'integer', 'min:1'],
            'item_id' => ['required', 'integer', 'min:1'],
            'closing_day' => $day,
            'due_day' => $day,
            'payment_account_id' => $id,
            'plan_id' => $id,
            'bill_description' => ['nullable', 'string', 'max:120'],
        ], [
            'name.required' => 'Informe a descrição do cartão.', 'name.max' => 'Use até 50 caracteres.',
            'last_digits' => 'Informe só os quatro últimos dígitos.', 'brand_id' => 'Selecione uma bandeira válida.',
            'supplier_id' => 'Selecione o fornecedor que cobra a fatura.', 'item_id' => 'Selecione o item do faturamento.',
            'closing_day' => 'Informe um dia de 1 a 31.',
            'due_day' => 'Informe um dia de 1 a 31.', 'payment_account_id' => 'Selecione uma conta válida.',
            'plan_id' => 'Selecione um plano de contas válido.', 'bill_description' => 'Use até 120 caracteres.',
        ])->validate();
        $optional = static fn (string $key): ?int => isset($values[$key]) ? (int) $values[$key] : null;

        return new CorporateCardDTO(
            name: $values['name'],
            lastDigits: $values['last_digits'],
            brandId: $optional('brand_id'),
            supplierId: (int) $values['supplier_id'],
            itemId: (int) $values['item_id'],
            closingDay: (int) $values['closing_day'],
            dueDay: (int) $values['due_day'],
            paymentAccountId: $optional('payment_account_id'),
            planId: $optional('plan_id'),
            billDescription: $values['bill_description'] ?? null,
        );
    }
}
