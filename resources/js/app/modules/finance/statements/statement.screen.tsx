import { useState, type ReactNode } from 'react';
import Link from '@/components/AppLink/AppLink';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import ExportActions from '@/components/ExportActions/ExportActions';
import MainTable from '@/components/MainTable/MainTable';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import MaskedAmount from '@/components/MaskedAmount/MaskedAmount';
import Overview, { percentOf } from '@/components/Overview/Overview';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import RowToggle from '@/components/RowToggle/RowToggle';
import SelectControl from '@/components/SelectControl/SelectControl';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useApiPage } from '@/hooks/useApiPage';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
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
import type { StatementLine, StatementNode, StatementPage, StatementPart } from './Statement.types';
import './Statement.css';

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
  const [closed, setClosed] = useState<string[]>([]);
  const [opened, setOpened] = useState<number[]>([]);
  // Composição de cada operação já aberta. Um texto é a falha da leitura.
  const [parts, setParts] = useState<Record<number, StatementPart[] | string>>({});
  const seesBills = auth.permissions.includes('account.card-bills.view');
  const seesDeposits = auth.permissions.includes('account.card-receivables.view');
  const composed = (line: StatementLine) => (line.kind === 'card_clearing' && seesDeposits) || (line.kind === 'card_bill_payment' && seesBills);
  const reload = async () => { setParts({}); setOpened([]); await navigate(url, { replace: true, preserveScroll: true }); };

  // O estorno abre a operação original, que mostra os dois registros.
  const openMovement = (line: StatementLine) => apiRequest<MovementRow>(
    resolve(`@/financeiro/movimentacoes/${operationOf(line)}`)).then(setOperation, (error: Error) => warn(error.message));

  async function readParts(line: StatementLine): Promise<StatementPart[]> {
    const sign = toCents(line.amount) < 0 ? '-' : '';
    if (line.kind === 'card_clearing') {
      const { items } = await apiRequest<Deposit>(resolve(`${receivablesPath}/depositos/${operationOf(line)}`));
      return items.map((item) => ({
        id: item.receivable_id, name: receivableName(item), amount: sign + item.net,
        note: [`Bruto ${formatMoney(item.gross)}`, `taxa ${formatMoney(item.fee)}`, toCents(item.refund) > 0 && `devolução ${formatMoney(item.refund)}`].filter(Boolean).join(', '),
      }));
    }
    const { bills } = await apiRequest<{ bills: BillPart[] }>(resolve(`${billsPath}/pagamentos/${operationOf(line)}`));
    return bills.map((row) => ({
      id: row.id, bill: row.id, name: `Fatura ${row.reference}`, note: `${row.card}, vence em ${formatDate(row.due_on)}`, amount: sign + row.amount.replace('-', ''),
    }));
  }

  function toggleLine(line: StatementLine) {
    if (opened.includes(line.id)) return setOpened(opened.filter((id) => id !== line.id));
    setOpened([...opened, line.id]);
    if (Array.isArray(parts[line.id])) return;
    void readParts(line).then((found) => found, (error: Error) => error.message).then((found) => setParts((current) => ({ ...current, [line.id]: found })));
  }

  const dates = [...new Set(rows.data.map(({ date }) => date))];
  const nodes: StatementNode[] = dates.map((date, index) => ({
    level: 'day', key: date, date, day: days[date], continued: index === 0 && rows.data.filter((line) => line.date === date).length < days[date].count && rows.current_page > 1,
  }));
  const inside = (line: StatementLine): StatementNode[] => {
    if (!opened.includes(line.id)) return [];
    const found = parts[line.id];
    return Array.isArray(found) ? found.map((part) => ({ level: 'part', key: `${line.id}-${part.id}`, part }))
      : [{ level: 'note', key: `${line.id}-note`, text: found ?? 'Carregando...' }];
  };
  const branch = (node: StatementNode) => node.level !== 'day' || closed.includes(node.date) ? undefined
    : { rows: rows.data.filter((line) => line.date === node.date).flatMap((line): StatementNode[] => [{ level: 'line', key: String(line.id), line }, ...inside(line)]) };

  function origin(line: StatementLine): ReactNode {
    const name = `${line.type} ${line.number}`;
    const action = line.kind === 'card_clearing' ? seesDeposits && (() => setDeposit(operationOf(line)))
      : between.includes(line.kind) && (() => void openMovement(line));
    if (action) return <button type="button" className="statement__origin" aria-haspopup="dialog" onClick={action}>{name}</button>;
    if (!line.origin || !auth.permissions.includes(`account.${line.origin.direction}s.view`)) return <strong>{name}</strong>;
    return <Link className="statement__origin" href={resolve(`@/financeiro/${line.origin.direction === 'receivable' ? 'contas-a-receber' : 'contas-a-pagar'}?status=all&parcela=${line.origin.installment_id}`)}>{name}</Link>;
  }

  function description(node: StatementNode): ReactNode {
    if (node.level === 'day') return <><strong>{formatDate(node.date)}</strong>
      <small className="statement__note">{node.day.count} {node.day.count === 1 ? 'movimento' : 'movimentos'}{node.day.hidden > 0 && ` e ${node.day.hidden} ${node.day.hidden === 1 ? 'oculto' : 'ocultos'}`}{node.continued && ', continuação'}</small></>;
    if (node.level === 'note') return <span className="statement__part" role="status">{node.text}</span>;
    if (node.level === 'part') return <div className="statement__part">{node.part.bill ? <button type="button" className="statement__origin" aria-haspopup="dialog"
      onClick={() => setBill(node.part.bill)}>{node.part.name}</button> : node.part.name}<small className="statement__note">{node.part.note}</small></div>;
    const { line } = node;
    const notes = [line.reason && `Motivo: ${line.reason}`, line.reversed_by && `Estornada pela operação ${line.reversed_by}`,
      line.registered_on && `Registrado em ${formatDate(line.registered_on)}`].filter(Boolean).join('. ');
    // O nome já está na coluna Contraparte e só volta à descrição quando ela não cabe.
    const repeated = Boolean(line.counterparty && line.description?.startsWith(`${line.counterparty}, `));
    return <>{origin(line)}{line.description && <small className="statement__note" title={line.description}>{repeated ? <><span className="statement__party">{line.counterparty}, </span>{line.description.slice(line.counterparty!.length + 2)}</> : line.description}</small>}
      {notes && <small className="statement__note" title={notes}>{notes}</small>}</>;
  }

  const ofLine = (render: (line: StatementLine) => ReactNode) => (node: StatementNode) => node.level === 'line' ? render(node.line) : '';
  const [into, out] = [toCents(summary.credits), Math.abs(toCents(summary.debits))];
  const address = (format: string) => resolve(`@/financeiro/extrato/${format}?${new URLSearchParams(filters)}`);

  return <ModuleLayout tenant title="Extrato" records="list">
    <div className="statement"><MainTable label="Extrato" preferenceKey="financial-statement" page={rows} rows={nodes} rowKey={({ key }) => key} empty={summary.hidden > 0 ? 'Os movimentos deste período estão ocultos.' : 'Nenhum movimento no período.'}
      expandRow={branch} totalNote={summary.hidden > 0 ? `e ${summary.hidden} ${summary.hidden === 1 ? 'oculto, que conta' : 'ocultos, que contam'} no saldo` : undefined}
      filters={<>
        <SelectControl id="statement-account" label="Conta financeira" searchable value={filters.account} options={accounts}
          onChange={(account) => apply({ account })} />
        <PeriodFilter id="statement" from={filters.from} to={filters.to} onChange={apply} />
        <div className="statement__options">
          <ChoiceControl type="checkbox" tone="primary" inline id="statement-reversals" label="Exibir estornos"
            checked={filters.reversals === '1'} onChange={(checked) => apply({ reversals: checked ? '1' : '' })} />
          <ChoiceControl type="checkbox" tone="primary" inline id="statement-transfers" label="Só movimentações entre contas"
            checked={filters.transfers === '1'} onChange={(checked) => apply({ transfers: checked ? '1' : '' })} />
        </div>
      </>}
      overview={<Overview preferenceKey="financial-statement" cards={[
        { title: `${balance} anterior`, cents: toCents(position(summary.opening)), iconClass: 'md md-history', tone: 'info',
          progress: { label: 'Antes de', note: formatDate(filters.from), parts: [{ percent: 100, tone: 'info' }] } },
        { title: credits, cents: toCents(summary.credits), iconClass: 'md md-trending-up', tone: 'success',
          progress: { label: 'Do movimentado', parts: [{ percent: percentOf(into, into + out), tone: 'success' }] } },
        { title: debits, cents: toCents(summary.debits), iconClass: 'md md-trending-down', tone: 'danger',
          progress: { label: 'Do movimentado', parts: [{ percent: percentOf(out, into + out), tone: 'danger' }] } },
        { title: `${balance} final`, cents: toCents(position(summary.closing)), iconClass: 'md md-account-balance-wallet', tone: 'primary',
          progress: { label: 'Em', note: formatDate(filters.to), parts: [{ percent: 100, tone: 'primary' }] } },
      ]} details={summary.hidden > 0 ? [{ label: 'Soma do que está à mostra', value: formatMoney(summary.visible_total) }] : []} />}
      toolbarActions={canExport && summary.visible > 0 && <ExportActions tourTarget="statement-export" pdf={[{ label: 'Retrato', href: address('retrato') }, { label: 'Paisagem', href: address('paisagem') }]} csv={address('csv')}
        fileName="extrato.csv" total={summary.visible} limits={{ pdf: limit, csv: limit }} onFailure={(message) => { if (message) warn(message); }} />}
      columns={[
        { id: 'toggle', label: 'Expandir', width: 40, compactWidth: 32, locked: true,
          heading: dates.length > 0 && <RowToggle expanded={closed.length === 0} label="todos os dias" onToggle={() => setClosed(closed.length ? [] : dates)} />,
          render: (node) => node.level === 'day' ? <RowToggle expanded={!closed.includes(node.date)} label={formatDate(node.date)}
            onToggle={() => setClosed(closed.includes(node.date) ? closed.filter((date) => date !== node.date) : [...closed, node.date])} />
            : node.level === 'line' && composed(node.line) && <RowToggle expanded={opened.includes(node.line.id)} label={`${node.line.type} ${node.line.number}`} onToggle={() => toggleLine(node.line)} /> },
        { id: 'operation', label: 'Movimentação', width: 320, compact: true, compactWidth: 120, render: description },
        { id: 'counterparty', label: 'Contraparte', width: 190, hideBelow: 900, render: ofLine((line) => <span title={line.counterparty ?? undefined}>{line.counterparty}</span>) },
        { id: 'document', label: 'Documento', width: 120, hideBelow: 760, render: ofLine((line) => <span title={line.document ?? undefined}>{line.document}</span>) },
        { id: 'plan', label: 'Plano de contas', width: 170, optional: true, render: ofLine((line) => line.plan) },
        { id: 'user', label: 'Registrado por', width: 150, optional: true, render: ofLine((line) => line.user) },
        { id: 'amount', label: 'Valor', width: 140, compact: true, compactWidth: 118, fixed: true, render: (node) => node.level === 'day' ? <>
          {toCents(node.day.credits) !== 0 && <div><MaskedAmount value={node.day.credits} signed /></div>}
          {toCents(node.day.debits) !== 0 && <div><MaskedAmount value={node.day.debits} signed /></div>}
          <small className="compact-note">{balance} <b>{formatMoney(position(node.day.closing))}</b></small></>
          : node.level === 'line' ? <><MaskedAmount value={node.line.amount} signed /><small className="compact-note">{balance} {formatMoney(position(node.line.balance))}</small></>
            : node.level === 'part' && formatMoney(node.part.amount) },
        { id: 'balance', label: balance, width: 140, fixed: true, render: (node) => node.level === 'day' ? <><strong>{formatMoney(position(node.day.closing))}</strong>
          <small className="statement__note">{balance} do dia</small></> : node.level === 'line' && formatMoney(position(node.line.balance)) },
      ]} /></div>
    {bill && <BillDialog id={bill} accounts={accounts.filter((account) => ['cash', 'institution'].includes(account.nature))} today={today} onClose={() => setBill(undefined)}
      onSaved={reload} />}
    {deposit && <DepositDialog operation={deposit} onClose={() => setDeposit(undefined)} />}
    {operation && <MovementDetails row={operation} onClose={() => setOperation(undefined)} />}
  </ModuleLayout>;
}

export default function StatementScreen(props: StatementPage) {
  return props.pending ? <FinancePending title="Extrato" /> : <Statement {...props} />;
}
