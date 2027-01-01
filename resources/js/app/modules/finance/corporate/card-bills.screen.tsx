import { useState } from 'react';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import FormTable from '@/components/FormTable/FormTable';
import { Select } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import DatePicker from '@/components/DatePicker/DatePicker';
import MainTable from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Modal from '@/components/Modal/Modal';
import PageTabs from '@/components/PageTabs/PageTabs';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import SelectControl from '@/components/SelectControl/SelectControl';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useMediaQuery } from '@/hooks/useMediaQuery';
import { useContextUrl } from '@/hooks/useContextUrl';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, toCents } from '@/utils/money';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import BillDialog from './BillDialog';
import BillLabel from './BillLabel';
import CardName from './CardName';
import ChargeDialog from './ChargeDialog';
import CloseBillDialog from './CloseBillDialog';
import PayBillsDialog, { type BillToPay } from './PayBillsDialog';
import PurchaseOpeningDialog from './PurchaseOpeningDialog';
import { billsPath, chargeLabel, type BillRow, type BillsPage, type ChargeRow } from './CorporateCard.types';
import '@/app/modules/finance/entries/Entries.css';
import '@/app/modules/finance/cards/Cards.css';

type Page = Exclude<BillsPage, { pending: true }>;
type Dialog = { mode: 'close'; card: string; cycle?: string } | { mode: 'pay'; bills: BillToPay[] } | { mode: 'bill'; id: number }
  | { mode: 'charge'; row: ChargeRow } | { mode: 'opening' } | { mode: 'fee' };
type Actions = { writable: boolean; open: (dialog: Dialog) => void };

const payable = (row: BillRow) => row.id !== null && row.status !== 'reopened' && toCents(row.open) > 0;
const billName = (row: BillRow) => `${row.card}, ${row.reference ?? formatDate(row.closed_on)}`;

