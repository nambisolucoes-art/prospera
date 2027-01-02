import { useState } from 'react';
import ActionMenu from '@/components/ActionMenu/ActionMenu';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import CollapsePanel from '@/components/CollapsePanel/CollapsePanel';
import ExportActions from '@/components/ExportActions/ExportActions';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import MainTable from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Modal from '@/components/Modal/Modal';
import Overview, { percentOf } from '@/components/Overview/Overview';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import SelectControl from '@/components/SelectControl/SelectControl';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useMediaQuery } from '@/hooks/useMediaQuery';
import { formatDate } from '@/utils/businessDates';
import { formatMoney, toCents } from '@/utils/money';
import { warn } from '@/utils/toast';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import DueDate from '@/app/modules/finance/shared/DueDate';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import CheckDetailsDialog from './CheckDetailsDialog';
import CheckForm from './CheckForm';
import CheckOperationDialog from './CheckOperationDialog';
import { checkName, checksPath, checkTones, isLate, type CheckOperation, type CheckRow, type ChecksPage, type CheckStatus } from './Check.types';
import '@/app/modules/finance/entries/Entries.css';

type Dialog = { mode: 'view' | 'delete'; row: CheckRow } | { mode: 'operation'; operation: CheckOperation; rows: CheckRow[] };

const operations: { id: CheckOperation; label: string; verb: string }[] = [
  { id: 'deposit', label: 'Depositar', verb: 'depositar' }, { id: 'clear', label: 'Compensar', verb: 'compensar' },
  { id: 'transfer', label: 'Transferir', verb: 'transferir' }, { id: 'return', label: 'Devolver', verb: 'devolver' },
  { id: 'lose', label: 'Registrar perda', verb: 'registrar a perda' }, { id: 'reverse', label: 'Estornar', verb: 'estornar' },
];
const statuses: { value: '' | CheckStatus; label: string }[] = [
  { value: '', label: 'Todos' }, { value: 'registered', label: 'Cadastrados' }, { value: 'in_hand', label: 'Em carteira' },
  { value: 'deposited', label: 'Depositados' }, { value: 'endorsed', label: 'Repassados a fornecedor' }, { value: 'issued', label: 'Emitidos' },
  { value: 'cleared', label: 'Compensados' }, { value: 'returned', label: 'Devolvidos' }, { value: 'lost', label: 'Perdidos' },
];

