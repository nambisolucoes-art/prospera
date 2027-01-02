import { useState } from 'react';
import CardBox from '@/components/CardBox/CardBox';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import ExportActions from '@/components/ExportActions/ExportActions';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Overview, { percentOf } from '@/components/Overview/Overview';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import SelectControl from '@/components/SelectControl/SelectControl';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useApiPage } from '@/hooks/useApiPage';
import { apiRequest } from '@/utils/apiRequest';
import { addDays, formatDate } from '@/utils/businessDates';
import { formatMoney, fromCents, toCents } from '@/utils/money';
import { warn } from '@/utils/toast';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import MovementDetails from '@/app/modules/finance/movements/MovementDetails';
import type { MovementRow } from '@/app/modules/finance/movements/Movement.types';
import BillDialog from '@/app/modules/finance/corporate/BillDialog';
import { billsPath } from '@/app/modules/finance/corporate/CorporateCard.types';
import DepositDialog from '@/app/modules/finance/cards/DepositDialog';
import { receivableName, receivablesPath, type Deposit } from '@/app/modules/finance/cards/CardClearing.types';
import type { StatementLine, StatementPage, StatementPart } from './Statement.types';
import StatementTree from './StatementTree';
import '@/components/MainTable/MainTable.css';

type BillPart = { id: number; card: string; reference: string; due_on: string; amount: string };
const between = ['transfer', 'balance_entry', 'opening_balance', 'adjustment'];
const wording: Record<string, [string, string, string]> = {
  card_receivable: ['Vendido', 'Compensado', 'A receber'],
  card_payable: ['Pagamentos e créditos', 'Compras e reembolsos', 'A pagar'],
};
const operationOf = (line: StatementLine) => line.original_id ?? line.operation_id;

