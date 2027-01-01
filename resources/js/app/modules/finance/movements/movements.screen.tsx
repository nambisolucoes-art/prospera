import { useState } from 'react';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import ExportActions from '@/components/ExportActions/ExportActions';
import MainTable, { type PageSummary } from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import MaskedAmount from '@/components/MaskedAmount/MaskedAmount';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import ChecklistFilter from '@/components/SelectControl/ChecklistFilter';
import SelectControl from '@/components/SelectControl/SelectControl';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useContextUrl } from '@/hooks/useContextUrl';
import { useMediaQuery } from '@/hooks/useMediaQuery';
import { formatDate } from '@/utils/businessDates';
import { warn } from '@/utils/toast';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { useRecordDetails } from '@/app/shared/useRecordDetails';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import type { MovementAbilities, MovementRow } from './Movement.types';
import MovementDetails from './MovementDetails';
import MovementForm from './MovementForm';
import ReverseDialog from './ReverseDialog';
import './Movements.css';

type Dialog = { mode: 'view' | 'reverse'; row: MovementRow };
type Props = { pending: true } | {
  pending: false;
  rows: PageSummary & { data: MovementRow[] };
  filters: Record<'search' | 'kind' | 'account' | 'from' | 'to' | 'inactive' | 'reversals', string>;
  accounts: AccountOption[];
  today: string;
  abilities: MovementAbilities;
  can_export: boolean;
  export_limit: number;
};
const path = '@/financeiro/movimentacoes';
const layouts = [['Padrão', 'padrao'], ['Analítico', 'analitico'], ['Sintético', 'sintetico']];

