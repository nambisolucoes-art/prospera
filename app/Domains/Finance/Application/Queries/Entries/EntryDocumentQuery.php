<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Contacts\ContactList;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Dados do recibo e do demonstrativo. Partem da ficha do lançamento, para o papel nunca divergir da tela. */
final readonly class EntryDocumentQuery
{
    public function __construct(
        private BatchSelectionQuery $selection,
        private EntryDetailsQuery $details,
        private SearchCounterpartiesQuery $counterparties,
        private RefundableAmountQuery $refundable,
    ) {}

    /**
     * Um por título, na ordem da seleção, com a ficha e os dados da contraparte.
     *
     * @param  list<int>  $ids
     * @return list<array<string,mixed>>
     */
    public function titles(FinanceContext $context, EntryDirection $direction, array $ids): array
    {
        $complete = $this->counterparties->complete($context, $direction);
        $chosen = collect($this->selection->installments($context, $direction, $ids))->groupBy('entry_id');

        return array_values($chosen->map(function (Collection $rows, int $entryId) use ($context, $direction, $complete): array {
            $entry = $this->details->execute($context, $direction, $entryId);
            $table = $direction->counterpartyTable();
            $person = DB::table($table)->join('people', 'people.id', '=', $table.'.person_id')
                ->where($table.'.id', $entry['counterparty']['value'])->where($table.'.company_id', $context->companyId)
                ->first(['people.document', 'people.address', 'people.contacts']);
            $address = $complete ? json_decode((string) $person?->address, true) : null;
            $contacts = $complete ? json_decode((string) $person?->contacts, true) : null;
            $address = is_array($address) ? $address : [];

            return [
                'entry' => $entry, 'title' => $rows->first()['title'], 'installments' => $rows->pluck('id')->all(),
                'document' => $this->counterparties->document($context, $direction, $person?->document),
                'address' => array_values(array_filter([
                    implode(', ', array_filter([$address['street'] ?? null, $address['number'] ?? null, $address['complement'] ?? null], filled(...))),
                    implode(' - ', array_filter([
                        $address['neighborhood'] ?? null, preg_replace('/\A(\d{5})(\d{3})\z/', '$1-$2', (string) ($address['postal_code'] ?? '')),
                        $address['city'] ?? null, $address['state'] ?? null,
                    ], filled(...))),
                ], filled(...))),
                'phone' => ContactList::formatPhone(ContactList::primaryPhone(is_array($contacts) ? $contacts : []) ?? ''),
            ];
        })->all());
    }

    /**
     * O que entrou ou saiu em dinheiro pelas parcelas marcadas, só das baixas em vigor.
     *
     * @param  array<string,mixed>  $title
     * @return array{installments:list<array<string,mixed>>,payments:list<array<string,mixed>>,dates:list<string>,total:Money,refunded:Money,refund_due:Money}
     */
    public function receipt(array $title): array
    {
        $entry = $title['entry'];
        if ($entry['origin'] === 'refund') {
            throw ValidationException::withMessages(['parcelas' => 'O lançamento '.$entry['number'].' é uma devolução e não tem recibo.']);
        }
        $standing = array_filter($entry['settlements'], static fn (array $row): bool => $row['purpose'] === 'settlement' && $row['reversal'] === null);
        $installments = [];
        $payments = [];
        $dates = [];
        foreach ($standing as $settlement) {
            $own = Money::zero();
            foreach ($settlement['installments'] as $part) {
                $cash = Money::of($part['principal'])->minus(Money::of($part['discount']));
                if (! in_array($part['installment_id'], $title['installments'], true)) {
                    continue;
                }
                $charges = Money::of($part['interest'])->plus(Money::of($part['fine']));
                $own = $own->plus($cash)->plus($charges);
                $row = $installments[$part['installment_id']] ?? [
                    'principal' => Money::zero(), 'charges' => Money::zero(), 'discount' => Money::zero(), 'total' => Money::zero(),
                ];
                $installments[$part['installment_id']] = [
                    'principal' => $row['principal']->plus(Money::of($part['principal'])), 'charges' => $row['charges']->plus($charges),
                    'discount' => $row['discount']->plus(Money::of($part['discount'])), 'total' => $row['total']->plus($cash)->plus($charges),
                ];
            }
            if (! $own->isPositive()) {
                continue;
            }
            $dates[] = $settlement['effective_on'];
            // Baixa que também cobriu outra parcela: só a parte das marcadas, na proporção de cada forma.
            $shares = $own->allocate(array_map(static fn (array $payment): int => Money::of($payment['amount'])->cents, $settlement['payments']));
            foreach ($settlement['payments'] as $index => $payment) {
                if ($shares[$index]->isPositive()) {
                    $payments[] = [
                        'on' => $settlement['effective_on'], 'method' => $payment['method'], 'amount' => $shares[$index],
                        'account' => $payment['account'] ?? $payment['card']['terminal'] ?? $payment['purchase']['card'] ?? '',
                    ];
                }
            }
        }
        $total = Money::sum(array_column($installments, 'total'));
        if (! $total->isPositive()) {
            throw ValidationException::withMessages(['parcelas' => 'O lançamento '.$entry['number'].' não tem valor '
                .($entry['direction'] === 'receivable' ? 'recebido' : 'pago').' nas parcelas selecionadas.']);
        }

        return [
            'installments' => array_values(array_filter(array_map(static fn (array $row): ?array => ! isset($installments[$row['id']]) ? null : [
                'name' => $row['sequence'].'/'.$entry['last_sequence'], 'due_on' => $row['due_on'], 'amount' => Money::of($row['amount']), ...$installments[$row['id']],
            ], $entry['installments']))),
            'payments' => $payments, 'dates' => array_values(array_unique($dates)), 'total' => $total,
            'refunded' => $this->refunded($entry), 'refund_due' => $this->refundable->unpaid($entry['id']),
        ];
    }

    /**
     * Dinheiro do título que já voltou para quem pagou.
     *
     * @param  array<string,mixed>  $entry
     */
    public function refunded(array $entry): Money
    {
        $kept = Money::zero();
        foreach ($entry['settlements'] as $settlement) {
            if ($settlement['purpose'] === 'settlement' && $settlement['reversal'] === null) {
                $kept = $kept->plus(Money::sum(array_map(
                    static fn (array $part): Money => Money::of($part['principal'])->minus(Money::of($part['discount'])),
                    $settlement['installments'],
                )));
            }
        }

        return $entry['origin'] === 'refund' ? Money::zero()
            : $kept->minus($this->refundable->total($entry['id']))->minus($this->refundable->unpaid($entry['id']));
    }
}
