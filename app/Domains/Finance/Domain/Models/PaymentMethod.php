<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Finance\Domain\Contracts\CatalogUsage;
use App\Domains\Finance\Domain\DTOs\PaymentMethodDTO;
use App\Domains\Finance\Domain\Enums\CardKind;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Support\NormalizedName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int $account_id
 * @property string $name
 * @property ?SettlementBehavior $receipt_behavior
 * @property ?SettlementBehavior $payment_behavior
 * @property ?CardKind $card_kind
 * @property bool $active
 */
#[Fillable(['account_id', 'name', 'normalized_name', 'receipt_behavior', 'payment_behavior', 'card_kind', 'active'])]
class PaymentMethod extends Model implements Auditable
{
    use AuditsChanges;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return [
            'receipt_behavior' => SettlementBehavior::class,
            'payment_behavior' => SettlementBehavior::class,
            'card_kind' => CardKind::class,
            'active' => 'boolean',
        ];
    }

    public static function auditType(): string
    {
        return 'payment-method';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'name' => 'Nome', 'receipt_behavior' => 'Ao receber',
            'payment_behavior' => 'Ao pagar', 'card_kind' => 'Cartão aceito', 'active' => 'Situação',
        ];
    }

    public static function unauditedFields(): array
    {
        return ['normalized_name' => 'Derivado do nome, sem informação própria.'];
    }

    public static function register(PaymentMethodDTO $data, int $accountId): self
    {
        $method = new self(['account_id' => $accountId]);
        $method->apply($data);

        return $method;
    }

    public function revise(PaymentMethodDTO $data): void
    {
        $this->apply($data);
        foreach (['receipt', 'payment'] as $side) {
            $field = $side.'_behavior';
            if ($this->isDirty($field) && $this->usedOn($side)) {
                throw ValidationException::withMessages([
                    $field => 'Esta forma já foi usada deste lado. Cadastre outra para mudar o comportamento.',
                ]);
            }
        }
    }

    public function ensureRemovable(): void
    {
        if ($this->usedOn('receipt') || $this->usedOn('payment')) {
            throw ValidationException::withMessages(['_form' => 'Esta forma está em uso. Inative em vez de excluir.']);
        }
    }

    /** @param 'receipt'|'payment' $side */
    private function usedOn(string $side): bool
    {
        foreach (app()->tagged('finance.catalog-usage') as $usage) {
            if ($usage instanceof CatalogUsage && $usage->usesPaymentMethod($this->account_id, $this->id, $side)) {
                return true;
            }
        }

        return false;
    }

    private function apply(PaymentMethodDTO $data): void
    {
        if ($data->receiptBehavior === null && $data->paymentBehavior === null) {
            throw ValidationException::withMessages([
                'receipt_behavior' => 'Informe o que acontece ao receber, ao pagar ou nos dois casos.',
            ]);
        }
        if ($data->receiptBehavior !== null
            && ! in_array($data->receiptBehavior, SettlementBehavior::forReceipt(), true)) {
            throw ValidationException::withMessages(['receipt_behavior' => 'Escolha um comportamento de recebimento.']);
        }
        if ($data->paymentBehavior !== null
            && ! in_array($data->paymentBehavior, SettlementBehavior::forPayment(), true)) {
            throw ValidationException::withMessages(['payment_behavior' => 'Escolha um comportamento de pagamento.']);
        }

        $this->fill([
            'name' => NormalizedName::display($data->name), 'normalized_name' => NormalizedName::key($data->name),
            'receipt_behavior' => $data->receiptBehavior, 'payment_behavior' => $data->paymentBehavior,
            'card_kind' => $data->receiptBehavior === SettlementBehavior::Acquirer ? $data->cardKind : null,
        ]);
    }
}
