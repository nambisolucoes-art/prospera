import { useState } from 'react';
import Button from '@/components/Button/Button';
import MainTable, { type PageSummary } from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import MaskedAmount from '@/components/MaskedAmount/MaskedAmount';
import PeriodFilter from '@/components/PeriodFilter/PeriodFilter';
import SelectControl from '@/components/SelectControl/SelectControl';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { formatDate } from '@/utils/businessDates';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import FinancePending from '@/app/modules/finance/shared/FinancePending';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import MovementDialog, { type MovementKind, type MovementRow } from './MovementDialog';
import MovementOperation, { movementCorrectable, movementReversible, type MovementAbilities } from './MovementOperation';
import './Movements.css';

type Dialog = { mode: 'new'; kind: MovementKind } | { mode: 'view' | 'reverse' | 'correct'; row: MovementRow };
type Props = { pending: true } | {
  pending: false;
  rows: PageSummary & { data: MovementRow[] };
  filters: Record<'search' | 'kind' | 'account' | 'from' | 'to', string>;
  accounts: AccountOption[];
  today: string;
  abilities: MovementAbilities;
};

function Movements({ rows, filters, accounts, today, abilities }: Exclude<Props, { pending: true }>) {
  const { props: { auth } } = useApiPage();
  const writable = auth.inspection_mode !== 'read-only';
  const { query, setQuery, submit, apply } = useMainTableFilters('@/financeiro/movimentacoes', filters.search);
  const [dialog, setDialog] = useState<Dialog>();
  const close = () => setDialog(undefined);
  const active = accounts.filter(({ label }) => !label.endsWith('(inativa)'));
  const canReverse = (row: MovementRow) => writable && movementReversible(row, abilities);

  return <ModuleLayout tenant title="Movimentações entre contas">
    <MainTable label="Movimentações entre contas" preferenceKey="financial-movements" page={rows} rows={rows.data}
      rowKey={(row) => row.id} empty="Nenhuma movimentação encontrada."
      toolbarActions={writable && <>
        {abilities.transfer && <Button className="business-list__toolbar-action" tone="primary" aria-haspopup="dialog"
          onClick={() => setDialog({ mode: 'new', kind: 'transfer' })}>Transferir</Button>}
        {abilities.opening && <Button className="business-list__toolbar-action" tone="white" aria-haspopup="dialog"
          onClick={() => setDialog({ mode: 'new', kind: 'opening_balance' })}>Saldo inicial</Button>}
        {abilities.adjustment && abilities.balance && <Button className="business-list__toolbar-action" tone="white"
          aria-haspopup="dialog" onClick={() => setDialog({ mode: 'new', kind: 'adjustment' })}>Ajustar saldo</Button>}
      </>}
      filters={<>
        <MainTableSearch label="Buscar movimentações" placeholder="Número, documento ou descrição" value={query}
          onChange={setQuery} onSubmit={submit} maxLength={120} />
        <SelectControl id="movements-account" label="Conta" searchable value={filters.account}
          onChange={(account) => apply({ account })} options={[{ value: '', label: 'Todas as contas' }, ...accounts]} />
        {abilities.balance && <SelectControl id="movements-kind" label="Tipo" value={filters.kind} onChange={(kind) => apply({ kind })}
          options={[
            { value: '', label: 'Todos os tipos' }, { value: 'transfer', label: 'Transferência' },
            { value: 'opening_balance', label: 'Saldo inicial' }, { value: 'adjustment', label: 'Ajuste de saldo' },
          ]} />}
        <PeriodFilter id="movements" from={filters.from} to={filters.to} onChange={apply} />
      </>}
      columns={[
        { id: 'date', label: 'Data', width: 100, render: (row) => formatDate(row.date) },
        { id: 'type', label: 'Tipo', width: 150, hideBelow: 760, fixed: true, render: (row) => row.type },
        { id: 'source', label: 'Origem', width: 150, hideBelow: 760, render: (row) => row.source ?? '' },
        { id: 'target', label: 'Destino', width: 150, compact: true, compactWidth: 90, render: (row) => <>
          {row.target}
          <small className="compact-note compact-note--wide">{row.type}{row.source && ` de ${row.source}`}</small>
          <small className="compact-note">{formatDate(row.date)}{row.reversed ? <> <TableLabel tone="danger">Estornada</TableLabel></>
            : row.outdated && <> <TableLabel tone="warning">Conferir</TableLabel></>}</small>
        </> },
        { id: 'document', label: 'Documento', width: 110, hideBelow: 1100, render: (row) => row.document ?? '' },
        { id: 'description', label: 'Descrição', width: 180, hideBelow: 760, render: (row) => row.reason ?? row.description ?? '' },
        { id: 'amount', label: 'Valor', width: 130, compact: true, compactWidth: 100, fixed: true, align: 'end', render: (row) =>
          <span className={row.reversed ? 'movement-amount--reversed' : undefined}>
            <MaskedAmount value={row.amount} signed={row.kind !== 'transfer'} /></span> },
        { id: 'status', label: 'Situação', width: 110, fixed: true, render: (row) => row.reversed
          ? <TableLabel tone="danger">Estornada</TableLabel> : row.outdated
            ? <TableLabel tone="warning">Conferir</TableLabel> : <TableLabel>Registrada</TableLabel> },
        { id: 'actions', label: 'Ações', width: 130, compactWidth: 50, locked: true, render: (row) =>
          <div className="business-list__actions movement-actions">
            <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-info" title="Ver detalhes" aria-haspopup="dialog"
              aria-label={`Ver ${row.type.toLowerCase()} ${row.number}`} onClick={() => setDialog({ mode: 'view', row })} />
            {canReverse(row) && movementCorrectable(row, abilities) && <Button tone="primary" iconOnly leftIconClass="fa fa-pencil"
              title="Corrigir" aria-label={`Corrigir ${row.type.toLowerCase()} ${row.number}`} aria-haspopup="dialog"
              onClick={() => setDialog({ mode: 'correct', row })} />}
            {canReverse(row) && <Button tone="danger" iconOnly leftIconClass="fa fa-undo" title="Estornar" aria-haspopup="dialog"
              aria-label={`Estornar ${row.type.toLowerCase()} ${row.number}`} onClick={() => setDialog({ mode: 'reverse', row })} />}
          </div> },
      ]} />
    {dialog?.mode === 'new' && <MovementDialog kind={dialog.kind} accounts={active} today={today} onClose={close} />}
    {dialog && dialog.mode !== 'new' && <MovementOperation row={dialog.row} mode={dialog.mode} accounts={active} today={today}
      abilities={abilities} writable={writable} onClose={close} />}
  </ModuleLayout>;
}

export default function MovementsScreen(props: Props) {
  return props.pending ? <FinancePending title="Movimentações entre contas" /> : <Movements {...props} />;
}
