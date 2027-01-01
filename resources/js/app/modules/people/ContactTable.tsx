import { useId, useRef, useState } from 'react';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import FormTable from '@/components/FormTable/FormTable';
import MainTablePagination from '@/components/MainTable/MainTablePagination';
import Modal from '@/components/Modal/Modal';
import StatusLabel from '@/components/StatusLabel/StatusLabel';
import type { Errors } from '@/components/MainForm/FormFields';
import ContactEditor from './ContactEditor';
import { contactLabel, contactValue, type Contact } from './contacts';
import './ContactTable.css';

const maxContacts = 50;
type Row = Contact & { id: number };
type Dialog = { mode: 'add' } | { mode: 'edit'; row: Row } | { mode: 'delete' };

/**
 * Contatos de um cadastro: pessoas, contas, empresas e estabelecimentos. A tabela guarda as linhas e as envia
 * com o formulário em `contacts`, dentro de `namePrefix` quando o cadastro agrupa os campos.
 */
export default function ContactTable({
  initial,
  errors,
  required = false,
  readOnly = false,
  namePrefix = '',
  errorPrefix = '',
}: {
  initial?: Contact[] | null;
  errors: Errors;
  required?: boolean;
  readOnly?: boolean;
  namePrefix?: string;
  errorPrefix?: string;
}) {
  const id = useId();
  const table = useRef<HTMLTableElement>(null);
  const trigger = useRef<HTMLElement>(null);
  const [rows, setRows] = useState<Row[]>(() => (initial ?? []).map((contact, index) => ({ ...contact, id: index })));
  const nextId = useRef(rows.length);
  const [selected, setSelected] = useState<number[]>([]);
  const [dialog, setDialog] = useState<Dialog>();
  const [page, setPage] = useState(1);
  const [size, setSize] = useState(10);
  // Os erros do servidor apontam para a posição da linha: deixam de valer quando a lista muda.
  const [outdatedErrors, setOutdatedErrors] = useState<Errors>();
  const current = errors === outdatedErrors ? {} : errors;
  const name = namePrefix ? `${namePrefix}[contacts]` : 'contacts';
  const errorName = errorPrefix ? `${errorPrefix}.contacts` : 'contacts';
  const pageSize = readOnly ? Math.max(1, rows.length) : size;
  const lastPage = Math.max(1, Math.ceil(rows.length / pageSize));
  const currentPage = Math.min(page, lastPage);
  const offset = (currentPage - 1) * pageSize;
  const visible = rows.slice(offset, offset + pageSize);
  const visibleIds = visible.map((row) => row.id);
  const allSelected = visible.length > 0 && visibleIds.every((rowId) => selected.includes(rowId));
  const columnCount = readOnly ? 4 : 6;

  const rowErrors = (index: number) => ({
    type: current[`${errorName}.${index}.type`],
    name: current[`${errorName}.${index}.name`],
    value: current[`${errorName}.${index}.value`] ?? current[`${errorName}.${index}`],
  });
  const invalidIndex = rows.findIndex((_, index) => Object.values(rowErrors(index)).some(Boolean));
  const error = current[errorName] ?? (invalidIndex >= 0 && (invalidIndex < offset || invalidIndex >= offset + pageSize)
    ? `Revise o contato ${rows[invalidIndex]?.name}.` : undefined);

  function open(next: Dialog) {
    trigger.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    setDialog(next);
  }

  function close() {
    setDialog(undefined);
    requestAnimationFrame(() => {
      if (trigger.current?.isConnected && !trigger.current.matches(':disabled')) {
        trigger.current.focus({ preventScroll: true });
      } else {
        table.current?.querySelector<HTMLButtonElement>('caption button:enabled')?.focus({ preventScroll: true });
      }
    });
  }

  function change(next: Row[]) {
    setRows(next);
    setOutdatedErrors(errors);
  }

  function save(contact: Contact) {
    if (dialog?.mode === 'edit') {
      change(rows.map((row) => row.id === dialog.row.id ? { ...contact, id: row.id } : row));
    } else {
      change([...rows, { ...contact, id: nextId.current++ }]);
      setPage(Math.ceil((rows.length + 1) / pageSize));
    }
    close();
  }

  function remove() {
    change(rows.filter((row) => !selected.includes(row.id)));
    setSelected([]);
    close();
  }

  return <div className="contact-table" data-tour="contact-table"
    data-invalid={Boolean(error) || undefined} data-read-only={readOnly || undefined}>
    {!readOnly && rows.length === 0 && <input type="hidden" name={name} value="" />}
    {!readOnly && rows.map((row, index) => <span key={row.id} hidden>
      <input type="hidden" name={`${name}[${index}][type]`} value={row.type} />
      <input type="hidden" name={`${name}[${index}][name]`} value={row.name} />
      <input type="hidden" name={`${name}[${index}][value]`} value={row.value} />
      <input type="hidden" name={`${name}[${index}][active]`} value={row.active ? '1' : '0'} />
    </span>)}

    <FormTable tableRef={table} label={required ? 'Contatos, obrigatório' : 'Contatos'} columnCount={columnCount} striped
      title={<>{required && <span className="formField__required" aria-hidden="true">*</span>}Contatos</>}
      actions={!readOnly && <>
        <Button tone="primary" iconOnly leftIconClass="fa fa-plus" title="Adicionar contato"
          aria-label="Adicionar contato" aria-haspopup="dialog" disabled={rows.length >= maxContacts}
          onClick={() => open({ mode: 'add' })} />
        <Button tone="danger" iconOnly leftIconClass="fa fa-eraser" title="Excluir selecionados"
          aria-label="Excluir contatos selecionados" aria-haspopup="dialog" disabled={selected.length === 0}
          onClick={() => open({ mode: 'delete' })} />
      </>}
      header={<>
        {!readOnly && <th scope="col" className="form-table__selection">
          <ChoiceControl type="checkbox" tone="primary" id={id} single checked={allSelected}
            aria-label="Selecionar os contatos desta página" disabled={visible.length === 0}
            onChange={(checked) => setSelected((ids) => checked
              ? [...new Set([...ids, ...visibleIds])] : ids.filter((rowId) => !visibleIds.includes(rowId)))} />
        </th>}
        <th scope="col" className="contact-table__type">Tipo</th>
        <th scope="col">Nome</th>
        <th scope="col" className="contact-table__value">Descrição</th>
        <th scope="col" className="contact-table__status">Situação</th>
        {!readOnly && <th scope="col" className="form-table__edit">Ações</th>}
      </>}
      footer={!readOnly && <MainTablePagination tour={false} total={rows.length} from={rows.length ? offset + 1 : null}
        to={rows.length ? offset + visible.length : null} currentPage={currentPage} lastPage={lastPage}
        pageSize={pageSize} toPage={(number) => () => setPage(number)} label="Paginação de contatos"
        first={currentPage > 1 ? () => setPage(1) : undefined}
        previous={currentPage > 1 ? () => setPage(currentPage - 1) : undefined}
        next={currentPage < lastPage ? () => setPage(currentPage + 1) : undefined}
        last={currentPage < lastPage ? () => setPage(lastPage) : undefined}
        onPageSizeChange={(next) => {
          setSize(Number(next));
          setPage(1);
        }} />}>
      {visible.map((row, rowIndex) => {
        const problems = rowErrors(offset + rowIndex);
        return <tr key={row.id}>
          {!readOnly && <td className="form-table__selection">
            <ChoiceControl type="checkbox" tone="primary" id={`${id}-${row.id}`} single
              aria-label={`Selecionar ${row.name}`} checked={selected.includes(row.id)}
              onChange={(checked) => setSelected(checked
                ? [...selected, row.id] : selected.filter((rowId) => rowId !== row.id))} />
          </td>}
          <td className="contact-table__type">{contactLabel(row.type)}</td>
          <td>
            {row.name}
            <span className="contact-table__compact">{contactLabel(row.type)}{!row.active && ', inativo'}</span>
            {(problems.type ?? problems.name) && <span role="alert" className="formField__error">
              {problems.type ?? problems.name}
            </span>}
          </td>
          <td className="contact-table__value">
            {contactValue(row)}
            {problems.value && <span role="alert" className="formField__error">{problems.value}</span>}
          </td>
          <td className="contact-table__status"><StatusLabel active={row.active} masculine /></td>
          {!readOnly && <td className="form-table__edit">
            <div className="business-list__actions">
              <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-pencil" title="Editar contato"
                aria-label={`Editar contato ${row.name}`} aria-haspopup="dialog"
                onClick={() => open({ mode: 'edit', row })} />
            </div>
          </td>}
        </tr>;
      })}
      {rows.length === 0 && <tr><td colSpan={columnCount}>Nenhum contato informado.</td></tr>}
    </FormTable>
    {error && <p role="alert" className="formField__error">{error}</p>}

    {dialog?.mode === 'delete' && <Modal open bootstrap manageFocus size="small" title="Excluir contatos" onClose={close}
      footer={(cancel) => <>
        <Button tone="white" onClick={() => void cancel()}>Cancelar</Button>
        <Button tone="danger" onClick={remove}>Excluir</Button>
      </>}>
      <p>Excluir os contatos selecionados?</p>
    </Modal>}
    {dialog && dialog.mode !== 'delete' && <ContactEditor onClose={close} onSave={save}
      initial={dialog.mode === 'edit' ? dialog.row : undefined}
      errors={dialog.mode === 'edit' ? rowErrors(rows.findIndex(({ id: rowId }) => rowId === dialog.row.id)) : undefined} />}
  </div>;
}
