import { useRef, useState, type ReactNode } from 'react';
import Button from '@/components/Button/Button';
import CompactButton from '@/components/CompactButton/CompactButton';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import MainForm, { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import type { Errors } from '@/components/MainForm/FormFields';
import MainTable, { type PageSummary, type TableColumn } from '@/components/MainTable/MainTable';
import MainTableSearch from '@/components/MainTable/MainTableSearch';
import { useMainTableFilters } from '@/components/MainTable/useMainTableFilters';
import Modal from '@/components/Modal/Modal';
import SelectControl from '@/components/SelectControl/SelectControl';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import { useApiPage } from '@/hooks/useApiPage';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import RecordDialog from '@/app/shared/RecordDialog';
import { useRecordDetails } from '@/app/shared/useRecordDetails';

export type CatalogRow = { id: number; name: string; active: boolean };
export type CatalogPage<Row extends CatalogRow> = {
  rows: PageSummary & { data: Row[] };
  filters: { search: string; status: string };
  abilities: Record<'create' | 'update' | 'activate' | 'deactivate' | 'delete', boolean>;
};
type Confirmation<Row> = { row: Row; action: 'activate' | 'deactivate' | 'delete' };

const confirmations = {
  activate: { title: 'Ativar cadastro', verb: 'Ativar', path: '/ativar', tone: 'success' },
  deactivate: { title: 'Inativar cadastro', verb: 'Inativar', path: '/inativar', tone: 'danger' },
  delete: { title: 'Excluir cadastro', verb: 'Excluir', path: '', tone: 'danger' },
} as const;

// Listagem e ficha dos cadastros simples do financeiro: formas, bancos e tipos de conta.
export default function FinancialCatalog<Row extends CatalogRow>({
  page, title, singular, path, tour, columns, fields, details, suggestions, locked, searchPlaceholder = 'Buscar por nome',
}: {
  page: CatalogPage<Row>;
  title: string;
  singular: string;
  path: string;
  tour: string;
  columns: TableColumn<Row>[];
  fields: (errors: Errors, entry?: Row) => ReactNode;
  // Consulta de quem não pode editar.
  details?: (row: Row) => ReactNode;
  suggestions?: string[];
  // Registro do sistema ou do catálogo da plataforma, sem ações da conta.
  locked?: (row: Row) => boolean;
  searchPlaceholder?: string;
}) {
  const { rows, filters, abilities } = page;
  const { props: { auth }, url, navigate } = useApiPage();
  const record = useRecordDetails();
  const [confirmation, setConfirmation] = useState<Confirmation<Row>>();
  const [suggesting, setSuggesting] = useState(false);
  const [viewing, setViewing] = useState<Row>();
  const trigger = useRef<HTMLElement | null>(null);
  const { query, setQuery, submit, apply } = useMainTableFilters(path, filters.search);
  const writable = auth.inspection_mode !== 'read-only';
  const known = new Set(rows.data.map(({ name }) => name));
  const available = (suggestions ?? []).filter((name) => !known.has(name));

  function form(close: () => void, entry?: Row) {
    return <RecordDialog open manageFocus title={entry ? `Editar ${entry.name}` : `Cadastrar ${singular}`} onClose={close}>
      <MainForm action={entry ? `${path}/${entry.id}` : path} method={entry ? 'patch' : 'post'}>
        {({ errors, processing, conflict }) => <>
          <MainFormSection title="Dados do cadastro" tourTarget={tour + '-form'}>{fields(errors, entry)}
            {conflict && <p className="business-form__control-start"><CompactButton icon="fa-refresh" onClick={() => {
              close();
              void navigate(url, { replace: true, preserveScroll: true });
            }}>Carregar versão atual</CompactButton> <span className="formField__hint">A ficha fecha, e o que você digitou é descartado.</span></p>}
          </MainFormSection>
          <MainFormActions processing={processing} onCancel={close} />
        </>}
      </MainForm>
    </RecordDialog>;
  }

  function confirm(row: Row, action: Confirmation<Row>['action']) {
    trigger.current = document.activeElement as HTMLElement | null;
    setConfirmation({ row, action });
  }

  function closeModal() {
    setConfirmation(undefined);
    setSuggesting(false);
    setViewing(undefined);
    requestAnimationFrame(() => trigger.current?.isConnected && trigger.current.focus({ preventScroll: true }));
  }

  const readable = details && !(writable && abilities.update) ? details : undefined;
  const hasActions = readable || (writable && (abilities.update || abilities.activate || abilities.deactivate || abilities.delete));
  const settings = confirmation && confirmations[confirmation.action];

  return <ModuleLayout tenant title={title} records recordDetails={record.details} onCloseRecord={record.close}
    registration={writable && abilities.create ? { render: (close) => form(close) } : undefined}>
    <MainTable label={title} preferenceKey={tour} page={rows} rows={rows.data} rowKey={(row) => row.id}
      empty={filters.search || filters.status ? 'Nenhum registro encontrado.' : 'Nenhum registro cadastrado.'}
      toolbarActions={writable && abilities.create && !filters.search && !filters.status && available.length > 0 && <Button
        className="business-list__toolbar-action" tone="white" aria-haspopup="dialog" onClick={(event) => {
          trigger.current = event.currentTarget;
          setSuggesting(true);
        }}>Adicionar sugestões</Button>}
      filters={<>
        <MainTableSearch label={`Buscar em ${title}`} placeholder={searchPlaceholder} value={query}
          onChange={setQuery} onSubmit={submit} maxLength={120} />
        <SelectControl id={tour + '-status'} label="Situação" value={filters.status}
          onChange={(status) => apply({ status })} options={[
            { value: '', label: 'Todas as situações' },
            { value: 'active', label: 'Ativas' },
            { value: 'inactive', label: 'Inativas' },
          ]} />
      </>}
      columns={[
        ...columns,
        { id: 'active', label: 'Situação', width: 110, compact: true, compactWidth: 72, fixed: true, render: (row) => <StatusLabel active={row.active} /> },
        ...(hasActions ? [{
          id: 'actions', label: 'Ações', width: 130, compactWidth: 116, locked: true, render: (row: Row) => locked?.(row) ? null
            : <div className="business-list__actions">
              {readable && <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-eye" title="Ver" aria-label={`Ver ${row.name}`}
                aria-haspopup="dialog" onClick={(event) => { trigger.current = event.currentTarget; setViewing(row); }} />}
              {writable && abilities.update && <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-pencil" title="Editar"
                aria-label={`Editar ${row.name}`}
                onClick={(event) => record.open(event.currentTarget, (close) => form(close, row))} />}
              {writable && (row.active ? abilities.deactivate : abilities.activate) && <Button tone={row.active ? 'danger' : 'success'}
                iconOnly leftIconClass={row.active ? 'fa fa-ban' : 'fa fa-check'} title={row.active ? 'Inativar' : 'Ativar'}
                aria-label={`${row.active ? 'Inativar' : 'Ativar'} ${row.name}`} aria-haspopup="dialog"
                onClick={() => confirm(row, row.active ? 'deactivate' : 'activate')} />}
              {writable && abilities.delete && <Button tone="danger" iconOnly leftIconClass="fa fa-eraser" title="Excluir"
                aria-label={`Excluir ${row.name}`} aria-haspopup="dialog" onClick={() => confirm(row, 'delete')} />}
            </div>,
        }] : []),
      ]} />
    {viewing && readable && <Modal open bootstrap manageFocus title={viewing.name} onClose={closeModal}>{readable(viewing)}</Modal>}
    {confirmation && settings && <Modal open bootstrap manageFocus title={settings.title} onClose={closeModal}>
      <MainForm action={`${path}/${confirmation.row.id}${settings.path}`}
        method={confirmation.action === 'delete' ? 'delete' : 'patch'} onSuccess={closeModal}
        options={{ preserveScroll: true }}>
        {({ processing }) => <>
          <p>{settings.verb} <strong>{confirmation.row.name}</strong>?</p>
          <MainFormActions inline processing={processing} onCancel={closeModal} tone={settings.tone} submit={settings.verb} />
        </>}
      </MainForm>
    </Modal>}
    {suggesting && <Modal open bootstrap manageFocus title="Adicionar sugestões" onClose={closeModal}>
      <MainForm action={`${path}/sugestoes`} onSuccess={closeModal} options={{ preserveScroll: true }}>
        {({ errors, processing }) => <>
          <p>Marque o que você usa. Depois de adicionar, cada cadastro pode ser editado ou {abilities.delete ? 'excluído' : 'inativado'}.</p>
          {available.map((name, index) => <ChoiceControl key={name} type="checkbox" tone="primary" checked
            id={`${tour}-suggestion-${index}`} name="names[]" value={name} label={name} />)}
          {errors.names && <p role="alert" className="formField__error">{errors.names}</p>}
          <MainFormActions inline processing={processing} onCancel={closeModal} />
        </>}
      </MainForm>
    </Modal>}
  </ModuleLayout>;
}
