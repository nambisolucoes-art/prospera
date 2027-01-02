<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Models;

use App\Domains\Audit\Domain\Concerns\AuditsChanges;
use App\Domains\Audit\Domain\Contracts\Auditable;
use App\Domains\Finance\Domain\DTOs\CheckDTO;
use App\Domains\Finance\Domain\Enums\CheckKind;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\Money;
use App\Support\NormalizedName;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cheque próprio ou de terceiro. É um instrumento: o dinheiro só anda pelas operações do motor (plano 008).
 *
 * @property int $id
 * @property int $account_id
 * @property int $company_id
 * @property CheckKind $kind
 * @property CheckStatus $status
 * @property CarbonImmutable $status_on
 * @property CarbonImmutable $registered_on
 * @property CarbonImmutable $good_on
 * @property int $financial_account_id
 * @property ?int $bank_id
 * @property ?string $branch
 * @property ?string $account_number
 * @property string $number
 * @property string $holder
 * @property string $amount
 * @property string $identity_key
 * @property ?int $receipt_payment_id
 * @property ?int $issue_payment_id
 * @property ?int $deposit_account_id
 * @property ?int $deposit_operation_id
 * @property ?int $clearing_operation_id
 * @property int $version
 */
#[Fillable([
    'account_id', 'company_id', 'kind', 'status', 'status_on', 'registered_on', 'good_on', 'financial_account_id', 'bank_id',
    'branch', 'account_number', 'number', 'holder', 'amount', 'identity_key',
])]
class FinancialCheck extends Model implements Auditable
{
    use AuditsChanges;

    /** O que está escrito no cheque. */
    private const PRINTED = ['kind', 'bank_id', 'branch', 'account_number', 'number', 'holder', 'amount'];

    protected $attributes = ['status' => 'registered', 'version' => 1];

    protected function casts(): array
    {
        return [
            'kind' => CheckKind::class, 'status' => CheckStatus::class, 'status_on' => 'immutable_date',
            'registered_on' => 'immutable_date', 'good_on' => 'immutable_date', 'version' => 'integer',
        ];
    }

    public static function auditType(): string
    {
        return 'financial-check';
    }

    public static function auditedFields(): array
    {
        return [
            'account_id' => 'Conta', 'company_id' => 'Empresa', 'kind' => 'Tipo', 'status' => 'Situação',
            'status_on' => 'Data da situação', 'registered_on' => 'Data de cadastro', 'good_on' => 'Bom para',
            'financial_account_id' => 'Conta financeira', 'bank_id' => 'Banco', 'branch' => 'Agência',
            'account_number' => 'Conta do emitente', 'number' => 'Número', 'holder' => 'Titular', 'amount' => 'Valor',
            'deposit_account_id' => 'Conta do depósito',
        ];
    }

    public static function unauditedFields(): array
    {
        return [
            'identity_key' => 'Derivada dos dados bancários e do número.',
            'receipt_payment_id' => 'A baixa tem auditoria própria.', 'issue_payment_id' => 'A baixa tem auditoria própria.',
            'deposit_operation_id' => 'Operação citada na ocorrência do cheque.',
            'clearing_operation_id' => 'Operação citada na ocorrência do cheque.',
            'version' => 'Controle de edição simultânea.',
        ];
    }

    public static function register(CheckDTO $data, int $accountId, int $companyId, CarbonImmutable $today): self
    {
        $check = new self(['account_id' => $accountId, 'company_id' => $companyId, 'status' => CheckStatus::Registered]);
        $check->apply($data, $today);

        return $check;
    }

    public function revise(CheckDTO $data, CarbonImmutable $today): void
    {
        $this->ensureStatus([CheckStatus::Registered], 'editado');
        // O cheque próprio leva os dados da conta bancária em que foi emitido.
        $fields = [...self::PRINTED, ...($this->kind === CheckKind::Own ? ['financial_account_id'] : [])];
        $printed = fn (): array => ['amount' => $this->money()->decimal()] + $this->only($fields);
        $before = $printed();
        $this->apply($data, $today);
        $changed = array_filter(
            $printed(),
            static fn (mixed $value, string $field): bool => $value !== $before[$field],
            ARRAY_FILTER_USE_BOTH,
        );
        // O extrato e o título mostram estes dados nas operações antigas, mesmo nas estornadas.
        if ($changed !== [] && $this->wasUsed(exceptTransfers: true)) {
            throw ValidationException::withMessages(
                array_fill_keys(array_keys($changed), 'Este cheque já foi usado. Este dado não muda mais.'),
            );
        }
        if (! $this->wasUsed()) {
            $this->status_on = $this->registered_on;
        }
        $this->version++;
    }

    public function ensureRemovable(): void
    {
        $this->ensureStatus([CheckStatus::Registered], 'excluído');
        if ($this->wasUsed()) {
            throw ValidationException::withMessages(['_form' => 'Este cheque tem histórico e não pode ser excluído. Use Devolver.']);
        }
    }