function Bills({ page, actions, round }: { page: Extract<Page, { view: 'bills' }>; actions: Actions; round: number }) {
  const { rows, filters, cards, abilities } = page;
  const { query, setQuery, submit, apply } = useMainTableFilters(billsPath, filters.search);
  const canPay = actions.writable && abilities.pay;
  const canClose = actions.writable && abilities.close;
  // A seleção atravessa as páginas do mesmo filtro e recomeça depois de cada pagamento ou estorno.
  const scope = JSON.stringify(filters) + round;
  const [chosen, setChosen] = useState<{ scope: string; bills: BillToPay[] }>({ scope, bills: [] });
  const bills = chosen.scope === scope ? chosen.bills : [];
  const selectable = rows.data.filter(payable);
  const checked = (row: BillRow) => bills.some(({ id }) => id === row.id);
  const choose = (next: BillToPay[]) => setChosen({ scope, bills: next });
  const without = (list: BillRow[]) => bills.filter(({ id }) => !list.some((row) => row.id === id));
  // Na menor largura, o valor vai para junto do cartão.
  const narrow = useMediaQuery('(max-width: 360px)');
  const amount = (row: BillRow) => formatMoney(row.id === null ? row.total : row.open);
  const view = (row: BillRow) => row.id !== null ? actions.open({ mode: 'bill', id: row.id })
    : apply({ view: 'charges', card: row.card_id, status: '', date_type: 'closing', from: row.closed_on, to: row.closed_on, search: '' });

  return <MainTable label="Faturas" preferenceKey="card-bills" page={rows} rows={rows.data} rowKey={(row) => row.key} empty="Nenhuma fatura encontrada."
    toolbarActions={actions.writable && <>
      {canPay && bills.length > 0 && <Button className="business-list__toolbar-action" tone="success" aria-haspopup="dialog"
        onClick={() => actions.open({ mode: 'pay', bills })}>Pagar ({bills.length}), {formatCents(bills.reduce((sum, { open }) => sum + toCents(open), 0))}</Button>}
      {bills.length > 0 && <Button className="business-list__toolbar-action" tone="white" aria-label="Limpar seleção" onClick={() => choose([])}>Limpar</Button>}
      {!bills.length && canClose && cards.length > 0 && <Button className="business-list__toolbar-action" tone="white" aria-haspopup="dialog"
        onClick={() => actions.open({ mode: 'close', card: filters.card })}>Fechar fatura</Button>}
      {!bills.length && <CommonActions page={page} actions={actions} />}
    </>}
    filters={<>
      <MainTableSearch label="Buscar faturas" placeholder="Cartão ou descrição" value={query} onChange={setQuery} onSubmit={submit} maxLength={120} />
      <SelectControl id="card-bills-status" label="Situação" value={filters.status} onChange={(status) => apply({ status })} options={[
        { value: '', label: 'A fechar e a pagar' }, { value: 'cycle', label: 'A fechar e ciclos abertos' }, { value: 'closed', label: 'Fechadas' }, { value: 'partial', label: 'Pagas em parte' },
        { value: 'overdue', label: 'Vencidas' }, { value: 'paid', label: 'Pagas' }, { value: 'reopened', label: 'Desfeitas' }, { value: 'all', label: 'Todas' },
      ]} />
      <SelectControl id="card-bills-card" label="Cartão" searchable value={filters.card} onChange={(card) => apply({ card })} options={[{ value: '', label: 'Todos os cartões' }, ...cards]} />
      <PeriodFilter id="card-bills" from={filters.from} to={filters.to} onChange={apply} />
    </>}
    columns={[
      ...(canPay ? [{
        id: 'select', label: 'Selecionar', width: 44, compactWidth: 38, locked: true,
        heading: <ChoiceControl type="checkbox" tone="primary" single id="card-bills-all" aria-label="Selecionar as faturas a pagar desta página" disabled={!selectable.length}
          checked={selectable.length > 0 && selectable.every(checked)} onChange={(on) => choose(on ? [...without(selectable), ...selectable as BillToPay[]] : without(selectable))} />,
        render: (row: BillRow) => payable(row) && <ChoiceControl type="checkbox" tone="primary" single id={`card-bill-${row.id}`} aria-label={`Selecionar fatura ${billName(row)}`}
          checked={checked(row)} onChange={(on) => choose(on ? [...bills, row as BillToPay] : without([row]))} />,
      }] : []),
      { id: 'due', label: 'Vencimento', width: 110, fixed: true, render: (row) => formatDate(row.due_on) },
      { id: 'card', label: 'Cartão', width: 220, compact: true, compactWidth: 96, render: (row) => <><CardName name={row.card} note={row.description} />
        <small className="compact-note">{narrow && <>{amount(row)}, </>}{row.reference && `${row.reference}, `}vence {formatDate(row.due_on)} <BillLabel row={row} /></small></> },
      { id: 'reference', label: 'Referência', width: 112, hideBelow: 700, render: (row) => row.reference ?? '' },
      { id: 'closed', label: 'Fechamento', width: 118, hideBelow: 900, fixed: true, render: (row) => formatDate(row.closed_on) },
      { id: 'items', label: 'Parcelas', width: 92, optional: true, fixed: true, render: (row) => row.items },
      { id: 'total', label: 'Total', width: 115, hideBelow: 760, fixed: true, align: 'end', render: (row) => formatMoney(row.total) },
      { id: 'paid', label: 'Pago', width: 110, hideBelow: 1150, fixed: true, align: 'end', render: (row) => row.id === null ? '' : formatMoney(row.paid) },
      { id: 'open', label: 'Falta pagar', width: 115, compact: !narrow, compactWidth: 92, fixed: true, align: 'end', render: amount },
      { id: 'status', label: 'Situação', width: 125, fixed: true, render: (row) => <BillLabel row={row} /> },
      { id: 'actions', label: 'Ações', width: 90, compactWidth: 80, locked: true, render: (row) => <div className="business-list__actions" data-tour="card-bill-actions">
        {canClose && row.status === 'to-close' && <Button tone="warning" iconOnly leftIconClass="fa fa-lock" title="Fechar fatura" aria-haspopup="dialog" aria-label={`Fechar fatura ${billName(row)}`}
          onClick={() => actions.open({ mode: 'close', card: row.card_id, cycle: row.closed_on })} />}
        {canPay && payable(row) && <Button tone="success" iconOnly leftIconClass="fa fa-money" title="Pagar" aria-haspopup="dialog" aria-label={`Pagar fatura ${billName(row)}`}
          onClick={() => actions.open({ mode: 'pay', bills: [row as BillToPay] })} />}
        {(abilities.view || row.id === null) && <Button tone="primary" iconOnly rowEdit leftIconClass={row.id === null ? 'fa fa-list' : 'fa fa-info'} title={row.id === null ? 'Ver parcelas' : 'Visualizar'}
          aria-label={`Abrir ${row.id === null ? 'parcelas do ciclo' : 'fatura'} ${billName(row)}`} onClick={() => view(row)} />}
      </div> },
    ]} />;
}

