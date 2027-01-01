<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Lançamento a receber ou a pagar. Itens, linhas e parcelas são gravados por StoreEntryAction.
 *
 * @property int $id
 * @property int $account_id
 * @property int $company_id
 * @property EntryDirection $direction
 * @property string $origin
 * @property int $number
 * @property ?int $customer_id
 * @property ?int $supplier_id
 * @property ?string $description Sem ela, o nome é o do primeiro item
 * @property ?string $document_number
 * @property CarbonImmutable $issued_on
 * @property int $competence
 * @property string $net_amount
 * @property string $gross_amount
 * @property string $discount_amount
 * @property string $charges_amount
 * @property ?array<string,string> $charge_modes
 * @property string $freight_mode
 * @property ?string $freight_treatment
 * @property ?string $freight_included
 * @property ?string $notes
 * @property ?int $related_entry_id
 * @property ?int $refund_of_entry_id
 * @property ?string $refund_scope
 * @property ?int $card_transaction_id
 * @property ?CarbonImmutable $sequence_locked_at
 * @property int $last_sequence
 * @property ?CarbonImmutable $canceled_at
 * @property ?string $cancel_reason
 * @property ?int $canceled_by
 * @property int $version
 */
#[Fillable([
    'account_id', 'company_id', 'direction', 'origin', 'number', 'submission_id', 'customer_id', 'supplier_id',
    'description', 'document_number', 'issued_on', 'competence', 'gross_amount', 'discount_amount', 'charges_amount', 'net_amount',
    'charge_modes', 'freight_mode', 'freight_treatment', 'freight_included', 'notes', 'related_entry_id',
    'refund_of_entry_id', 'refund_scope', 'card_transaction_id', 'sequence_locked_at', 'canceled_at', 'cancel_reason', 'canceled_by',
    'version', 'created_by',
])]
class FinancialEntry extends Model implements Auditable
{
    use AuditsChanges;

    /** Origem do título gerado por renegociação. */
    public const RENEGOTIATED = 'renegotiated';

    protected $attributes = ['origin' => 'manual', 'freight_mode' => 'none', 'version' => 1];

    protected function casts(): array
    {
        return [
            'direction' => EntryDirection::class, 'issued_on' => 'immutable_date', 'charge_modes' => 'array',
            'sequence_locked_at' => 'immutable_datetime', 'canceled_at' => 'immutable_datetime',
        ];
    }

