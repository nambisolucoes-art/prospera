<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Reports;

use App\Support\Money;

/** Uma parcela no relatório. Cancelada aparece com o valor original e não entra em nenhum total. */
final readonly class EntryReportRow
{
    public function __construct(
        public int $personId,
        public string $counterparty,
        public string $counterpartyDocument,
        public string $phone,
        public int $number,
        public string $installment,
        public string $description,
        public string $document,
        public string $issuedOn,
        public string $competence,
        public string $dueOn,
        public ?string $settledOn,
        public string $accounts,
        public string $method,
        public Money $amount,
        public Money $charges,
        public Money $discount,
        public Money $paid,
        public Money $renegotiated,
        public Money $balance,
        public bool $canceled,
        public string $status,
        public bool $overdue,
    ) {}

    /** O que já entrou mais o que falta, com acréscimos e descontos. */
    public function total(): Money
    {
        return $this->canceled ? $this->amount : $this->paid->plus($this->balance);
    }

    /** Cancelada leva um asterisco; renegociada diz por que não tem saldo. */
    public function label(): string
    {
        return $this->description.match ($this->status) {
            'canceled' => '*', 'renegotiated' => ' (renegociada)', default => '',
        };
    }

    public function situation(): string
    {
        return match (true) {
            $this->status === 'canceled' => 'Cancelada',
            $this->status === 'settled' => 'Quitada',
            $this->status === 'renegotiated' => 'Renegociada',
            $this->overdue => $this->status === 'partial' ? 'Parcial vencida' : 'Vencida',
            $this->status === 'partial' => 'Parcial',
            default => 'Em aberto',
        };
    }
}
