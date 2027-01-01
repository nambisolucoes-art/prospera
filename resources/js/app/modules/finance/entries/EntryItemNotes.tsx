import { useState } from 'react';
import Button from '@/components/Button/Button';
import FactList from '@/components/FactList/FactList';
import { Field, Select } from '@/components/MainForm/FormFields';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatMoney, toCents } from '@/utils/money';
import type { ItemState } from './entryMath';
import { useEntryScope, type EntryDetails } from './Entry.types';

// Itens de um lançamento com baixa: valores só para consulta, com complemento e vendedor ainda editáveis.
export default function EntryItemNotes({ entry, items, readOnly, errors, onChange }: {
  entry: EntryDetails; items: ItemState[]; readOnly: boolean; errors: ApiErrors; onChange: (items: ItemState[]) => void;
}) {
  const { options, direction } = useEntryScope();
  const [editing, setEditing] = useState<number[]>([]);
  const person = direction === 'receivable' ? 'Vendedor' : 'Responsável';
  const money = (value: string) => toCents(value) > 0 && formatMoney(value);

  return <ul className="list-unstyled entry-readonly">{entry.items.map((row, index) => {
    const state = items[index];
    const open = editing.includes(row.id) || Boolean(errors[`items.${index}.seller_id`] ?? errors[`items.${index}.complement`]);
    const update = (change: Partial<ItemState>) => onChange(items.map((item) => item.key === state.key ? { ...item, ...change } : item));
    // Um colaborador inativo continua à mostra enquanto não for trocado.
    const sellers = row.seller_id && !options.sellers.some(({ value }) => value === row.seller_id)
      ? [{ value: row.seller_id, label: row.seller ?? 'Inativo' }, ...options.sellers] : options.sellers;
    return <li key={row.id}>
      <strong>{row.description}</strong><span>{row.quantity.replace('.', ',')} {row.unit} x {formatMoney(row.unit_price)}</span>
      <FactList facts={[
        ['Desconto', money(row.discount)], ['Frete', money(row.freight)], ['Outros custos', money(row.other_costs)],
        ['Outras despesas', money(row.other_expenses)], ['Total', formatMoney(row.net)], ['Plano de contas', row.plan],
        ['Centro de custos', row.allocation.map((rate) => `${rate.center}, ${formatMoney(rate.amount)}`).join('; ')],
        ['Documento', row.document_number], ['Complemento', !open && row.complement], [person, !open && row.seller],
      ]} />
      {open ? <>
        <Field label="Complemento" maxLength={255} value={state.complement} error={errors[`items.${index}.complement`]}
          onChange={(event) => update({ complement: event.target.value })} />
        <Select label={person} searchable value={state.seller_id} error={errors[`items.${index}.seller_id`]}
          options={[{ value: '', label: 'Não informado' }, ...sellers]} onChange={(seller_id) => update({ seller_id })} />
      </> : !readOnly && <div className="entry-links"><Button tone="white" size="sm" onClick={() => setEditing([...editing, row.id])}>
        Editar complemento e {person.toLowerCase()}</Button></div>}
    </li>;
  })}</ul>;
}