function Statement({ rows, days, summary, accounts, filters, today, can_export: canExport, export_limit: limit }: Exclude<StatementPage, { pending: true }>) {
  const resolve = useContextUrl();
  const { apply } = useMainTableFilters('@/financeiro/extrato', '');
  const { url, navigate, props: { auth } } = useApiPage();
  const nature = accounts.find(({ value }) => value === filters.account)?.nature ?? '';
  const [credits, debits, balance] = wording[nature] ?? ['Total de créditos', 'Total de débitos', 'Saldo'];
  // O que a empresa deve ao cartão aparece positivo, como nas contas financeiras.
  const position = (value: string) => nature === 'card_payable' && toCents(value) !== 0 ? fromCents(-toCents(value)) : value;
  const [operation, setOperation] = useState<MovementRow>();
  const [deposit, setDeposit] = useState<number>();
  const [bill, setBill] = useState<number>();
  const [revision, setRevision] = useState(0);
  const seesBills = auth.permissions.includes('account.card-bills.view');
  const seesDeposits = auth.permissions.includes('account.card-receivables.view');
  const composed = (line: StatementLine) => (line.kind === 'card_clearing' && seesDeposits) || (line.kind === 'card_bill_payment' && seesBills);
  const reload = async () => { await navigate(url, { replace: true, preserveScroll: true }); setRevision((value) => value + 1); };

  // O estorno abre a operação original, que mostra os dois registros.
  const openMovement = (line: StatementLine) => apiRequest<MovementRow>(
    resolve(`@/financeiro/movimentacoes/${operationOf(line)}`)).then(setOperation, (error: Error) => warn(error.message));

  async function readParts(line: StatementLine): Promise<StatementPart[]> {
    const sign = toCents(line.amount) < 0 ? '-' : '';
    if (line.kind === 'card_clearing') {
      const { items, adjustments } = await apiRequest<Deposit>(resolve(`${receivablesPath}/depositos/${operationOf(line)}`));
      return [...items.map((item) => ({
        id: item.receivable_id, name: receivableName(item), amount: sign + item.net,
        note: [`Bruto ${formatMoney(item.gross)}`, `taxa ${formatMoney(item.fee)}`].join(', '),
      })), ...adjustments.map((row) => ({
        id: -row.receivable_id, name: `Estorno descontado, ${receivableName(row)}`, note: '', amount: sign ? row.amount : `-${row.amount}`,
      }))];
    }
    const { bills } = await apiRequest<{ bills: BillPart[] }>(resolve(`${billsPath}/pagamentos/${operationOf(line)}`));
    return bills.map((row) => ({
      id: row.id, bill: row.id, name: `Fatura ${row.reference}`, note: `${row.card}, vence em ${formatDate(row.due_on)}`, amount: sign + row.amount.replace('-', ''),
    }));
  }

  function opener(line: StatementLine) {
    if (line.kind === 'card_clearing') return seesDeposits ? () => setDeposit(operationOf(line)) : undefined;
    return between.includes(line.kind) ? () => void openMovement(line) : undefined;
  }

  const [into, out] = [toCents(summary.credits), Math.abs(toCents(summary.debits))];
  const address = (format: string) => resolve(`@/financeiro/extrato/${format}?${new URLSearchParams(filters)}`);

  return <ModuleLayout tenant title="Extrato" records="list">
    <CardBox className="business-list">
      <div className="business-list__filters" data-tour="business-filters">
        <SelectControl id="statement-account" label="Conta financeira" searchable value={filters.account} options={[{ value: '', label: 'Selecione a conta' }, ...accounts]}
          onChange={(account) => apply({ account })} />
        <PeriodFilter id="statement" from={filters.from} to={filters.to} onChange={apply} />
        <div className="statement__options">
          <ChoiceControl type="checkbox" tone="primary" inline id="statement-reversals" label="Exibir estornos"
            checked={filters.reversals === '1'} onChange={(checked) => apply({ reversals: checked ? '1' : '' })} />
          <ChoiceControl type="checkbox" tone="primary" inline id="statement-transfers" label="Só movimentações entre contas"
            checked={filters.transfers === '1'} onChange={(checked) => apply({ transfers: checked ? '1' : '' })} />
        </div>
      </div>
      <div className="business-list__panels"><Overview preferenceKey="financial-statement" cards={[
        { title: `${balance} anterior`, cents: toCents(position(summary.opening)), iconClass: 'md md-history', tone: 'info',
          progress: { label: 'Antes de', note: formatDate(filters.from), parts: [{ percent: 100, tone: 'info' }] } },
        { title: credits, cents: toCents(summary.credits), iconClass: 'md md-trending-up', tone: 'success',
          progress: { label: 'Do movimentado', parts: [{ percent: percentOf(into, into + out), tone: 'success' }] } },
        { title: debits, cents: toCents(summary.debits), iconClass: 'md md-trending-down', tone: 'danger',
          progress: { label: 'Do movimentado', parts: [{ percent: percentOf(out, into + out), tone: 'danger' }] } },
        { title: `${balance} final`, cents: toCents(position(summary.closing)), iconClass: 'md md-account-balance-wallet', tone: 'primary',
          progress: { label: 'Em', note: formatDate(filters.to), parts: [{ percent: 100, tone: 'primary' }] } },
      ]} /></div>
      <StatementTree selected={filters.account !== ''} key={`${filters.account}-${revision}`} rows={rows} days={days} summary={summary} balance={balance} real={filters.transfers === '1'} position={position} previous={addDays(filters.from, -1)}
        composed={composed} readParts={readParts} onBill={setBill} opener={opener}
        actions={canExport && summary.visible > 0 && <ExportActions tourTarget="statement-export" pdf={[{ label: 'Retrato', href: address('retrato') }, { label: 'Paisagem', href: address('paisagem') }]} csv={address('csv')}
          fileName="extrato.csv" total={summary.visible} limits={{ pdf: limit, csv: limit }} onFailure={(message) => { if (message) warn(message); }} />} />
    </CardBox>
    {bill && <BillDialog id={bill} onClose={() => setBill(undefined)} />}
    {deposit && <DepositDialog operation={deposit} onClose={() => setDeposit(undefined)} />}
    {operation && <MovementDetails row={operation} onClose={() => setOperation(undefined)} />}
  </ModuleLayout>;
}

export default function StatementScreen(props: StatementPage) {
  return props.pending ? <FinancePending title="Extrato" /> : <Statement {...props} />;
}