function Movements({ rows, filters, accounts, today, abilities, can_export: canExport, export_limit: limit }: Exclude<Props, { pending: true }>) {
  const { props: { auth } } = useApiPage();
  const writable = auth.inspection_mode !== 'read-only';
  const { query, setQuery, submit, apply } = useMainTableFilters(path, filters.search);
  const resolve = useContextUrl();
  // Na menor largura, o valor vai para junto do destino, e as ações cabem inteiras.
  const narrow = useMediaQuery('(max-width: 360px)');
  const record = useRecordDetails();
  const [dialog, setDialog] = useState<Dialog>();
  const close = () => setDialog(undefined);
  const active = accounts.filter(({ label }) => !label.endsWith('(inativa)'));
  const listed = filters.inactive === '1' ? accounts : active;
  const address = (format: string) => `${resolve(`${path}/exportar/${format}`)}?${new URLSearchParams(filters)}`;
  // Conta inativa marcada sairia da lista, mas continuaria filtrando.
  const changeInactive = (checked: boolean) => apply({
    inactive: checked ? '' : '0',
    account: checked ? filters.account : filters.account.split(',').filter((id) => active.some(({ value }) => value === id)).join(','),
  });
  const canReverse = (row: MovementRow) => writable && !row.reversed && abilities[row.kind === 'transfer' ? 'reverse_transfer' : 'reverse_entry'];
  const canCorrect = (row: MovementRow) => canReverse(row) && abilities[row.kind === 'transfer' ? 'transfer' : 'entry'];
  const correct = (row: MovementRow, control: HTMLElement) => record.open(control, (done) =>
    <MovementForm key={row.id} abilities={abilities} accounts={active} today={today} replaces={row} onClose={done} />);

  return <ModuleLayout tenant title="Movimentações entre contas" records recordDetails={record.details} onCloseRecord={record.close}
    registration={writable && (abilities.transfer || abilities.entry)
      ? { render: (done) => <MovementForm abilities={abilities} accounts={active} today={today} onClose={done} /> } : undefined}>
    <MainTable label="Movimentações entre contas" preferenceKey="financial-movements" page={rows} rows={rows.data}
      rowKey={(row) => row.id} empty="Nenhuma movimentação encontrada."
      toolbarActions={canExport && rows.total > 0 && <ExportActions tourTarget="movements-export" csv={address('csv')} fileName="movimentacoes.csv"
        pdf={layouts.map(([label, format]) => ({ label, href: address(format) }))} total={rows.total} limits={{ pdf: limit, csv: limit }}
        onFailure={(message) => { if (message) warn(message); }} />}
      createButton={{ label: 'Transferir', tone: 'success', iconClass: 'fa fa-exchange' }}
      filters={<>
        <MainTableSearch label="Buscar movimentações" placeholder="Número, documento ou descrição" value={query}
          onChange={setQuery} onSubmit={submit} maxLength={120} />
        <ChecklistFilter key={filters.inactive} label="Conta" placeholder="Todas as contas" all="Todas" value={filters.account}
          onChange={(account) => apply({ account })} options={listed} />
        {abilities.balance && <SelectControl id="movements-kind" label="Tipo" value={filters.kind} onChange={(kind) => apply({ kind })}
          options={[
            { value: '', label: 'Todos os tipos' }, { value: 'transfer', label: 'Transferência' },
            { value: 'balance_entry', label: 'Lançamento para saldo' },
          ]} />}
        <PeriodFilter id="movements" from={filters.from} to={filters.to} onChange={apply} />
        <div className="movement-options">
          <ChoiceControl type="checkbox" tone="primary" inline id="movements-inactive" label="Incluir contas inativas"
            checked={filters.inactive === '1'} onChange={changeInactive} />
          <ChoiceControl type="checkbox" tone="primary" inline id="movements-reversals" label="Incluir estornos"
            checked={filters.reversals === '1'} onChange={(checked) => apply({ reversals: checked ? '' : '0' })} />
        </div>
      </>}
      columns={[
        { id: 'date', label: 'Data', width: 95, render: (row) => formatDate(row.date) },
        { id: 'number', label: 'N°', width: 60, hideBelow: 1250, fixed: true, render: (row) => row.number },
        { id: 'type', label: 'Tipo', width: 184, hideBelow: 760, fixed: true, render: (row) => row.type },
        { id: 'source', label: 'Origem', width: 150, hideBelow: 760, render: (row) => <span title={row.source ?? undefined}>{row.source}</span> },
        { id: 'target', label: 'Destino', width: 150, compact: true, compactWidth: 90, render: (row) => <>
          <span title={row.target ?? undefined}>{row.target}</span>
          <small className="compact-note compact-note--wide">{row.type}{row.source && ` de ${row.source}`}</small>
          <small className="compact-note">{narrow && <><MaskedAmount value={row.amount} signed={row.kind !== 'transfer'} />, </>}{formatDate(row.date)}{row.reversed ? <> <TableLabel tone="danger">Estornada</TableLabel></>
            : row.outdated && <> <TableLabel tone="warning">Conferir</TableLabel></>}</small>
        </> },
        { id: 'document', label: 'Documento', width: 145, hideBelow: 1100, render: (row) => row.document ?? '' },
        { id: 'description', label: 'Descrição', width: 160, hideBelow: 760, render: (row) => <span title={row.reason ?? row.description ?? undefined}>{row.reason ?? row.description}</span> },
        { id: 'user', label: 'Registrada por', width: 150, optional: true, render: (row) => row.user },
        { id: 'amount', label: 'Valor', width: 130, compact: !narrow, compactWidth: 92, fixed: true, render: (row) =>
          <span className={row.reversed ? 'movement-amount--reversed' : undefined}>
            <MaskedAmount value={row.amount} signed={row.kind !== 'transfer'} /></span> },
        { id: 'status', label: 'Situação', width: 105, fixed: true, render: (row) => row.reversed
          ? <TableLabel tone="danger">Estornada</TableLabel> : row.outdated
            ? <TableLabel tone="warning">Conferir</TableLabel> : <TableLabel>Registrada</TableLabel> },
        { id: 'actions', label: 'Ações', width: 130, compactWidth: 116, locked: true, render: (row) =>
          <div className="business-list__actions">
            <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-info" title="Ver detalhes" aria-haspopup="dialog"
              aria-label={`Ver ${row.type.toLowerCase()} ${row.number}`} onClick={() => setDialog({ mode: 'view', row })} />
            {canCorrect(row) && <Button tone="primary" iconOnly leftIconClass="fa fa-pencil"
              title="Corrigir" aria-label={`Corrigir ${row.type.toLowerCase()} ${row.number}`}
              onClick={(event) => correct(row, event.currentTarget)} />}
            {canReverse(row) && <Button tone="danger" iconOnly leftIconClass="fa fa-undo" title="Estornar" aria-haspopup="dialog"
              aria-label={`Estornar ${row.type.toLowerCase()} ${row.number}`} onClick={() => setDialog({ mode: 'reverse', row })} />}
          </div> },
      ]} />
    {dialog?.mode === 'view' && <MovementDetails row={dialog.row} onClose={close} />}
    {dialog?.mode === 'reverse' && <ReverseDialog title={`Estornar ${dialog.row.type.toLowerCase()} ${dialog.row.number}`}
      action={`${path}/${dialog.row.id}/estornar`} onClose={close}>
      <p>Use o estorno só para erro de registro. Ele vale na data original, {formatDate(dialog.row.date)}, e muda os saldos desde então.</p>
    </ReverseDialog>}
  </ModuleLayout>;
}

export default function MovementsScreen(props: Props) {
  return props.pending ? <FinancePending title="Movimentações entre contas" /> : <Movements {...props} />;
}
