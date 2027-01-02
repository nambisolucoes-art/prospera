import { useEffect, useState } from 'react';
import ActionMenu from '@/components/ActionMenu/ActionMenu';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import CollapsePanel from '@/components/CollapsePanel/CollapsePanel';
import DatePicker from '@/components/DatePicker/DatePicker';
import ExportActions from '@/components/ExportActions/ExportActions';
import MainTable from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import SelectControl from '@/components/SelectControl/SelectControl';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useMediaQuery } from '@/hooks/useMediaQuery';
import { ApiError, apiRequest } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import { warn } from '@/utils/toast';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import DueDate from '@/app/modules/finance/shared/DueDate';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import BillCards from './BillCards';
import BillDialog from './BillDialog';
import CardName from './CardName';
import ChargeDialog from './ChargeDialog';
import UndoInvoiceDialog from './UndoInvoiceDialog';
import { finishBilling, restoredSelection, startBilling, type ChargeSelection } from './billingDraft';
import { billsPath, chargeLabel, type BillsPage, type ChargeRow, type PreparedBill } from './CorporateCard.types';
import '@/app/modules/finance/entries/Entries.css';
import '@/app/modules/finance/cards/Cards.css';

type Dialog = { mode: 'charge'; row: ChargeRow & { purchase_id: number } } | { mode: 'bill' | 'undo'; id: number };

const origin = (row: ChargeRow) => row.remainder ? '' : row.credit ? 'Crédito' : `${row.sequence}/${row.installments}`;

function RowStatus({ row }: { row: ChargeRow }) {
  const [label, tone] = chargeLabel(row.status, row.credit);
  return <TableLabel tone={tone}>{label}</TableLabel>;
}

