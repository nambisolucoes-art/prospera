<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Application\Data\Entries\ListEntriesData;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\ValueObjects\Competence;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Nomes dos cadastros filtrados, para a tela e para a linha de filtros do relatório. Só da própria conta. */
final readonly class EntryFilterLabelsQuery
{
    private const STATUSES = [
        'open' => 'Em aberto', 'partial' => 'Parciais', 'settled' => 'Quitadas', 'renegotiated' => 'Renegociadas', 'canceled' => 'Canceladas',
    ];

    private const MARKS = ['generated' => 'Geradas por renegociação', 'reversed' => 'Com baixa estornada'];

    /** @return array{counterparty:?array{value:string,label:string},item:?array{value:string,label:string}} */
    public function selected(FinanceContext $context, EntryDirection $direction, ListEntriesData $filters): array
    {
        $option = static fn (?int $id, ?string $name): ?array => $id === null || $name === null ? null
            : ['value' => (string) $id, 'label' => $name];

        return [
            'counterparty' => $option($filters->counterpartyId, $this->counterparty($context, $direction, $filters->counterpartyId)),
            'item' => $option($filters->itemId, $this->name('items', $context, $filters->itemId, 'description')),
        ];
    }

    /** @return list<string> */
    public function summary(FinanceContext $context, EntryDirection $direction, ListEntriesData $filters): array
    {
        $receivable = $direction === EntryDirection::Receivable;
        $settlement = $receivable ? 'Recebimento' : 'Pagamento';
        $period = ['due' => 'Vencimento', 'issued' => 'Emissão', 'settled' => $settlement, 'canceled' => 'Cancelamento',
            'renegotiated' => 'Renegociação'][$filters->dateType];
        $value = ['amount' => 'Valor', 'balance' => 'Saldo', 'paid' => $receivable ? 'Valor recebido' : 'Valor pago'][$filters->valueType];
        $money = static fn (?string $amount): ?string => $amount === null ? null : Money::of($amount)->formatted();
        $seller = $filters->sellerId === null ? null : DB::table('employees')->join('people', 'people.id', '=', 'employees.person_id')
            ->where('employees.company_id', $context->companyId)->where('employees.id', $filters->sellerId)->value('people.name');

        $names = static fn (array $labels, array $chosen): string => implode(', ', array_intersect_key($labels, array_flip($chosen)));

        $entries = [
            'Período de '.$period => $this->range($filters->from?->format('d/m/Y'), $filters->to?->format('d/m/Y')),
            'Situação' => $names(self::STATUSES, $filters->statuses) ?: 'Todas',
            'Prazo' => ['overdue' => 'Só vencidas', 'upcoming' => 'Só a vencer'][$filters->due] ?? null,
            'Ocorrência' => $names(self::MARKS, $filters->marks),
            'Competência' => $this->range($this->month($filters->competenceFrom), $this->month($filters->competenceTo)),
            'Busca' => $filters->search,
            'Descrição' => $filters->description,
            ($receivable ? 'Cliente' : 'Fornecedor') => $this->counterparty($context, $direction, $filters->counterpartyId),
            'Cadastro' => ['active' => 'Ativos', 'inactive' => 'Inativos'][$filters->counterpartyStatus] ?? null,
            'Etiqueta' => $this->name('tags', $context, $filters->tagId),
            'Item' => $this->name('items', $context, $filters->itemId, 'description'),
            'Vendedor' => $seller,
            'Forma prevista' => $this->name('payment_methods', $context, $filters->paymentMethodId),
            'Forma do '.mb_strtolower($settlement) => $this->name('payment_methods', $context, $filters->paidMethodId),
            'Conta' => $this->name('financial_accounts', $context, $filters->accountId),
            'Plano de contas' => $this->name('item_financial_references', $context, $filters->planId),
            'Centro de custos' => $this->name('item_financial_references', $context, $filters->centerId),
            $value => $this->range($money($filters->valueFrom), $money($filters->valueTo)),
            'Exibir faturas de cartão' => $receivable ? null : ($filters->bills ? 'Sim' : 'Não'),
        ];
        $summary = [];
        foreach ($entries as $label => $text) {
            if (filled($text)) {
                $summary[] = '['.$label.': '.$text.']';
            }
        }

        return $summary;
    }

    private function range(?string $from, ?string $to): ?string
    {
        return match (true) {
            $from !== null && $to !== null => $from.' até '.$to,
            $from !== null => 'a partir de '.$from,
            $to !== null => 'até '.$to,
            default => null,
        };
    }

    private function month(?int $competence): ?string
    {
        return $competence === null ? null : CarbonImmutable::parse(Competence::text($competence).'-01')->format('m/Y');
    }

    private function name(string $table, FinanceContext $context, ?int $id, string $column = 'name'): ?string
    {
        return $id === null ? null : DB::table($table)->where('account_id', $context->accountId)->where('id', $id)->value($column);
    }

    private function counterparty(FinanceContext $context, EntryDirection $direction, ?int $id): ?string
    {
        $table = $direction->counterpartyTable();

        return $id === null ? null : DB::table($table)->join('people', 'people.id', '=', $table.'.person_id')
            ->where($table.'.company_id', $context->companyId)->where($table.'.id', $id)->value('people.name');
    }
}