    /** Qualquer ocorrência além do cadastro. Transferir só muda a conta atual, e pode ficar de fora. */
    public function wasUsed(bool $exceptTransfers = false): bool
    {
        return DB::table('financial_check_occurrences')->where('check_id', $this->id)
            ->whereNotIn('kind', ['registered', ...($exceptTransfers ? ['transferred'] : [])])->exists();
    }

    /**
     * O cheque já saiu da situação em que a baixa o deixou: o estorno dela precisa esperar a volta (plano 008, seção 1.3).
     */
    public function ensureSettlementReversible(EntryDirection $direction): void
    {
        $expected = match (true) {
            $direction === EntryDirection::Receivable => CheckStatus::InHand,
            $this->kind === CheckKind::Own => CheckStatus::Issued,
            default => CheckStatus::Endorsed,
        };
        if ($this->status !== $expected) {
            throw ValidationException::withMessages([
                '_form' => "O {$this->title()} está ".mb_strtolower($this->status->label())
                    .($this->status === CheckStatus::Endorsed
                        ? '. Estorne antes o pagamento ao fornecedor ou use Devolver em Controle de cheques.'
                        : '. Use antes Estornar ou Devolver em Controle de cheques.'),
            ]);
        }
    }

    /** @param list<CheckStatus> $allowed */
    public function ensureStatus(array $allowed, string $participle): void
    {
        if (! in_array($this->status, $allowed, true)) {
            throw ValidationException::withMessages([
                '_form' => "O {$this->title()} está ".mb_strtolower($this->status->label())." e não pode ser {$participle}.",
            ]);
        }
    }

    /** Nenhuma ocorrência é futura nem volta para antes da situação vigente. A baixa de um cheque só cadastrado pode ser anterior ao cadastro. */
    public function ensureDate(
        CarbonImmutable $on,
        CarbonImmutable $today,
        string $field = 'effective_on',
        bool $settling = false,
    ): void {
        if ($on->greaterThan($today)) {
            throw ValidationException::withMessages([$field => 'A data não pode ser futura.']);
        }
        if (! ($settling && $this->status->isLoose()) && $on->toDateString() < $this->status_on->toDateString()) {
            throw ValidationException::withMessages([
                $field => "O {$this->title()} está ".mb_strtolower($this->status->label()).' desde '
                    .$this->status_on->format('d/m/Y').'. Use essa data ou uma posterior.',
            ]);
        }
    }

    public function moveTo(CheckStatus $status, CarbonImmutable $on): void
    {
        $this->status = $status;
        $this->status_on = $on;
        $this->version++;
    }

    /** Data em que o cheque entrou pela última vez numa situação, sem contar voltas por estorno. */
    public function lastIn(CheckStatus $status): CarbonImmutable
    {
        $date = DB::table('financial_check_occurrences')->where('check_id', $this->id)->where('to_status', $status->value)
            ->where('kind', '<>', 'reversed')->orderByDesc('id')->value('effective_on');

        return CarbonImmutable::parse($date ?? $this->registered_on);
    }

    public function money(): Money
    {
        return Money::of($this->amount);
    }

    public function title(): string
    {
        return 'cheque '.$this->number;
    }

    /** Descrição das operações dele no extrato. */
    public function describe(): string
    {
        return mb_substr('Cheque '.$this->number.', '.$this->holder, 0, 255);
    }

    private function apply(CheckDTO $data, CarbonImmutable $today): void
    {
        if ($data->registeredOn->greaterThan($today)) {
            throw ValidationException::withMessages(['registered_on' => 'A data não pode ser futura.']);
        }
        if (! $data->amount->isPositive()) {
            throw ValidationException::withMessages(['amount' => 'Informe um valor maior que zero.']);
        }
        $third = $data->kind === CheckKind::ThirdParty;
        $parts = $third ? [$data->bankId, $data->branch, $data->accountNumber, $data->number]
            : ['P', $data->financialAccountId, $data->number];
        foreach ($third ? ['branch' => $data->branch, 'account_number' => $data->accountNumber, 'number' => $data->number]
            : ['number' => $data->number] as $field => $value) {
            if (self::normalize((string) $value) === '') {
                throw ValidationException::withMessages([$field => 'Informe um número válido.']);
            }
        }
        $this->fill([
            'kind' => $data->kind, 'registered_on' => $data->registeredOn, 'good_on' => $data->goodOn,
            'financial_account_id' => $data->financialAccountId, 'bank_id' => $third ? $data->bankId : null,
            'branch' => $third ? Str::squish((string) $data->branch) : null,
            'account_number' => $third ? Str::squish((string) $data->accountNumber) : null,
            'number' => Str::squish($data->number), 'holder' => NormalizedName::display($data->holder),
            'amount' => $data->amount->decimal(),
            'identity_key' => implode('|', array_map(static fn (mixed $part): string => self::normalize((string) $part), $parts)),
        ]);
        if (! $this->exists) {
            $this->status_on = $data->registeredOn;
        }
    }

    /** Pontos, traços e zeros à esquerda não distinguem um cheque do outro. */
    private static function normalize(string $value): string
    {
        $clean = (string) preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii($value)));
        $trimmed = ltrim($clean, '0');

        return $trimmed === '' && $clean !== '' ? '0' : $trimmed;
    }
}
