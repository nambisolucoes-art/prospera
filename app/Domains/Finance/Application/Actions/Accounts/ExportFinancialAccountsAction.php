<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Accounts;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Domains\Finance\Application\Queries\Accounts\ListFinancialAccountsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Application\Reports\FinancialAccountsCsv;
use App\Domains\Finance\Application\Reports\FinancialAccountsPdf;
use App\Domains\Organization\Application\Queries\Documents\ReportIdentityQuery;
use App\Support\Money;
use Illuminate\Support\Facades\Gate;

/** Exporta as contas financeiras com os filtros da tela. Sem a permissão de saldo, o arquivo sai sem valores. */
final readonly class ExportFinancialAccountsAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private ListFinancialAccountsQuery $list,
        private FinancialAccountsPdf $pdf,
        private FinancialAccountsCsv $csv,
        private ReportIdentityQuery $identity,
    ) {}

    /** @param array<string,mixed> $input */
    public function execute(AccessNode $node, array $input, string $userName, bool $csv): string
    {
        Gate::authorize('account.financial-accounts.list', $node);
        Gate::authorize('account.financial-accounts.export', $node);
        $balance = Gate::allows('account.financial-balances.view', $node);
        $context = $this->findContext->require($node->accountId);
        $period = StatementFilterData::fromInput($input, $context->today);
        $inactive = ($input['inactive'] ?? '') === '1';
        $type = is_numeric($input['type'] ?? null) ? (int) $input['type'] : null;
        $found = $this->list->execute($context, $period->from, $period->to, $inactive, $balance, $type);

        $groups = [];
        foreach (ListFinancialAccountsQuery::groups() as ['key' => $key, 'label' => $label]) {
            $rows = array_values(array_filter($found['accounts'], static fn (array $account): bool => $account['group'] === $key));
            if ($rows !== []) {
                $payable = in_array($key, ['card_payable', 'check_payable'], true);
                $groups[] = [
                    'label' => $label,
                    'total' => $found['totals'] === null ? null : self::shown($found['totals'][$key], $payable),
                    'rows' => array_map(static fn (array $account): array => self::row($account, $payable), $rows),
                ];
            }
        }
        $typeName = $type === null ? null : (string) ($found['accounts'][0]['type'] ?? '');
        $content = $csv ? $this->csv->render($groups, $period, $balance) : $this->pdf->render(
            $this->identity->execute($node->accountId),
            $groups,
            $period,
            $inactive,
            $typeName,
            $balance,
            $userName,
        );
        AuditLog::record(
            'company',
            $context->companyId,
            $node->accountId,
            'exported',
            'Contas financeiras ('.($csv ? 'csv' : 'pdf').')',
            companyId: $context->companyId,
        );

        return $content;
    }

    /**
     * @param  array<string,mixed>  $account
     * @return array{name:string,type:string,bank:string,plan:string,active:bool,credits:?Money,debits:?Money,closing:?Money,balance:?Money}
     */
    private static function row(array $account, bool $payable): array
    {
        $digit = static fn (string $key): string => $account[$key]
            .(filled($account[$key.'_digit']) ? '-'.$account[$key.'_digit'] : '');
        $visible = $account['balance_visible'];

        return [
            'name' => $account['name'], 'type' => $account['type'], 'plan' => (string) $account['plan'], 'active' => $account['active'],
            'bank' => implode(', ', array_filter([
                $account['bank'], filled($account['branch']) ? 'Ag. '.$digit('branch') : null,
                filled($account['number']) ? 'Conta '.$digit('number') : null,
            ])) ?: (string) $account['purpose'],
            'credits' => $visible ? Money::of($account['credits']) : null,
            'debits' => $visible ? self::shown($account['debits'], true) : null,
            'closing' => $visible ? self::shown($account['closing'], $payable) : null,
            'balance' => $visible ? self::shown($account['balance'], $payable) : null,
        ];
    }

    /** O cartão e o cheque a pagar guardam a dívida negativa; no papel, como na tela, ela aparece como valor a pagar. */
    private static function shown(string $value, bool $inverted): Money
    {
        $money = Money::of($value);

        return $inverted ? Money::zero()->minus($money) : $money;
    }
}
