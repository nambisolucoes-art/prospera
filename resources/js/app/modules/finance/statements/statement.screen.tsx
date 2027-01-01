import { Fragment, useState, type ComponentProps } from 'react';
import Link from '@/components/AppLink/AppLink';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import MainTablePagination from '@/components/MainTable/MainTablePagination';
import type { PageSummary } from '@/components/MainTable/MainTable';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import MaskedAmount from '@/components/MaskedAmount/MaskedAmount';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import SelectControl from '@/components/SelectControl/SelectControl';
import Table from '@/components/Table/Table';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useApiPage } from '@/hooks/useApiPage';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatMoney, fromCents, toCents } from '@/utils/money';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import MovementOperation from '@/app/modules/finance/movements/MovementOperation';
import BillDialog from '@/app/modules/finance/corporate/BillDialog';
import BillPaymentRows from '@/app/modules/finance/corporate/BillPaymentRows';
import DepositDialog from '@/app/modules/finance/cards/DepositDialog';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import './Statement.css';

type Line = {
  id: number; operation_id: number; original_id: number | null; date: string; kind: string; type: string; number: number; reversed_by: number | null;
  document: string | null; description: string | null; reason: string | null; user: string; registered_on: string | null;
  amount: string; balance: string; closes_day: boolean;
  origin: { direction: 'receivable' | 'payable'; installment_id: number } | null;
};
type Props = { pending: true } | {
  pending: false;
  rows: PageSummary & { data: Line[] };
  days: Record<string, { credits: string; debits: string; closing: string }>;
  summary: Record<'opening' | 'credits' | 'debits' | 'closing' | 'visible_total', string> & { hidden: number; visible: number };
  accounts: AccountOption[];
  filters: Record<'account' | 'from' | 'to' | 'reversals' | 'transfers', string>;
  can_export: boolean;
  today: string;
};
const between = ['transfer', 'opening_balance', 'adjustment'];
const wording: Record<string, [string, string, string]> = {
  card_receivable: ['Vendido', 'Compensado', 'A receber'],
  card_payable: ['Pagamentos e créditos', 'Compras e reembolsos', 'A pagar'],
};

