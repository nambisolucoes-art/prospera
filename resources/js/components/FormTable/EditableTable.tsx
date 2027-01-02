import { useMediaQuery } from '@/hooks/useMediaQuery';
import { useId, useState, type ReactNode, type Ref } from 'react';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import MainTablePagination from '@/components/MainTable/MainTablePagination';
import Modal from '@/components/Modal/Modal';
import FormTable from './FormTable';

export type EditableColumn<Row> = { label: string; className?: string; render: (row: Row, index: number) => ReactNode };

// Linhas de uma ficha editadas em janela: adicionar, editar, selecionar, excluir e paginar. Totais no rodapé.
export default function EditableTable<Row>({
  label, title, rows, rowKey, rowName, columns: allColumns, empty, actions, addLabel, adding, addDisabled, editLabel = 'Editar', editIcon = 'fa-pencil',
  onAdd, onEdit, onRemove, viewOnly, removable = () => true, rowActions, highlighted, totals = [], disabled = false, readOnly = false, loading, tableRef, required = false, error, rowInvalid,
}: {
  label: string; title?: ReactNode; rows: Row[]; rowKey: (row: Row) => string;
  // Como a linha é chamada nos botões, para quem usa leitor de tela.
  rowName: (row: Row, index: number) => string;
  // Colunas `form-table__wide` saem no celular.
  columns: EditableColumn<Row>[]; empty: string;
  // Outros botões ao lado de Adicionar.
  actions?: ReactNode;
  addLabel?: string; adding?: boolean; addDisabled?: boolean; editLabel?: string; editIcon?: string;
  onAdd?: () => void; onEdit?: (row: Row, index: number) => void; onRemove?: (keys: string[]) => void;
  removable?: (row: Row) => boolean;
  // Linha que só se consulta, no meio das outras.
  viewOnly?: (row: Row) => boolean;
  rowActions?: (row: Row, index: number) => ReactNode;
  highlighted?: (row: Row) => boolean;
  totals?: { label: string; value: string; tone?: 'danger' }[];
  disabled?: boolean; readOnly?: boolean; loading?: boolean; tableRef?: Ref<HTMLTableElement>;
  required?: boolean;
  // Contorna a tabela em vermelho e aparece logo abaixo dela.
  error?: string;
  // Linha com erro. A mensagem fica na célula de quem usa.
  rowInvalid?: (index: number) => boolean;
}) {
  const id = useId();
  const narrow = useMediaQuery('(max-width: 1099px)');
  const columns = narrow ? allColumns.filter(({ className }) => !className?.includes('form-table__wide')) : allColumns;
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(10);
  const [marked, setMarked] = useState<string[]>([]);
  const [confirming, setConfirming] = useState(false);
  const selectable = !readOnly && onRemove !== undefined;
  const lastPage = Math.max(1, Math.ceil(rows.length / pageSize));
  const currentPage = Math.min(page, lastPage);
  const offset = (currentPage - 1) * pageSize;
  const visible = rows.slice(offset, offset + pageSize);
  const choices = visible.filter(removable).map(rowKey);
  const selected = rows.filter((row) => marked.includes(rowKey(row)) && removable(row)).map(rowKey);
  const all = choices.length > 0 && choices.every((key) => selected.includes(key));
  const acting = onEdit !== undefined || rowActions !== undefined;
  const columnCount = columns.length + (selectable ? 1 : 0) + (acting ? 1 : 0);

  function remove() {
    onRemove?.(selected);
    setMarked([]);
    setConfirming(false);
  }

  return <>
    <FormTable tableRef={tableRef} label={required ? `${label}, obrigatório` : label}
      title={<>{required && <span className="formField__required" aria-hidden="true">*</span>}{title ?? label}</>}
      invalid={Boolean(error) || rows.some((_, index) => rowInvalid?.(index))} striped={!disabled} columnCount={columnCount} actions={!readOnly && <>
      {onAdd && <Button tone="primary" iconOnly leftIconClass="fa fa-plus" title={addLabel} aria-label={addLabel} aria-haspopup="dialog"
        loading={loading} disabled={disabled || addDisabled || adding} onClick={onAdd} />}
      {actions}
      {onRemove && <Button tone="danger" iconOnly leftIconClass="fa fa-eraser" title="Excluir selecionados" aria-haspopup="dialog"
        aria-label={`Excluir selecionados de ${label}`} disabled={disabled || !selected.length} onClick={() => setConfirming(true)} />}
    </>} header={<>
      {selectable && <th scope="col" className="form-table__selection"><ChoiceControl type="checkbox" tone="primary" id={id} single checked={all}
        aria-label={`Selecionar todos desta página de ${label}`} disabled={disabled || !choices.length}
        onChange={(checked) => setMarked(checked ? [...new Set([...marked, ...choices])] : marked.filter((key) => !choices.includes(key)))} /></th>}
      {columns.map((column) => <th key={column.label} scope="col" className={column.className}>{column.label}</th>)}
      {acting && <th scope="col" className={rowActions ? 'form-table__edit form-table__edit--wide' : 'form-table__edit'}>Ações</th>}
    </>} footer={<div className="form-table__footer">
      <MainTablePagination tour={false} total={rows.length} from={rows.length ? offset + 1 : null} to={rows.length ? offset + visible.length : null}
        currentPage={currentPage} lastPage={lastPage} pageSize={pageSize} toPage={(number) => () => setPage(number)} label={`Paginação de ${label.toLowerCase()}`}
        first={currentPage > 1 ? () => setPage(1) : undefined} previous={currentPage > 1 ? () => setPage(currentPage - 1) : undefined}
        next={currentPage < lastPage ? () => setPage(currentPage + 1) : undefined} last={currentPage < lastPage ? () => setPage(lastPage) : undefined}
        onPageSizeChange={(size) => { setPageSize(Number(size)); setPage(1); }} />
      {totals.length > 0 && <div className="form-table__totals" role="status">
        {totals.map(({ label: name, value, tone }) => <span key={name} data-tone={tone}>{name}: {value}</span>)}
      </div>}
    </div>}>
      {visible.map((row, position) => {
        const index = offset + position;
        const key = rowKey(row);
        const name = rowName(row, index);
        return <tr key={key} data-highlight={highlighted?.(row) || undefined} data-invalid={rowInvalid?.(index) || undefined}>
          {selectable && <td className="form-table__selection"><ChoiceControl type="checkbox" tone="primary" id={`${id}-${key}`} single
            aria-label={`Selecionar ${name}`} disabled={disabled || !removable(row)} checked={selected.includes(key)}
            onChange={(checked) => setMarked(checked ? [...marked, key] : marked.filter((value) => value !== key))} /></td>}
          {columns.map((column) => <td key={column.label} className={column.className}>{column.render(row, index)}</td>)}
          {acting && <td className="form-table__edit"><div className="business-list__actions">
            {rowActions?.(row, index)}
            {onEdit && <Button tone="primary" iconOnly rowEdit leftIconClass={`fa ${viewOnly?.(row) ? 'fa-info' : editIcon}`} title={viewOnly?.(row) ? 'Ver' : editLabel}
              aria-label={`${viewOnly?.(row) ? 'Ver' : editLabel} ${name}`} aria-haspopup="dialog" disabled={disabled} onClick={() => onEdit(row, index)} />}
          </div></td>}
        </tr>;
      })}
      {!rows.length && <tr><td colSpan={columnCount}>{empty}</td></tr>}
    </FormTable>
    {error && <p role="alert" className="formField__error form-table__error">{error}</p>}
    {confirming && <Modal open bootstrap manageFocus size="small" title="Excluir selecionados" onClose={() => setConfirming(false)} footer={(close) => <>
      <Button tone="white" onClick={() => void close()}>Cancelar</Button>
      <Button tone="danger" onClick={remove}>Excluir</Button>
    </>}>
      <p>{selected.length === 1 ? 'Excluir a linha selecionada?' : `Excluir as ${selected.length} linhas selecionadas?`}</p>
    </Modal>}
  </>;
}
