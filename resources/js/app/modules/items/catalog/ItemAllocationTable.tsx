import { useId, useRef, useState } from 'react';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import MainTablePagination from '@/components/MainTable/MainTablePagination';
import Modal from '@/components/Modal/Modal';
import FormTable from '@/components/FormTable/FormTable';
import type { ApiErrors } from '@/utils/apiRequest';
import ItemAllocationEditor from './ItemAllocationEditor';
import type { LinkedReference, Rate, Reference } from './ItemCatalog.types';

const percentage = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 });
type Dialog = { mode: 'add' } | { mode: 'edit'; rate: Rate } | { mode: 'delete' };

export default function ItemAllocationTable({
  rates,
  centers,
  linked,
  disabled,
  loading,
  required,
  readOnly,
  label,
  name,
  errors,
  error,
  onChange,
  onReferenceCreated,
}: {
  rates: Rate[];
  centers: Reference[];
  linked: LinkedReference[];
  disabled: boolean;
  loading: boolean;
  required: boolean;
  readOnly: boolean;
  label: string;
  name: string;
  errors: ApiErrors;
  error?: string;
  onChange: (rates: Rate[]) => void;
  onReferenceCreated?: (reference: Reference) => void;
}) {
  const id = useId();
  const table = useRef<HTMLTableElement>(null);
  const trigger = useRef<HTMLElement>(null);
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(10);
  const [selected, setSelected] = useState<string[]>([]);
  const [dialog, setDialog] = useState<Dialog>();
  const initial = dialog?.mode === 'edit' ? dialog.rate : undefined;
  const points = rates.reduce((total, row) => total + Math.round(Number(row.percent) * 100), 0);
  const lastPage = Math.max(1, Math.ceil(rates.length / pageSize));
  const currentPage = Math.min(page, lastPage);
  const offset = (currentPage - 1) * pageSize;
  const visibleRates = rates.slice(offset, offset + pageSize);
  const visibleIds = visibleRates.map(({ center_id }) => center_id);
  const allSelected = visibleIds.length > 0 && visibleIds.every((id) => selected.includes(id));
  const canDelete = rates.some(({ center_id }) => selected.includes(center_id));
  const columnCount = readOnly ? 2 : 4;
  const names = new Map([...linked, ...centers].map(({ id, code, name, active }) => [
    String(id), code + ' ' + name + (active ? '' : ' (inativo)'),
  ]));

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

  function save(rate: Rate) {
    if (initial) {
      onChange(rates.map((current) => current.center_id === initial.center_id ? rate : current));
      setSelected(selected.map((id) => id === initial.center_id ? rate.center_id : id));
    } else {
      onChange([...rates, rate]);
      setPage(Math.ceil((rates.length + 1) / pageSize));
    }
    close();
  }

  function remove() {
    const remaining = rates.filter((rate) => !selected.includes(rate.center_id));
    onChange(remaining);
    setPage(Math.min(currentPage, Math.max(1, Math.ceil(remaining.length / pageSize))));
    setSelected([]);
    close();
  }

  return <div className="items-allocation" data-tour={name} data-invalid={Boolean(error) || undefined}>
    <FormTable tableRef={table} label={required ? label + ', obrigatório' : label}
      title={<>{required && <span className="formField__required" aria-hidden="true">*</span>}Centros de custo</>}
      striped={!disabled}
      columnCount={columnCount}
      actions={!readOnly && <>
        <Button tone="primary" iconOnly leftIconClass="fa fa-plus" title="Adicionar centro de custo"
          aria-label="Adicionar centro de custo" aria-haspopup="dialog"
          loading={loading}
          disabled={disabled || rates.length >= 100 || (!onReferenceCreated && !centers.some(({ id }) => !rates.some(({ center_id }) => center_id === String(id))))}
          onClick={() => open({ mode: 'add' })} />
        <Button tone="danger" iconOnly leftIconClass="fa fa-eraser" aria-haspopup="dialog"
          title="Excluir selecionados"
          aria-label="Excluir centros de custo selecionados"
          disabled={disabled || !canDelete} onClick={() => open({ mode: 'delete' })} />
      </>}
      header={<>
        {!readOnly && <th scope="col" className="form-table__selection">
          <ChoiceControl type="checkbox" tone="primary" id={id} single checked={allSelected}
            aria-label="Selecionar os centros de custo desta página"
            disabled={disabled || visibleIds.length === 0}
            onChange={(checked) => setSelected((current) => checked
              ? [...new Set([...current, ...visibleIds])] : current.filter((id) => !visibleIds.includes(id)))} />
        </th>}
        <th scope="col">Centro de custo</th>
        <th scope="col" className="items-allocation__percent">Percentual</th>
        {!readOnly && <th scope="col" className="form-table__edit">Ações</th>}
      </>}
      footer={
        <MainTablePagination tour={false} total={rates.length} from={rates.length ? offset + 1 : null}
          to={rates.length ? offset + visibleRates.length : null} currentPage={currentPage} lastPage={lastPage}
          pageSize={pageSize} toPage={(number) => () => setPage(number)}
          label={'Paginação de ' + label.toLowerCase()}
          first={currentPage > 1 ? () => setPage(1) : undefined}
          previous={currentPage > 1 ? () => setPage(currentPage - 1) : undefined}
          next={currentPage < lastPage ? () => setPage(currentPage + 1) : undefined}
          last={currentPage < lastPage ? () => setPage(lastPage) : undefined}
          onPageSizeChange={(size) => {
            setPageSize(Number(size));
            setPage(1);
          }} />
      }
    >
      {visibleRates.map((rate, rowIndex) => {
        const index = offset + rowIndex;
        const center = names.get(rate.center_id) ?? 'Centro de custo inacessível';
        return <tr key={rate.center_id}>
          {!readOnly && <td className="form-table__selection">
            <ChoiceControl type="checkbox" tone="primary" id={id + '-' + rate.center_id} single
              aria-label={'Selecionar ' + center} checked={selected.includes(rate.center_id)}
              onChange={(checked) => setSelected(checked
                ? [...selected, rate.center_id] : selected.filter((value) => value !== rate.center_id))} />
          </td>}
          <td>
            {center}
            {errors[name + '.' + index + '.center_id'] && <span role="alert" className="formField__error">
              {errors[name + '.' + index + '.center_id']}
            </span>}
          </td>
          <td>
            {percentage.format(Number(rate.percent))}%
            {errors[name + '.' + index + '.percent'] && <span role="alert" className="formField__error">
              {errors[name + '.' + index + '.percent']}
            </span>}
          </td>
          {!readOnly && <td className="form-table__edit">
            <div className="business-list__actions">
              <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-pencil" title="Editar rateio"
                aria-label={'Editar rateio de ' + center} aria-haspopup="dialog"
                onClick={() => open({ mode: 'edit', rate })} />
            </div>
          </td>}
        </tr>;
      })}
      {rates.length === 0 && <tr><td colSpan={columnCount}>Nenhum centro de custo informado.</td></tr>}
    </FormTable>

    {rates.length > 0 && <p className="items-allocation__total" role="status">Total {percentage.format(points / 100)}%.
      {' '}Restante {percentage.format(Math.max(0, 10000 - points) / 100)}%.</p>}
    {error && <p role="alert" className="formField__error">{error}</p>}

    {dialog?.mode === 'delete' && <Modal open bootstrap manageFocus size="small" title="Excluir rateios" onClose={close}
      footer={(cancel) => <>
        <Button tone="white" onClick={() => void cancel()}>Cancelar</Button>
        <Button tone="danger" onClick={remove}>Excluir</Button>
      </>}>
      <p>Excluir os rateios selecionados?</p>
    </Modal>}
    {dialog && dialog.mode !== 'delete' && <ItemAllocationEditor initial={initial} onClose={close} onSave={save}
      otherPoints={points - Math.round(Number(initial?.percent ?? 0) * 100)} onReferenceCreated={onReferenceCreated}
      centers={centers.filter(({ id }) => String(id) === initial?.center_id
        || !rates.some(({ center_id }) => center_id === String(id)))} />}
  </div>;
}