function Statement({ rows, days, summary, accounts, filters, today, can_export: canExport }: Exclude<Props, { pending: true }>) {
  const resolve = useContextUrl();
  const { apply } = useMainTableFilters('@/financeiro/extrato', '');
  const nature = accounts.find(({ value }) => value === filters.account)?.nature ?? '';
  const [credits, debits, balance] = wording[nature] ?? ['Entradas', 'Saídas', 'Saldo'];
  // O que a empresa deve ao cartão aparece positivo, como nas contas financeiras.
  const position = (value: string) => nature === 'card_payable' && toCents(value) !== 0 ? fromCents(-toCents(value)) : value;
  const pdf = resolve('@/financeiro/extrato/pdf?' + new URLSearchParams(filters).toString());
  const { url, navigate, props: { auth } } = useApiPage();
  const [operation, setOperation] = useState<Omit<ComponentProps<typeof MovementOperation>, 'writable' | 'onClose'>>();
  // O estorno abre a operação original, que mostra os dois registros.
  const open = async (line: Line) => setOperation(await apiRequest(
    resolve(`@/financeiro/movimentacoes/${line.original_id ?? line.operation_id}`)));
  const [deposit, setDeposit] = useState<number>();
  const [bill, setBill] = useState<number>();
  const [expanded, setExpanded] = useState<number[]>([]);
  const bills = auth.permissions.includes('account.card-bills.view');
  const composed = auth.permissions.includes('account.card-receivables.view');
  const page = (number: number | undefined) => number ? () => apply({ page: String(number) }) : undefined;

  return <ModuleLayout tenant title="Extrato">
    <CardBox className="business-list statement" data-tour="statement">
      <div className="business-list__filters" data-tour="business-filters">
        <SelectControl id="statement-account" label="Conta" searchable value={filters.account} options={accounts}
          onChange={(account) => apply({ account })} />
        <PeriodFilter id="statement" from={filters.from} to={filters.to} onChange={apply} />
        {canExport && <Button tone="white" leftIconClass="fa fa-file-pdf-o" onClick={() => window.open(pdf, '_blank', 'noopener')}>PDF</Button>}
      </div>
      <div className="statement__options">
        <ChoiceControl type="checkbox" tone="primary" inline id="statement-reversals" label="Exibir estornos"
          checked={filters.reversals === '1'} onChange={(checked) => apply({ reversals: checked ? '1' : '' })} />
        <ChoiceControl type="checkbox" tone="primary" inline id="statement-transfers" label="Só movimentações entre contas"
          checked={filters.transfers === '1'} onChange={(checked) => apply({ transfers: checked ? '1' : '' })} />
      </div>
      <dl className="statement__summary" data-tour="statement-summary">
        <div><dt>{balance} anterior</dt><dd><MaskedAmount value={position(summary.opening)} /></dd></div>
        <div><dt>{credits}</dt><dd><MaskedAmount value={summary.credits} signed /></dd></div>
        <div><dt>{debits}</dt><dd><MaskedAmount value={summary.debits} signed /></dd></div>
        <div><dt>{balance} em {formatDate(filters.to)}</dt><dd><MaskedAmount value={position(summary.closing)} /></dd></div>
      </dl>
      {summary.hidden > 0 && <p className="statement__notice" role="status">
        {summary.hidden} {summary.hidden === 1 ? 'linha' : 'linhas'}
        {filters.transfers === '1' ? '' : ' de estorno'} {summary.hidden === 1 ? 'está oculta e entra' : 'estão ocultas e entram'} nos
        totais. As visíveis somam {formatMoney(summary.visible_total)}. O saldo é o real da conta.
      </p>}
      <div className="business-list__frame">
        <Table condensed headerTone="primary" aria-label="Extrato" className="statement__table">
          <thead><tr>
            <th scope="col">Documento</th><th scope="col">Descrição</th>
            <th scope="col" className="statement__amount">Valor</th><th scope="col" className="statement__amount">{balance}</th>
          </tr></thead>
          <tbody>
            {rows.data.length === 0 && <tr><td colSpan={4} className="business-list__empty">Nenhum movimento no período.</td></tr>}
            {rows.data.map((line, index) => {
              const starts = rows.data[index - 1]?.date !== line.date;
              const day = days[line.date];
              return <Fragment key={line.id}>
                {starts && <tr className="statement__day"><th scope="rowgroup" colSpan={4}>
                  {formatDate(line.date)}{index === 0 && rows.current_page > 1 ? ' (continuação)' : ''}
                </th></tr>}
                <tr>
                  <td>{line.document}</td>
                  <td>
                    {line.kind === 'card_bill_payment' && bills ? <button type="button" className="statement__origin" aria-expanded={expanded.includes(line.id)}
                      onClick={() => setExpanded(expanded.includes(line.id) ? expanded.filter((id) => id !== line.id) : [...expanded, line.id])}>
                      {line.type} {line.number} <i className={`fa ${expanded.includes(line.id) ? 'fa-chevron-up' : 'fa-chevron-down'}`} aria-hidden="true" /></button>
                      : line.kind === 'card_clearing' ? composed ? <button type="button" className="statement__origin" aria-haspopup="dialog"
                      onClick={() => setDeposit(line.original_id ?? line.operation_id)}>{line.type} {line.number}</button>
                      : <strong>{line.type} {line.number}</strong> : between.includes(line.kind) ? <button type="button" className="statement__origin" aria-haspopup="dialog"
                      onClick={() => void open(line)}>{line.type} {line.number}</button>
                      : line.origin && auth.permissions.includes(`account.${line.origin.direction}s.view`) ? <Link className="statement__origin"
                        href={resolve(`@/financeiro/${line.origin.direction === 'receivable' ? 'contas-a-receber' : 'contas-a-pagar'}?status=all&parcela=${line.origin.installment_id}`)}>
                        {line.type} {line.number}</Link> : <strong>{line.type} {line.number}</strong>}{line.description && <> {line.description}</>}
                    {(line.reason || line.registered_on || line.reversed_by) && <small>
                      {[line.reason && `Motivo: ${line.reason}`, line.reversed_by && `Estornada pela operação ${line.reversed_by}`,
                        line.registered_on && `Registrado em ${formatDate(line.registered_on)}`].filter(Boolean).join('. ')}
                    </small>}
                  </td>
                  <td className="statement__amount"><MaskedAmount value={line.amount} signed />
                    <small className="statement__running">{balance} <MaskedAmount value={position(line.balance)} /></small></td>
                  <td className="statement__amount"><MaskedAmount value={position(line.balance)} /></td>
                </tr>
                {line.kind === 'card_bill_payment' && bills && <BillPaymentRows operation={line.original_id ?? line.operation_id} open={expanded.includes(line.id)} onBill={setBill} />}
                {line.closes_day && day && <tr className="statement__closing"><td colSpan={4}>
                  {credits} <strong>{formatMoney(day.credits)}</strong> {debits} <strong>{formatMoney(day.debits)}</strong>
                  {' '}{balance} do dia <strong>{formatMoney(position(day.closing))}</strong>
                </td></tr>}
              </Fragment>;
            })}
          </tbody>
        </Table>
        <MainTablePagination total={rows.total} from={rows.from} to={rows.to} currentPage={rows.current_page}
          lastPage={rows.last_page} pageSize={rows.per_page} onPageSizeChange={(size) => apply({ per_page: size })}
          toPage={(number) => page(number)!}
          first={page(rows.prev_page_url ? 1 : undefined)} previous={page(rows.prev_page_url ? rows.current_page - 1 : undefined)}
          next={page(rows.next_page_url ? rows.current_page + 1 : undefined)} last={page(rows.next_page_url ? rows.last_page : undefined)} />
      </div>
    </CardBox>
    {bill && <BillDialog id={bill} accounts={accounts.filter((account) => ['cash', 'institution'].includes(account.nature))} today={today} onClose={() => setBill(undefined)}
      onSaved={() => navigate(url, { replace: true, preserveScroll: true })} />}
    {deposit && <DepositDialog operation={deposit} onClose={() => setDeposit(undefined)}
      onSaved={() => navigate(url, { replace: true, preserveScroll: true })} />}
    {operation && <MovementOperation {...operation} writable={auth.inspection_mode !== 'read-only'}
      onClose={() => setOperation(undefined)} />}
  </ModuleLayout>;
}

export default function StatementScreen(props: Props) {
  return props.pending ? <FinancePending title="Extrato" /> : <Statement {...props} />;
}