function Charges({ page, actions }: { page: Extract<Page, { view: 'charges' }>; actions: Actions }) {
  const { rows, filters, cards, abilities } = page;
  const { query, setQuery, submit, apply } = useMainTableFilters(billsPath, filters.search);
  const status = (row: ChargeRow) => <TableLabel tone={chargeLabel(row.status, row.credit)[1]}>{chargeLabel(row.status, row.credit)[0]}</TableLabel>;
  const origin = (row: ChargeRow) => row.credit ? 'Crédito' : `${row.sequence}/${row.installments}`;
  return <MainTable label="Parcelas" preferenceKey="card-charges" page={rows} rows={rows.data} rowKey={(row) => row.id} empty="Nenhuma parcela encontrada."
    toolbarActions={actions.writable && <CommonActions page={page} actions={actions} />}
    filters={<>
      <MainTableSearch label="Buscar parcelas" placeholder="Fornecedor, recibo, documento ou lançamento" value={query} onChange={setQuery} onSubmit={submit} maxLength={120} />
      <SelectControl id="card-charges-status" label="Situação" value={filters.status} onChange={(value) => apply({ status: value })} options={[
        { value: '', label: 'A pagar' }, { value: 'planned', label: 'Ciclos abertos' }, { value: 'unbilled', label: 'A fechar' }, { value: 'billed', label: 'Faturadas' },
        { value: 'paid', label: 'Pagas' }, { value: 'credit', label: 'Créditos' }, { value: 'cancelled', label: 'Canceladas' }, { value: 'all', label: 'Todas' },
      ]} />
      <SelectControl id="card-charges-card" label="Cartão" searchable value={filters.card} onChange={(card) => apply({ card })} options={[{ value: '', label: 'Todos os cartões' }, ...cards]} />
      <SelectControl id="card-charges-date" label="Data de" value={filters.date_type} onChange={(date_type) => apply({ date_type })} options={[
        { value: 'due', label: 'Por vencimento' }, { value: 'closing', label: 'Por fechamento' }, { value: 'purchase', label: 'Por compra' },
      ]} />
      <PeriodFilter id="card-charges" from={filters.from} to={filters.to} onChange={apply} />
      <div className="bill-month"><DatePicker id="card-charges-reference" month label="Mês da fatura" placeholder="Mês da fatura" value={filters.reference} onChange={(reference) => apply({ reference })} /></div>
    </>}
    columns={[
      { id: 'due', label: 'Vencimento', width: 110, fixed: true, render: (row) => formatDate(row.due_on) },
      { id: 'supplier', label: 'Fornecedor', width: 200, compact: true, compactWidth: 96, render: (row) => <><span title={row.supplier ?? undefined}>{row.supplier}</span>
        <small className="compact-note">{row.card}, {origin(row)}, vence {formatDate(row.due_on)} {status(row)}</small></> },
      { id: 'installment', label: 'Parcela', width: 92, hideBelow: 620, fixed: true, render: origin },
      { id: 'card', label: 'Cartão', width: 170, hideBelow: 800, render: (row) => <CardName name={row.card} /> },
      { id: 'purchased', label: 'Compra', width: 100, hideBelow: 1000, fixed: true, render: (row) => formatDate(row.purchased_on) },
      { id: 'closing', label: 'Fechamento', width: 118, hideBelow: 1100, fixed: true, render: (row) => formatDate(row.closed_on ?? row.closing_on) },
      { id: 'bill', label: 'Fatura', width: 90, hideBelow: 1100, render: (row) => row.bill ?? '' },
      { id: 'receipt', label: 'Recibo', width: 110, optional: true, render: (row) => row.receipt ?? '' },
      { id: 'entry', label: 'Lançamento', width: 110, optional: true, render: (row) => row.entry_number ?? '' },
      { id: 'amount', label: 'Valor', width: 115, compact: true, compactWidth: 92, fixed: true, align: 'end', render: (row) => <>{formatMoney(row.amount)}
        {toCents(row.cancelled) > 0 && <small className="entry-marks">Era {formatMoney(row.original)}</small>}</> },
      { id: 'status', label: 'Situação', width: 115, fixed: true, render: status },
      ...(abilities.view ? [{ id: 'actions', label: 'Ações', width: 74, compactWidth: 60, locked: true, render: (row: ChargeRow) => <div className="business-list__actions">
        <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-info" title="Visualizar" aria-haspopup="dialog" aria-label={`Abrir ${origin(row)} de ${row.supplier}`}
          onClick={() => actions.open({ mode: 'charge', row })} /></div> }] : []),
    ]} />;
}