    public static function auditType(): string
    {
        return 'financial-entry';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'company_id' => 'Empresa', 'direction' => 'Tipo', 'origin' => 'Origem',
            'number' => 'Número', 'customer_id' => 'Cliente', 'supplier_id' => 'Fornecedor',
            'description' => 'Descrição', 'document_number' => 'Documento', 'issued_on' => 'Emissão', 'competence' => 'Competência',
            'gross_amount' => 'Valor bruto', 'discount_amount' => 'Desconto', 'charges_amount' => 'Outros valores',
            'net_amount' => 'Valor líquido', 'freight_mode' => 'Modalidade do frete',
            'freight_treatment' => 'Tratamento do frete', 'notes' => 'Observações',
            'related_entry_id' => 'Lançamento ligado', 'refund_of_entry_id' => 'Devolução de',
            'refund_scope' => 'Alcance da devolução', 'cancel_reason' => 'Motivo do cancelamento',
            'card_transaction_id' => 'Venda no cartão a descontar',
        ];
    }

    public static function unauditedFields(): array
    {
        return [
            'submission_id' => 'Controle de repetição de envio.', 'charge_modes' => 'Forma de digitar os valores.',
            'freight_included' => 'Informativo, sem efeito no total.',
            'sequence_locked_at' => 'Controle da numeração das parcelas.',
            'last_sequence' => 'Controle da numeração das parcelas.',
            'canceled_at' => 'O motivo e o registro de auditoria já datam o cancelamento.',
            'canceled_by' => 'O registro de auditoria já identifica o autor.',
            'created_by' => 'O registro de auditoria já identifica o autor.', 'version' => 'Controle de edição simultânea.',
        ];
    }

    public function auditLabel(): string
    {
        return $this->direction->label().' '.$this->number;
    }

    /** Trava o lançamento e confere a versão que o operador estava vendo. */
    public static function lockVersion(int $companyId, EntryDirection $direction, int $id, int $version): self
    {
        $entry = self::query()->where('company_id', $companyId)->where('direction', $direction)->lockForUpdate()
            ->findOrFail($id);
        if ($entry->version !== $version) {
            throw new ConflictHttpException('Este lançamento mudou depois que você o abriu. Carregue a versão atual para continuar.');
        }

        return $entry;
    }

    /** Leva as parcelas ao começo da listagem, que segue a última alteração. */
    public function bringToTop(): void
    {
        DB::table('financial_installments')->where('entry_id', $this->id)->update(['changed_at' => now()]);
    }

    public function ensureActive(): void
    {
        if ($this->canceled_at !== null) {
            throw ValidationException::withMessages(['_form' => 'Este lançamento está cancelado.']);
        }
    }

    /** Número do título que recebeu o saldo deste, enquanto a renegociação vale. */
    /** Número do último título gerado por renegociação vigente de alguma parcela deste. */
    public function renegotiatedInto(): ?int
    {
        $number = DB::table('financial_renegotiations as renegotiation')
            ->join('financial_entries as generated', 'generated.id', '=', 'renegotiation.generated_entry_id')
            ->where('renegotiation.original_entry_id', $this->id)->whereNull('renegotiation.undone_at')->orderByDesc('renegotiation.id')->value('generated.number');

        return $number === null ? null : (int) $number;
    }

    /** Cancelar e devolver valem para o título inteiro: nenhuma parcela pode estar em uma renegociação vigente. */
    public function ensureNotRenegotiated(string $field = '_form'): void
    {
        $number = $this->renegotiatedInto();
        if ($number !== null) {
            throw ValidationException::withMessages([
                $field => "Este lançamento tem parcela renegociada no lançamento {$number}. Estorne a renegociação antes.",
            ]);
        }
    }

    /** @param array<array-key,int> $installmentIds Parcela renegociada não aceita baixa, estorno nem outra renegociação */
    public function ensureInstallmentsFree(array $installmentIds): void
    {
        $row = DB::table('financial_renegotiation_installments as part')
            ->join('financial_renegotiations as deal', 'deal.id', '=', 'part.renegotiation_id')
            ->join('financial_entries as generated', 'generated.id', '=', 'deal.generated_entry_id')
            ->where('deal.original_entry_id', $this->id)->whereNull('deal.undone_at')->whereIn('part.installment_id', $installmentIds)
            ->orderBy('part.sequence')->first(['part.sequence', 'generated.number']);
        if ($row !== null) {
            throw ValidationException::withMessages([
                '_form' => "A parcela {$row->sequence} foi renegociada no lançamento {$row->number}. Estorne a renegociação antes.",
            ]);
        }
    }

    public function hasOpenBalance(): bool
    {
        return DB::table('financial_installments')->where('entry_id', $this->id)
            ->whereRaw('amount - settled_amount - renegotiated_amount > 0')->exists();
    }

    public function counterpartyId(): int
    {
        return (int) ($this->customer_id ?? $this->supplier_id);
    }

    public function hasSettledAmount(): bool
    {
        return DB::table('financial_installments')->where('entry_id', $this->id)->where('settled_amount', '>', 0)->exists();
    }

    /** Acordo desta dívida, mesmo estornado: a cadeia liga títulos da mesma contraparte. */
    public function hasRenegotiationHistory(): bool
    {
        return DB::table('financial_renegotiations')->where('original_entry_id', $this->id)->exists();
    }

    public function hasSettlementHistory(): bool
    {
        return DB::table('financial_settlements')->where('entry_id', $this->id)->exists();
    }

    /** Devolução registrada e não desfeita prende o título (plano 005, seção 6.10). */
    public function hasStandingRefund(): bool
    {
        return self::query()->where('refund_of_entry_id', $this->id)->whereNull('canceled_at')->exists()
            || DB::table('financial_settlements as settlement')->where('settlement.entry_id', $this->id)
                ->whereIn('settlement.purpose', ['refund', 'abatement'])
                ->whereNotExists(fn ($query) => $query->from('financial_settlements as reversal')
                    ->whereColumn('reversal.reverses_settlement_id', 'settlement.id'))->exists();
    }

    public function cancel(string $reason, int $userId): void
    {
        $this->canceled_at = CarbonImmutable::now();
        $this->cancel_reason = $reason;
        $this->canceled_by = $userId;
        $this->version++;
    }
}
