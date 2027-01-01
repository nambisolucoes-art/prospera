import { useState } from 'react';
import Button from '@/components/Button/Button';
import CompactButton from '@/components/CompactButton/CompactButton';
import FormTable from '@/components/FormTable/FormTable';
import Modal from '@/components/Modal/Modal';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatCents, formatMoney } from '@/utils/money';
import EntryItemFields from './EntryItemFields';
import { emptyItem, type composeEntry, type ItemState } from './entryMath';

type Composition = ReturnType<typeof composeEntry>;

// Um item fica na própria ficha. O segundo transforma a seção em tabela, com edição em janela.
export default function EntryItems({ items, composition, errors, perItemCharges, generalDiscount, onChange }: {
  items: ItemState[]; composition: Composition; errors: ApiErrors; perItemCharges: boolean; generalDiscount: boolean;
  onChange: (items: ItemState[]) => void;
}) {
  const [editing, setEditing] = useState<string>();
  const index = items.findIndex(({ key }) => key === editing);
  const update = (key: string, change: Partial<ItemState>) => onChange(items.map((item) => item.key === key ? { ...item, ...change } : item));
  const fields = (position: number) => <EntryItemFields key={items[position].key} state={items[position]} amounts={composition.rows[position]}
    errors={errors} prefix={`items.${position}.`} perItemCharges={perItemCharges} generalDiscount={generalDiscount}
    onChange={(change) => update(items[position].key, change)} />;

  function add() {
    const item = emptyItem();
    onChange([...items, item]);
    setEditing(item.key);
  }

  function close() {
    // Um item aberto e deixado em branco não fica na lista.
    if (index >= 0 && !items[index].item && items.length > 1) onChange(items.filter(({ key }) => key !== editing));
    setEditing(undefined);
  }

  const failure = (position: number) => Object.entries(errors).find(([key]) => key.startsWith(`items.${position}.`))?.[1];

  return <>
    {items.length === 1 ? <>
      {fields(0)}
      <div className="business-form__control-start entry-links"><CompactButton icon="fa-plus" onClick={add}>Adicionar item</CompactButton></div>
    </> : <FormTable label="Itens" title="Itens" columnCount={5} actions={<Button tone="primary" iconOnly leftIconClass="fa fa-plus"
      title="Adicionar item" aria-label="Adicionar item" aria-haspopup="dialog" onClick={add} />} header={<>
      <th scope="col">Item</th><th scope="col" className="entry-cell--wide">Quantidade</th>
      <th scope="col" className="entry-cell--end entry-cell--wide">Valor unitário</th>
      <th scope="col" className="entry-cell--end">Total</th><th scope="col" className="entry-cell--actions">Ações</th>
    </>}>
      {items.map((item, position) => <tr key={item.key}>
        <td>{item.description || item.item?.label || 'Item não escolhido'}
          {failure(position) && <span role="alert" className="formField__error">{failure(position)}</span>}</td>
        <td className="entry-cell--wide">{item.quantity} {item.item?.unit}</td>
        <td className="entry-cell--end entry-cell--wide">{formatMoney(item.unit_price)}</td>
        <td className="entry-cell--end">{formatCents(composition.rows[position].net)}</td>
        <td className="entry-cell--actions"><div className="business-list__actions">
          <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-pencil" title="Editar item" aria-haspopup="dialog"
            aria-label={`Editar ${item.description || 'item'}`} onClick={() => setEditing(item.key)} />
          <Button tone="danger" iconOnly leftIconClass="fa fa-trash" title="Remover item" disabled={!item.removable}
            aria-label={`Remover ${item.description || 'item'}`} onClick={() => onChange(items.filter(({ key }) => key !== item.key))} />
        </div></td>
      </tr>)}
    </FormTable>}
    {items.length > 1 && index >= 0 && <Modal open bootstrap manageFocus form size="large" title="Item do lançamento" onClose={close}
      footer={(dismiss) => <Button tone="primary" onClick={() => void dismiss()}>Concluir</Button>}>
      <div className="business-form">{fields(index)}</div>
    </Modal>}
    {errors.items && <p role="alert" className="formField__error">{errors.items}</p>}
  </>;
}
