import { useState } from 'react';
import EditableTable from '@/components/FormTable/EditableTable';
import FactList from '@/components/FactList/FactList';
import Modal from '@/components/Modal/Modal';
import RowDialog from '@/components/Modal/RowDialog';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatCents, formatMoney } from '@/utils/money';
import EntryItemFields from './EntryItemFields';
import { decimalQuantity, emptyItem, rowErrors, type composeEntry, type ItemState } from './entryMath';
import { useEntryScope } from './Entry.types';

type Compose = (items: ItemState[]) => ReturnType<typeof composeEntry>;
type Props = { items: ItemState[]; compose: Compose; errors: ApiErrors; perItemCharges: boolean; generalDiscount: boolean };

function ItemDialog({ initial, items, compose, errors, perItemCharges, generalDiscount, onSave, onClose }: Props & {
  initial: ItemState; onSave: (item: ItemState) => void; onClose: () => void;
}) {
  const { options } = useEntryScope();
  const [draft, setDraft] = useState(initial);
  const [attempted, setAttempted] = useState(false);
  const found = items.findIndex(({ key }) => key === draft.key);
  const position = found < 0 ? items.length : found;
  const amounts = compose(found < 0 ? [...items, draft] : items.map((item) => item.key === draft.key ? draft : item)).rows[position];

  function missing(): ApiErrors {
    const points = draft.allocation.reduce((sum, { percent }) => sum + Math.round(Number(percent) * 100), 0);
    return {
      ...(draft.item ? {} : { item_id: 'Selecione o item.' }),
      ...(Number(decimalQuantity(draft.quantity)) > 0 ? {} : { quantity: 'Informe a quantidade.' }),
      ...(amounts.gross > 0 && amounts.discount > amounts.gross ? { discount: 'O desconto não pode passar do valor do item.' } : {}),
      ...(options.requirements.plan_required && !draft.plan_id ? { plan_id: 'Selecione o plano de contas.' } : {}),
      ...(options.requirements.cost_center_required && !points ? { allocation: 'Informe ao menos um centro de custos.' }
        : points > 0 && points !== 10000 ? { allocation: 'Os centros de custos precisam somar 100%.' } : {}),
    };
  }

  function save(again: boolean) {
    setAttempted(true);
    if (Object.keys(missing()).length) return false;
    onSave(draft);
    if (again) {
      setDraft(emptyItem());
      setAttempted(false);
    }
    return true;
  }

  return <RowDialog size="large" title={found < 0 ? 'Adicionar item' : 'Editar item'} again={found < 0} onSave={save} onClose={onClose}>
    <EntryItemFields key={draft.key} state={draft} amounts={amounts} errors={{ ...(draft === initial ? rowErrors(errors, `items.${position}.`) : {}), ...(attempted ? missing() : {}) }}
      perItemCharges={perItemCharges} generalDiscount={generalDiscount} onChange={(change) => setDraft({ ...draft, ...change })} />
  </RowDialog>;
}

// Itens do lançamento. Cada um é preenchido em janela, e a tabela mostra o resultado.
export default function EntryItems({ label = 'Itens', required = true, fixed = false, onChange, ...props }: Props & {
  label?: string; required?: boolean;
  // Sem incluir nem excluir itens.
  fixed?: boolean;
  onChange: (items: ItemState[]) => void;
}) {
  const { items, compose, errors } = props;
  const { options } = useEntryScope();
  const [editing, setEditing] = useState<ItemState>();
  const composition = compose(items);
  const planOf = ({ plan_id: id }: ItemState) => {
    const plan = options.references.find((reference) => reference.kind === 'plan' && String(reference.id) === id);
    return plan ? `${plan.code} ${plan.name}` : id ? 'Conta inativa' : 'Não informado';
  };
  const centersOf = ({ allocation }: ItemState) => allocation.map(({ center_id: id, percent }) => {
    const center = options.references.find((reference) => reference.kind === 'center' && String(reference.id) === String(id));
    return `${center ? `${center.code} ${center.name}` : 'Centro inativo'}, ${percent.replace('.', ',')}%`;
  }).join('; ');
  const failure = (position: number) => Object.values(rowErrors(errors, `items.${position}.`))[0];

  return <>
    <EditableTable label={label} required={required} error={errors.items} rowInvalid={(index) => failure(index) !== undefined} rows={items} rowKey={({ key }) => key} rowName={(item) => item.description || item.item?.label || 'item'}
      empty="Nenhum item adicionado." addLabel="Adicionar item" editLabel="Editar" removable={({ removable }) => removable}
      viewOnly={({ billed }) => Boolean(billed)} onAdd={fixed ? undefined : () => setEditing(emptyItem())}
      onEdit={setEditing} onRemove={fixed ? undefined : (keys) => onChange(items.filter(({ key }) => !keys.includes(key)))}
      totals={[{ label: 'Total', value: formatCents(Math.max(0, composition.net)) }]} columns={[
        { label: 'Item', render: (item, index) => <>{item.description || item.item?.label}
          {item.billed && <small className="entry-marks">Faturamento de cartão</small>}
          {item.complement && <small className="entry-marks">{item.complement}</small>}
          {failure(index) && <span role="alert" className="formField__error">{failure(index)}</span>}</> },
        { label: 'Plano de contas', className: 'form-table__wide', render: planOf },
        { label: 'Quantidade', className: 'form-table__wide form-table__short', render: (item) => `${item.quantity} ${item.item?.unit ?? ''}` },
        { label: 'Valor unitário', className: 'form-table__wide form-table__amount', render: (item) => formatMoney(item.unit_price) },
        { label: 'Total bruto', className: 'form-table__wide form-table__amount', render: (_, index) => formatCents(composition.rows[index].gross) },
        { label: 'Total líquido', className: 'form-table__amount', render: (_, index) => formatCents(composition.rows[index].net) },
      ]} />
    {editing?.billed && <Modal open bootstrap manageFocus title={editing.description || editing.item?.label} onClose={() => setEditing(undefined)}>
      <FactList facts={[
        ['Valor', formatMoney(editing.unit_price)], ['Plano de contas', planOf(editing)], ['Centro de custos', centersOf(editing) || 'Não informado'],
        ['Origem', 'Faturamento de cartão. Vem do cadastro do cartão e não muda aqui.'],
      ]} />
    </Modal>}
    {editing && !editing.billed && <ItemDialog {...props} initial={editing} onClose={() => setEditing(undefined)} onSave={(saved) => onChange(items.some(({ key }) => key === saved.key)
      ? items.map((item) => item.key === saved.key ? saved : item) : [...items, saved])} />}
  </>;
}
