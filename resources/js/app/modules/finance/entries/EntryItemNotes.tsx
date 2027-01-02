import { useState } from 'react';
import FactList from '@/components/FactList/FactList';
import EditableTable from '@/components/FormTable/EditableTable';
import { Field, Select } from '@/components/MainForm/FormFields';
import Modal from '@/components/Modal/Modal';
import RowDialog from '@/components/Modal/RowDialog';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatMoney, toCents } from '@/utils/money';
import { rowErrors, type ItemState } from './entryMath';
import { useEntryScope, type EntryDetails, type EntryItemDetails } from './Entry.types';

// Itens de um lançamento com baixa: a mesma tabela, com valores só para consulta. Complemento e vendedor ainda mudam.
export default function EntryItemNotes({ entry, items, readOnly, errors, onChange }: {
  entry: EntryDetails; items: ItemState[]; readOnly: boolean; errors: ApiErrors; onChange: (items: ItemState[]) => void;
}) {
  const { options, direction } = useEntryScope();
  const [draft, setDraft] = useState<{ row: EntryItemDetails; state: ItemState }>();
  const person = direction === 'receivable' ? 'Vendedor' : 'Responsável';
  const money = (value: string) => toCents(value) > 0 && formatMoney(value);
  const failure = (index: number) => Object.values(rowErrors(errors, `items.${index}.`))[0];
  const row = draft?.row;
  // O item do faturamento não muda.
  const fixed = (item: EntryItemDetails) => readOnly || item.nature === 'card_bill';
  // Um colaborador inativo continua à mostra enquanto não for trocado.
  const sellers = row?.seller_id && !options.sellers.some(({ value }) => value === row.seller_id)
    ? [{ value: row.seller_id, label: row.seller ?? 'Inativo' }, ...options.sellers] : options.sellers;
  const facts = row && <FactList facts={[
    ['Quantidade', `${row.quantity.replace('.', ',')} ${row.unit}`], ['Valor unitário', formatMoney(row.unit_price)],
    ['Desconto', money(row.discount)], ['Frete', money(row.freight)], ['Outros custos', money(row.other_costs)],
    ['Outras despesas', money(row.other_expenses)],
    ['Correção', money(row.correction)], ['Juros', money(row.interest)], ['Multa', money(row.fine)], ['Total', formatMoney(row.net)], ['Plano de contas', row.plan],
    ['Centro de custos', row.allocation.map((rate) => `${rate.center}, ${formatMoney(rate.amount)}`).join('; ')],
    ['Documento', row.document_number], ['Complemento', fixed(row) && row.complement], [person, fixed(row) && row.seller],
  ]} />;
  const close = () => setDraft(undefined);

  return <>
    <EditableTable label="Itens" rowInvalid={(index) => failure(index) !== undefined} rows={entry.items} rowKey={({ id }) => String(id)} rowName={({ description }) => description} readOnly empty="Nenhum item."
      editIcon={readOnly ? 'fa-info' : 'fa-pencil'} editLabel={readOnly ? 'Ver' : 'Editar'} viewOnly={fixed} onEdit={(item, index) => setDraft({ row: item, state: items[index] })}
      totals={[{ label: 'Total', value: formatMoney(entry.net) }]} columns={[
        { label: 'Item', render: (item, index) => <>{item.description}
          {items[index].complement && <small className="entry-marks">{items[index].complement}</small>}
          {failure(index) && <span role="alert" className="formField__error">{failure(index)}</span>}</> },
        { label: 'Plano de contas', className: 'form-table__wide', render: ({ plan }) => plan ?? 'Não informado' },
        { label: 'Quantidade', className: 'form-table__wide form-table__short', render: (item) => `${item.quantity.replace('.', ',')} ${item.unit}` },
        { label: 'Valor unitário', className: 'form-table__wide form-table__amount', render: (item) => formatMoney(item.unit_price) },
        { label: 'Total bruto', className: 'form-table__wide form-table__amount', render: (item) => formatMoney(item.gross) },
        { label: 'Total líquido', className: 'form-table__amount', render: (item) => formatMoney(item.net) },
      ]} />
    {draft && (fixed(draft.row) ? <Modal open bootstrap manageFocus title={draft.row.description} onClose={close}>{facts}</Modal>
      : <RowDialog title={draft.row.description} onClose={close} onSave={() => {
        onChange(items.map((item) => item.key === draft.state.key ? draft.state : item));
        return true;
      }}>
        {facts}
        <div className="form-grid">
          <div data-span="6"><Field label="Complemento" layout="stacked" maxLength={255} value={draft.state.complement}
            onChange={(event) => setDraft({ ...draft, state: { ...draft.state, complement: event.target.value } })} /></div>
          <div data-span="6"><Select label={person} layout="stacked" searchable value={draft.state.seller_id} options={[{ value: '', label: 'Não informado' }, ...sellers]}
            onChange={(seller_id) => setDraft({ ...draft, state: { ...draft.state, seller_id } })} /></div>
        </div>
      </RowDialog>)}
  </>;
}