function Checks({ rows, totals, filters, banks, accounts, today, limit, export_limit: exportLimit, abilities }: Exclude<ChecksPage, { pending: true }>) {
  const { url, navigate, props: { auth } } = useApiPage();
  const resolve = useContextUrl();
  const writable = auth.inspection_mode !== 'read-only';
  // Na menor largura, o valor vai para junto da contraparte.
  const narrow = useMediaQuery('(max-width: 360px)');
  const record = useRecordDetails();
  const { query, setQuery, submit, apply } = useMainTableFilters(checksPath, filters.search);
  const [dialog, setDialog] = useState<Dialog>();
  const close = () => setDialog(undefined);
  const active = [filters.kind, filters.bank_id, filters.account, filters.from, filters.to, !['', 'good_on'].includes(filters.date_by), filters.sort].filter(Boolean).length;
  const menu = writable ? operations.filter(({ id }) => auth.permissions.includes(`account.checks.${id}`)) : [];
  // A seleção vale para o filtro em que foi feita e atravessa as páginas dele.
  const scope = JSON.stringify(filters);
  const [chosen, setChosen] = useState<{ scope: string; rows: CheckRow[] }>({ scope, rows: [] });
  const picked = chosen.scope === scope ? chosen.rows : [];
  const checked = (row: CheckRow) => picked.some(({ id }) => id === row.id);
  const choose = (next: CheckRow[]) => setChosen({ scope, rows: next });
  const without = (gone: CheckRow[]) => picked.filter(({ id }) => !gone.some((row) => row.id === id));
  const saved = async () => {
    choose([]);
    await navigate(url, { replace: true, preserveScroll: true });
  };
  const address = (format: string) => `${resolve(`${checksPath}/exportar/${format}`)}?${new URLSearchParams(filters)}`;
  const cents = { in_hand: 0, deposited: 0, issued: 0, cleared: 0 };
  if (totals) for (const key of Object.keys(cents) as (keyof typeof cents)[]) cents[key] = toCents(totals[key].amount);
  const all = cents.in_hand + cents.deposited + cents.issued + cents.cleared;
  const card = (key: keyof typeof cents, title: string, iconClass: string, tone: 'info' | 'warning' | 'danger' | 'success') => ({
    title, cents: cents[key], iconClass, tone,
    progress: { label: 'Cheques', note: String(totals?.[key].count ?? 0), parts: [{ percent: percentOf(cents[key], all), tone }] },
  });

  // Nada é feito em parte: o que não serve é apontado, e a seleção continua como está.
  function start({ id, verb }: (typeof operations)[number]) {
    if (!picked.length) return warn(`Selecione pelo menos um cheque para ${verb}.`);
    if (picked.length > limit) return warn(`Selecione até ${limit} cheques por vez.`);
    const refused = picked.filter(({ actions }) => !actions.includes(id));
    if (refused.length) {
      const names = refused.slice(0, 3).map((row) => `${id === 'lose' ? 'do' : 'o'} ${checkName(row)} (${row.status_label})`).join('; ') + (refused.length > 3 ? ` e mais ${refused.length - 3}` : '');
      return warn(`Não é possível ${verb} ${names}. Desmarque para continuar.`);
    }
    setDialog({ mode: 'operation', operation: id, rows: picked });
  }

  return <ModuleLayout tenant title="Controle de cheques" records recordDetails={record.details} onCloseRecord={record.close}
    registration={writable && abilities.create ? { render: (done) => <CheckForm today={today} onClose={done} /> } : undefined}>
    <MainTable label="Controle de cheques" preferenceKey="financial-checks" page={rows} rows={rows.data} rowKey={(row) => row.id}
      empty="Nenhum cheque encontrado." onRowOpen={(row) => setDialog({ mode: 'view', row })}
      moreFilters={<CollapsePanel title="Mais filtros" defaultOpen={active > 0} tourTarget="business-more-filters"
        summary={active > 0 && <small>{active === 1 ? '1 em uso' : `${active} em uso`}</small>}><div className="entry-filters">
        <SelectControl id="checks-kind" label="Tipo" value={filters.kind} onChange={(kind) => apply({ kind })}
          options={[{ value: '', label: 'Todos os tipos' }, { value: 'third_party', label: 'De terceiro' }, { value: 'own', label: 'Próprio' }]} />
        <SelectControl id="checks-bank" label="Banco" searchable value={filters.bank_id} onChange={(bank_id) => apply({ bank_id })}
          options={[{ value: '', label: 'Todos os bancos' }, ...banks]} />
        <SelectControl id="checks-account" label="Conta atual" searchable value={filters.account} onChange={(account) => apply({ account })}
          options={[{ value: '', label: 'Todas as contas' }, ...accounts]} />
        <SelectControl id="checks-date" label="Data de" value={filters.date_by || 'good_on'} onChange={(date_by) => apply({ date_by })} options={[
          { value: 'good_on', label: 'Por bom para' }, { value: 'registered_on', label: 'Por cadastro' }, { value: 'status_on', label: 'Por situação' },
        ]} />
        <SelectControl id="checks-order" label="Ordem" value={filters.sort && `${filters.sort}:${filters.direction}`} onChange={(order) => {
          const [sort, direction = ''] = order.split(':');
          apply({ sort, direction });
        }} options={[
          { value: '', label: 'Cadastro mais recente' }, { value: 'good_on:asc', label: 'Bom para mais próximo' },
          { value: 'status_on:desc', label: 'Situação mais recente' }, { value: 'amount:desc', label: 'Maior valor' },
        ]} />
        <PeriodFilter id="checks" from={filters.from} to={filters.to} onChange={apply} />
      </div></CollapsePanel>}
      overview={totals && <Overview preferenceKey="financial-checks" cards={[
        card('in_hand', 'Em carteira', 'md md-account-balance-wallet', 'info'), card('deposited', 'Depositados', 'md md-account-balance', 'warning'),
        card('issued', 'Emitidos a compensar', 'md md-call-made', 'danger'), card('cleared', 'Compensados', 'md md-done-all', 'success'),
      ]} />}
      toolbarActions={abilities.export && rows.total > 0 && <ExportActions tourTarget="checks-export" csv={address('csv')} fileName="cheques.csv"
        pdf={[{ label: 'PDF', href: address('pdf') }]} total={rows.total} limits={{ pdf: exportLimit, csv: exportLimit }}
        onFailure={(message) => { if (message) warn(message); }} />}
      rowActions={menu.length > 0 && <ActionMenu actions={menu.map((item) => ({ label: item.label, onSelect: () => start(item) }))} />}
      filters={<>
        <MainTableSearch label="Buscar cheques" placeholder="Número, titular, cliente ou fornecedor" value={query} onChange={setQuery} onSubmit={submit} maxLength={120} />
        <SelectControl id="checks-status" label="Situação" value={filters.status} onChange={(status) => apply({ status })} options={statuses} />
      </>}
      columns={[
        ...(menu.length ? [{
          id: 'select', label: 'Selecionar', width: 44, compactWidth: 38, locked: true,
          heading: <ChoiceControl type="checkbox" tone="primary" single id="checks-all" aria-label="Selecionar os cheques desta página" disabled={!rows.data.length}
            checked={rows.data.length > 0 && rows.data.every(checked)} onChange={(on) => choose([...without(rows.data), ...(on ? rows.data : [])])} />,
          render: (row: CheckRow) => <ChoiceControl type="checkbox" tone="primary" single id={`check-${row.id}`} aria-label={`Selecionar ${checkName(row)}`}
            checked={checked(row)} onChange={(on) => choose([...without([row]), ...(on ? [row] : [])])} />,
        }] : []),
        { id: 'kind', label: 'Tipo', width: 96, hideBelow: 760, fixed: true, render: (row) => row.kind_label },
        { id: 'counterparty', label: 'Contraparte', width: 180, compact: true, compactWidth: 104, render: (row) => <>
          <span title={row.counterparty ?? row.holder}>{row.counterparty ?? row.holder}</span>
          <small className="compact-note compact-note--wide">{narrow && <>{formatMoney(row.amount)}, </>}n° {row.number}, <DueDate on={row.good_on} late={isLate(row, today)} /></small>
          <small className="compact-note"><TableLabel tone={checkTones[row.status]}>{row.status_label}</TableLabel></small></> },
        { id: 'number', label: 'Número', width: 92, hideBelow: 620, fixed: true, render: (row) => <span title={row.number}>{row.number}</span> },
        { id: 'holder', label: 'Titular', width: 160, optional: true, render: (row) => <span title={row.holder}>{row.holder}</span> },
        { id: 'bank', label: 'Banco', width: 150, hideBelow: 1000, render: (row) => <span title={row.bank ?? undefined}>{row.bank}</span> },
        { id: 'branch', label: 'Agência', width: 84, hideBelow: 1250, render: (row) => row.branch },
        { id: 'account_number', label: 'Conta', width: 96, hideBelow: 1250, render: (row) => row.account_number },
        { id: 'registered_on', label: 'Cadastro', width: 100, fixed: true, optional: true, render: (row) => formatDate(row.registered_on) },
        { id: 'good_on', label: 'Bom para', width: 100, hideBelow: 700, fixed: true, render: (row) => <DueDate on={row.good_on} late={isLate(row, today)} /> },
        { id: 'status', label: 'Situação', width: 168, fixed: true, render: (row) => <TableLabel tone={checkTones[row.status]}>{row.status_label}</TableLabel> },
        { id: 'status_on', label: 'Situação em', width: 112, hideBelow: 1100, fixed: true, render: (row) => formatDate(row.status_on) },
        { id: 'account', label: 'Conta atual', width: 150, hideBelow: 1100, render: (row) => <span title={row.account_name}>{row.account_name}</span> },
        { id: 'amount', label: 'Valor', width: 110, compact: !narrow, compactWidth: 92, fixed: true, render: (row) => formatMoney(row.amount) },
        { id: 'actions', label: 'Ações', width: 130, compactWidth: 116, locked: true, render: (row) => <div className="business-list__actions">
          <Button tone="primary" iconOnly leftIconClass="fa fa-info" title="Visualizar" aria-haspopup="dialog" aria-label={`Ver ${checkName(row)}`}
            onClick={() => setDialog({ mode: 'view', row })} />
          {writable && row.actions.includes('update') && <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-pencil" title="Editar" aria-label={`Editar ${checkName(row)}`}
            onClick={(event) => record.open(event.currentTarget, (done) => <CheckForm key={row.id} row={row} today={today} onClose={done} />)} />}
          {writable && row.actions.includes('delete') && <Button tone="danger" iconOnly leftIconClass="fa fa-eraser" title="Excluir" aria-haspopup="dialog"
            aria-label={`Excluir ${checkName(row)}`} onClick={() => setDialog({ mode: 'delete', row })} />}
        </div> },
      ]} />
    {dialog?.mode === 'view' && <CheckDetailsDialog id={dialog.row.id} number={dialog.row.number} today={today} onClose={close} />}
    {dialog?.mode === 'operation' && <CheckOperationDialog operation={dialog.operation} rows={dialog.rows} today={today} onClose={close} onSaved={saved} />}
    {dialog?.mode === 'delete' && <Modal open bootstrap manageFocus title="Excluir cheque" onClose={close}>
      <MainForm action={`${checksPath}/${dialog.row.id}`} method="delete" options={{ preserveScroll: true, afterSave: async () => { close(); await saved(); } }}>
        {({ processing }) => <>
          <p>Excluir o {checkName(dialog.row)}?</p>
          <MainFormActions inline processing={processing} onCancel={close} tone="danger" submit="Excluir" />
        </>}
      </MainForm>
    </Modal>}
  </ModuleLayout>;
}

export default function ChecksScreen(props: ChecksPage) {
  return props.pending ? <FinancePending title="Controle de cheques" /> : <Checks {...props} />;
}
