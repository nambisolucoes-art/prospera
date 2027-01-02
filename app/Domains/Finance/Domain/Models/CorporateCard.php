<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Finance\Domain\DTOs\CorporateCardDTO;
use App\Support\NormalizedName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $account_id
 * @property int $company_id
 * @property string $name
 * @property string $last_digits
 * @property ?int $brand_id
 * @property int $supplier_id
 * @property ?int $item_id Item do título gerado ao faturar
 * @property int $closing_day
 * @property int $due_day
 * @property int $financial_account_id
 * @property ?int $payment_account_id
 * @property ?string $bill_description
 * @property bool $active
 */
#[Fillable([
    'account_id', 'company_id', 'name', 'normalized_name', 'last_digits', 'brand_id', 'supplier_id', 'item_id', 'closing_day',
    'due_day', 'financial_account_id', 'payment_account_id', 'bill_description', 'active',
])]
class CorporateCard extends Model implements Auditable
{
    use AuditsChanges;

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public static function auditType(): string
    {
        return 'corporate-card';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'company_id' => 'Empresa', 'name' => 'Descrição', 'last_digits' => 'Quatro últimos dígitos',
            'brand_id' => 'Bandeira', 'supplier_id' => 'Fornecedor',
            'item_id' => 'Item do faturamento', 'closing_day' => 'Dia de fechamento',
            'due_day' => 'Dia de vencimento', 'payment_account_id' => 'Conta que paga a fatura',
            'bill_description' => 'Descrição da fatura', 'active' => 'Situação',
        ];
    }

    public static function unauditedFields(): array
    {
        return [
            'normalized_name' => 'Derivado da descrição, sem informação própria.',
            'financial_account_id' => 'Conta criada pelo sistema junto com o cartão, com auditoria própria.',
        ];
    }

    public static function register(CorporateCardDTO $data, FinancialAccount $account): self
    {
        $card = new self([
            'account_id' => $account->account_id, 'company_id' => $account->company_id, 'financial_account_id' => $account->id,
        ]);
        $card->revise($data);

        return $card;
    }

    /** Mudar os dias só vale para compras novas: compras e faturas guardam as próprias datas. */
    public function revise(CorporateCardDTO $data): void
    {
        $this->fill([
            'name' => NormalizedName::display($data->name), 'normalized_name' => NormalizedName::key($data->name),
            'last_digits' => $data->lastDigits, 'brand_id' => $data->brandId, 'supplier_id' => $data->supplierId,
            'item_id' => $data->itemId,
            'closing_day' => $data->closingDay, 'due_day' => $data->dueDay, 'payment_account_id' => $data->paymentAccountId,
            'bill_description' => $data->billDescription,
        ]);
    }

    /** Nome com o final, para distinguir cartões parecidos. */
    public static function title(string $name, string $digits): string
    {
        return $name.' final '.$digits;
    }
}