function CommonActions({ page, actions }: { page: Page; actions: Actions }) {
  const { props: { auth } } = useApiPage();
  const charging = auth.permissions.includes('account.payables.create') && auth.permissions.includes('account.payables.settle');
  if (!page.cards.some(({ active }) => active)) return null;
  return <>
    {charging && <Button className="business-list__toolbar-action" tone="white" aria-haspopup="dialog" title="Juros, anuidade e outras cobranças do cartão"
      onClick={() => actions.open({ mode: 'fee' })}>Lançar encargo</Button>}
    {page.abilities.import && <Button className="business-list__toolbar-action" tone="white" aria-haspopup="dialog" onClick={() => actions.open({ mode: 'opening' })}>Compras anteriores</Button>}
  </>;
}

function CardBills(page: Page) {
  const resolve = useContextUrl();
  const { url, navigate, props: { auth } } = useApiPage();
  const writable = auth.inspection_mode !== 'read-only';
  // Volta do lançamento de um encargo: a conferência reabre onde parou.
  const [dialog, setDialog] = useState<Dialog | undefined>(() => {
    const values = new URLSearchParams(url.split('?')[1]);
    const [card, cycle] = [values.get('conferir') ?? '', values.get('ciclo') ?? ''];
    return writable && page.abilities.close && page.cards.some(({ value }) => value === card) && /^\d{4}-\d{2}-\d{2}$/.test(cycle) ? { mode: 'close', card, cycle } : undefined;
  });
  const [round, setRound] = useState(0);
  const active = page.cards.filter((card) => card.active);
  const [feeCard, setFeeCard] = useState('');
  const close = () => setDialog(undefined);
  const saved = () => {
    setRound((value) => value + 1);
    return navigate(url.includes('conferir=') ? billsPath : url, { replace: true, preserveScroll: true });
  };
  const charging = auth.permissions.includes('account.payables.create') && auth.permissions.includes('account.payables.settle');
  const charge = (card: string, bill = '') => void navigate(`@/financeiro/contas-a-pagar?encargo=${card}${bill}`);
  const actions: Actions = { writable, open: (next) => {
    if (next.mode !== 'fee') return setDialog(next);
    const only = active.find(({ value }) => value === page.filters.card) ?? (active.length === 1 ? active[0] : undefined);
    if (only) charge(only.value);
    else setDialog(next);
  } };
  const tabs = [{ href: resolve(`${billsPath}?card=${page.filters.card}`), label: 'Faturas' }, { href: resolve(`${billsPath}?view=charges&card=${page.filters.card}`), label: 'Parcelas' }];
  const sum = (key: 'billed' | 'unbilled' | 'planned' | 'total') => formatCents((page.totals ?? []).reduce((total, row) => total + toCents(row[key]), 0));
  const owed = (page.totals ?? []).filter(({ total }) => toCents(total) !== 0);

  return <ModuleLayout tenant title="Cartões a pagar">
    <PageTabs label="Cartões a pagar" items={tabs} activeHref={tabs[page.view === 'charges' ? 1 : 0].href} tourTarget="card-bills-tabs" />
    {page.view === 'charges' ? <Charges page={page} actions={actions} /> : <Bills page={page} actions={actions} round={round} />}
    {owed.length > 0 && <CardBox className="bill-totals"><FormTable label="A pagar por cartão" title="A pagar por cartão" columnCount={5} header={<>
      <th scope="col">Cartão</th><th scope="col" className="entry-cell--end entry-cell--wide">Em faturas fechadas</th><th scope="col" className="entry-cell--end entry-cell--wide">A fechar</th>
      <th scope="col" className="entry-cell--end entry-cell--wide">Ciclos abertos</th><th scope="col" className="entry-cell--end">Total</th>
    </>}>
      {owed.map((row) => <tr key={row.id}><td>{row.card}</td><td className="entry-cell--end entry-cell--wide">{formatMoney(row.billed)}</td>
        <td className="entry-cell--end entry-cell--wide">{formatMoney(row.unbilled)}</td><td className="entry-cell--end entry-cell--wide">{formatMoney(row.planned)}</td>
        <td className="entry-cell--end">{formatMoney(row.total)}</td></tr>)}
      {owed.length > 1 && <tr className="bill-totals__sum"><td>Todos</td><td className="entry-cell--end entry-cell--wide">{sum('billed')}</td>
        <td className="entry-cell--end entry-cell--wide">{sum('unbilled')}</td><td className="entry-cell--end entry-cell--wide">{sum('planned')}</td><td className="entry-cell--end">{sum('total')}</td></tr>}
    </FormTable></CardBox>}
    {dialog?.mode === 'close' && <CloseBillDialog card={dialog.card} cycle={dialog.cycle} cards={page.cards} today={page.today} onClose={close} onSaved={saved}
      onCharge={charging && page.cards.find(({ value }) => value === dialog.card)?.active !== false ? charge : undefined} />}
    {dialog?.mode === 'pay' && <PayBillsDialog bills={dialog.bills} accounts={page.accounts} account={suggestedAccount(page, dialog.bills)} today={page.today} onClose={close} onSaved={saved} />}
    {dialog?.mode === 'bill' && <BillDialog id={dialog.id} accounts={page.accounts} today={page.today} onClose={close} onSaved={saved} />}
    {dialog?.mode === 'charge' && <ChargeDialog row={dialog.row} accounts={page.accounts} today={page.today} abilities={page.abilities} writable={writable}
      onBill={(id) => setDialog({ mode: 'bill', id })} onClose={close} onSaved={saved} />}
    {dialog?.mode === 'opening' && <PurchaseOpeningDialog cards={active} card={page.filters.card} today={page.today} onClose={close} onSaved={saved} />}
    {dialog?.mode === 'fee' && <Modal open bootstrap manageFocus form title="Lançar encargo do cartão" onClose={close}>
      <form className="business-form" noValidate onSubmit={(event) => { event.preventDefault(); if (feeCard) charge(feeCard); }}>
        <p>Juros, anuidade e outras cobranças são contas a pagar ao emissor, pagas no próprio cartão.</p>
        <Select label="Cartão" required value={feeCard} onChange={setFeeCard} options={[{ value: '', label: 'Selecione' }, ...active]} />
        <MainFormActions inline processing={false} onCancel={close} submit="Continuar" />
      </form>
    </Modal>}
  </ModuleLayout>;
}

// A conta cadastrada no cartão já vem escolhida quando todas as faturas pedem a mesma.
function suggestedAccount(page: Page, bills: BillToPay[]) {
  const accounts = new Set(bills.map((bill) => page.cards.find(({ value }) => value === bill.card_id)?.payment_account_id ?? ''));
  return accounts.size === 1 ? [...accounts][0] : undefined;
}

export default function CardBillsScreen(props: BillsPage) {
  return props.pending ? <FinancePending title="Cartões a pagar" /> : <CardBills {...props} />;
}