function CardBills({ rows, remainders, filters, open_count: openCount, limit, export_limit: exportLimit, bills, cards, abilities }: Exclude<BillsPage, { pending: true }>) {
  const resolve = useContextUrl();
  const { url, navigate, props: { auth } } = useApiPage();
  const writable = auth.inspection_mode !== 'read-only';
  const { query, setQuery, submit, apply } = useMainTableFilters(billsPath, filters.search);
  const [dialog, setDialog] = useState<Dialog>();
  // Na menor largura, o valor vai para junto do fornecedor.
  const narrow = useMediaQuery('(max-width: 360px)');
  const card = cards.find(({ value }) => value === filters.card);
  const active = [filters.due, filters.reference, filters.from, filters.to, !['', 'due'].includes(filters.date_type)].filter(Boolean).length;
  const canInvoice = writable && abilities.close;
  // O que sobrou de uma fatura antiga, paga a menor, abre a lista. A paginação conta só as compras.
  const lines = rows.current_page === 1 ? [...remainders, ...rows.data] : rows.data;

  // A seleção vale para o filtro em que foi feita e atravessa as páginas dele.
  const scope = JSON.stringify(filters);
  const [chosen, setChosen] = useState<ChargeSelection>(() => restoredSelection(scope) ?? { scope, rows: [], all: false });
  const [preparing, setPreparing] = useState(false);
  // Retomada a seleção de quem desistiu de faturar, ela não volta outra vez.
  useEffect(finishBilling, []);
  const selected = chosen.scope === scope ? chosen : { scope, rows: [], all: false };
  const picked = selected.all ? lines.filter(({ open }) => open) : selected.rows;
  const count = selected.all ? openCount : picked.length;
  const checked = (row: ChargeRow) => picked.some(({ id }) => id === row.id);
  const choose = (next: ChargeRow[]) => setChosen({ scope, rows: next, all: false });
  const without = (gone: ChargeRow[]) => picked.filter(({ id }) => !gone.some((row) => row.id === id));
  const pageOpen = lines.filter(({ open }) => open);
  // Marcar todos pula o estornado e o reembolsado, que não se faturam. Marcados um a um, servem às Ações.
  const markable = lines.filter(({ open, bill_id: bill }) => open || bill !== null);
  const close = () => setDialog(undefined);
  const saved = async () => {
    choose([]);
    await navigate(url, { replace: true, preserveScroll: true });
  };

  // Confere a seleção no servidor e leva para a ficha de Contas a pagar. Nada é gravado até salvar lá.
  async function invoice() {
    if (!card) return warn('Selecione o cartão que deseja faturar.');
    if (!count) return warn('Selecione pelo menos um registro para faturar.');
    if (picked.some(({ remainder }) => remainder)) return warn('O restante de uma fatura antiga não é faturado sozinho. Use Ações, Desfazer faturamento, e fature as compras de novo.');
    if (picked.some(({ open, bill_id: bill }) => !open && bill !== null)) return warn('Foram selecionados registros já faturados. Desmarque para continuar.');
    if (picked.some(({ open }) => !open)) return warn('Foram selecionados registros estornados ou reembolsados. Desmarque para continuar.');
    if (!selected.all && picked.some(({ credit }) => credit) && picked.every(({ credit }) => credit)) return warn('Selecione ao menos uma compra. O crédito só abate compras.');
    if (count > limit) return warn(`Selecione até ${limit} registros por vez.`);
    setPreparing(true);
    try {
      const bill = await apiRequest<PreparedBill>(resolve(`${billsPath}/preparar`), {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(selected.all ? filters : { card: filters.card, charges: picked.map(({ id }) => id) }),
      });
      startBilling({ bill, origin: url, selection: selected });
      if (!await navigate('@/financeiro/contas-a-pagar')) finishBilling();
    } catch (error) {
      warn(error instanceof ApiError ? Object.values(error.errors)[0] ?? error.message : 'Não foi possível preparar o faturamento. Tente de novo.');
    } finally {
      setPreparing(false);
    }
  }

  // Ver e desfazer valem para a fatura inteira das linhas marcadas.
  function onBill(mode: 'bill' | 'undo') {
    if (!picked.length) return warn(`Selecione um registro da fatura que deseja ${mode === 'bill' ? 'ver' : 'desfazer'}.`);
    if (picked.some(({ bill_id: bill }) => bill === null)) return warn('Foram selecionados registros que ainda não foram faturados.');
    if (picked.some(({ bill_id: bill }) => bill !== picked[0].bill_id)) return warn('Selecione registros de uma só fatura.');
    setDialog({ mode, id: picked[0].bill_id! });
  }

  const menu = abilities.view ? [
    { label: 'Ver fatura', onSelect: () => onBill('bill') },
    ...(writable && abilities.reopen ? [{ label: 'Desfazer faturamento', onSelect: () => onBill('undo') }] : []),
  ] : [];

  const inform = (row: ChargeRow) => setDialog(row.purchase_id === null ? { mode: 'bill', id: row.bill_id! } : { mode: 'charge', row: { ...row, purchase_id: row.purchase_id } });

  // Dois cliques abrem o título. Sem acesso a ele, abrem a informação da compra.
  function openRow(row: ChargeRow) {
    if (row.installment_id && auth.permissions.includes('account.payables.view')) void navigate(resolve(`@/financeiro/contas-a-pagar?parcela=${row.installment_id}`));
    else if (abilities.view) inform(row);
  }

  const address = (format: string) => resolve(`${billsPath}/exportar/${format}?${new URLSearchParams(filters)}`);

  return <ModuleLayout tenant title="Cartões a pagar" records="list">
    <MainTable label="Cartões a pagar" preferenceKey="card-charges" page={rows} rows={lines} totalNote={remainders.length ? `e ${remainders.length} ${remainders.length === 1 ? 'restante' : 'restantes'} de fatura` : undefined} rowKey={(row) => row.id} onRowOpen={openRow}
      empty={card ? 'Nenhum registro encontrado.' : 'Selecione o cartão para ver as faturas.'}
      filters={<>
        <SelectControl id="card-bills-card" label="Cartão" searchable value={filters.card} onChange={(next) => apply({ card: next, reference: '' })}
          options={[{ value: '', label: 'Selecione o cartão' }, ...cards]} />
        <MainTableSearch label="Buscar cartões a pagar" placeholder="Fornecedor, recibo, documento ou fatura" value={query} onChange={setQuery} onSubmit={submit} maxLength={120} />
        <SelectControl id="card-bills-status" label="Situação" value={filters.status} onChange={(status) => apply({ status })} options={[
          { value: '', label: 'Todos' }, { value: 'open', label: 'Em aberto' }, { value: 'billed', label: 'Faturados' },
          { value: 'credit', label: 'Créditos' }, { value: 'cancelled', label: 'Estornados' },
        ]} />
      </>}
      moreFilters={<CollapsePanel title="Mais filtros" defaultOpen={active > 0} tourTarget="business-more-filters"
        summary={active > 0 && <small>{active === 1 ? '1 em uso' : `${active} em uso`}</small>}><div className="entry-filters">
        <SelectControl id="card-bills-due" label="Prazo" value={filters.due} onChange={(due) => apply({ due })}
          options={[{ value: '', label: 'Vencidas e a vencer' }, { value: 'overdue', label: 'Só vencidas' }, { value: 'upcoming', label: 'Só a vencer' }]} />
        <DatePicker id="card-bills-reference" month label="Fatura" placeholder="Mês da fatura" value={filters.reference} onChange={(reference) => apply({ reference })} />
        <SelectControl id="card-bills-date" label="Data de" value={filters.date_type} onChange={(date_type) => apply({ date_type })} options={[
          { value: 'due', label: 'Por vencimento' }, { value: 'closing', label: 'Por fechamento' }, { value: 'purchase', label: 'Por compra' },
        ]} />
        <PeriodFilter id="card-bills" from={filters.from} to={filters.to} onChange={apply} />
      </div></CollapsePanel>}
      overview={card && bills.length > 0 && <BillCards card={card.value} bills={bills} selected={filters.reference} onSelect={(reference) => apply({ reference })} />}
      toolbarActions={<>
        {canInvoice && !selected.all && pageOpen.length > 0 && pageOpen.every(checked) && openCount > count && openCount <= limit
          && <Button className="business-list__toolbar-action" tone="white" onClick={() => setChosen({ scope, rows: [], all: true })}>Selecionar todos ({openCount})</Button>}
        {card && abilities.export && rows.total + remainders.length > 0 && <ExportActions tourTarget="card-bills-export" pdf={[{ label: 'PDF', href: address('pdf') }]} csv={address('csv')}
          fileName="cartoes-a-pagar.csv" total={rows.total + remainders.length} limits={{ pdf: exportLimit, csv: exportLimit }} onFailure={(message) => { if (message) warn(message); }} />}
      </>}
      rowActions={menu.length > 0 && <ActionMenu actions={menu} />}
      mainAction={canInvoice && <Button className="business-list__create" tone="success" labelIconClass="fa fa-money" loading={preparing} disabled={preparing} onClick={() => void invoice()}>
        Faturar{count > 0 && ` (${count})`}</Button>}
      columns={[
        ...(menu.length || canInvoice ? [{
          id: 'select', label: 'Selecionar', width: 44, compactWidth: 38, locked: true,
          heading: <ChoiceControl type="checkbox" tone="primary" single id="card-bills-all" aria-label="Selecionar os registros desta página" disabled={!markable.length}
            checked={markable.length > 0 && markable.every(checked)} onChange={(on) => choose([...without(lines), ...(on ? markable : [])])} />,
          render: (row: ChargeRow) => <ChoiceControl type="checkbox" tone="primary" single id={`card-charge-${row.id}`} aria-label={`Selecionar ${origin(row)} de ${row.supplier}`}
            checked={checked(row)} onChange={(on) => {
              if (selected.all) warn('A seleção ficou só com os registros desta página.');
              choose([...without([row]), ...(on ? [row] : [])]);
            }} />,
        }] : []),
        { id: 'purchased', label: 'Compra', width: 104, hideBelow: 620, fixed: true, render: (row) => formatDate(row.purchased_on) },
        { id: 'supplier', label: 'Fornecedor', width: 210, compact: true, compactWidth: 96, render: (row) => <><span title={row.supplier ?? undefined}>{row.supplier}</span>
          <small className="compact-note">{narrow && `${formatMoney(row.amount)}, `}{origin(row) && `${origin(row)}, `}vence <DueDate on={row.due_on} late={row.overdue} /> <RowStatus row={row} /></small></> },
        { id: 'installment', label: 'Parcela', width: 88, hideBelow: 760, fixed: true, render: origin },
        { id: 'receipt', label: 'Recibo', width: 110, hideBelow: 1250, render: (row) => row.receipt ?? '' },
        { id: 'closing', label: 'Fechamento', width: 118, hideBelow: 1000, fixed: true, render: (row) => formatDate(row.closed_on ?? row.closing_on) },
        { id: 'due', label: 'Vencimento', width: 114, hideBelow: 700, fixed: true, render: (row) => <DueDate on={row.due_on} late={row.overdue} /> },
        { id: 'billed', label: 'Faturado em', width: 118, hideBelow: 1150, fixed: true, render: (row) => row.billed_on && formatDate(row.billed_on) },
        { id: 'bill', label: 'Título da fatura', width: 180, hideBelow: 900, render: (row) => <span title={row.bill_title ?? undefined}>{row.bill_title}</span> },
        { id: 'card', label: 'Cartão', width: 170, optional: true, render: (row) => <CardName name={row.card} /> },
        { id: 'entry', label: 'Lançamento', width: 110, optional: true, render: (row) => row.entry_number ?? '' },
        { id: 'amount', label: 'Valor', width: 115, compact: !narrow, compactWidth: 92, fixed: true, render: (row) => formatMoney(row.amount) },
        { id: 'status', label: 'Situação', width: 122, fixed: true, render: (row) => <RowStatus row={row} /> },
        { id: 'actions', label: 'Ações', width: 72, compactWidth: 56, locked: true, render: (row) => <div className="business-list__actions">
          {abilities.view && <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-info" title="Visualizar" aria-haspopup="dialog" aria-label={`Abrir ${origin(row)} de ${row.supplier}`}
            onClick={() => inform(row)} />}
        </div> },
      ]} />
    {dialog?.mode === 'bill' && <BillDialog id={dialog.id} onClose={close} />}
    {dialog?.mode === 'undo' && <UndoInvoiceDialog id={dialog.id} onClose={close} onSaved={saved} />}
    {dialog?.mode === 'charge' && <ChargeDialog row={dialog.row} onClose={close} />}
  </ModuleLayout>;
}

export default function CardBillsScreen(props: BillsPage) {
  return props.pending ? <FinancePending title="Cartões a pagar" /> : <CardBills {...props} />;
}
