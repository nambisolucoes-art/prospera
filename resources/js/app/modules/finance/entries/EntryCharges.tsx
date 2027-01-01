import { useId, useState } from 'react';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import CompactButton from '@/components/CompactButton/CompactButton';
import { DateField, MoneyField, Select } from '@/components/MainForm/FormFields';
import RemoteSelect from '@/components/SelectControl/RemoteSelect';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatMoney, toCents } from '@/utils/money';
import CounterpartyField from './CounterpartyField';
import type { Totals } from './entryMath';
import { wording, type CounterpartyOption, type EntryDetails, type ItemOption } from './Entry.types';

export type FreightState = {
  mode: string; treatment: string; included: string; supplier: CounterpartyOption | null; item: ItemOption | null;
  due_on: string; amount: string; action: string;
  // A despesa ligada foi cancelada: outra só nasce se o operador pedir.
  detached: boolean;
};

// Outros valores da despesa: frete, custos, despesas e desconto geral. Fica recolhida até ser necessária.
export default function EntryCharges({ totals, freight, perItem, several, excessive, linked, errors, onTotals, onFreight, onPerItem }: {
  totals: Totals; freight: FreightState; perItem: boolean; several: boolean; excessive: boolean; linked?: EntryDetails['related'][number]; errors: ApiErrors;
  onTotals: (change: Partial<Totals>) => void; onFreight: (change: Partial<FreightState>) => void; onPerItem: (perItem: boolean) => void;
}) {
  const id = useId();
  const used = perItem || freight.mode !== 'none' || Object.values(totals).some((value) => toCents(value) > 0);
  const [opened, setOpened] = useState(used);
  const failed = Object.keys(errors).some((key) => key.startsWith('totals.') || key.startsWith('freight'));
  const open = opened || failed;
  const separate = freight.mode !== 'none' && freight.treatment === 'separate';
  return <>
    <div className="business-form__control-start entry-links">
      <Button tone="white" size="sm" aria-expanded={open} onClick={() => setOpened(!open)}>{open ? 'Ocultar outros valores' : 'Frete, custos ou desconto'}</Button>
    </div>
    {open && <>
      <Select label="Frete" value={freight.mode} error={errors.freight_mode} options={[
        { value: 'none', label: 'Sem frete' }, { value: 'issuer', label: 'Por conta do emissor' }, { value: 'recipient', label: 'Por conta do destinatário' },
      ]} onChange={(mode) => onFreight({ mode, treatment: mode === 'none' ? '' : mode === 'issuer' ? 'added' : 'separate' })} />
      {freight.mode !== 'none' && <Select label="Cobrança do frete" required value={freight.treatment} error={errors.freight_treatment} options={[
        { value: 'added', label: 'Cobrado por este fornecedor' }, { value: 'separate', label: 'Cobrado por outra empresa' },
        { value: 'included', label: 'Já incluído no preço' },
      ]} onChange={(treatment) => onFreight({ treatment })} />}
      {freight.mode !== 'none' && freight.treatment === 'added' && !perItem && <MoneyField label="Valor do frete" value={totals.freight}
        error={errors['totals.freight']} onValueChange={(value) => onTotals({ freight: value })} />}
      {freight.mode !== 'none' && freight.treatment === 'included' && <MoneyField label="Frete no preço" value={freight.included}
        error={errors.freight_included} onValueChange={(included) => onFreight({ included })} />}
      {separate && freight.detached && <div className="business-form__control-start entry-links">
        <span className="formField__hint">Sem despesa de frete ligada.</span>
        <CompactButton icon="fa-plus" onClick={() => onFreight({ detached: false })}>Adicionar despesa de frete</CompactButton>
      </div>}
      {separate && !freight.detached && (linked ? <p className="formField__hint business-form__control-start entry-hint">
        Despesa de frete {linked.number}, {linked.counterparty}, {formatMoney(linked.net)}.</p> : <>
        <CounterpartyField label="Transportadora" side="payable" value={freight.supplier} error={errors['freight_entry.supplier_id']}
          onChange={(supplier) => onFreight({ supplier })} />
        <RemoteSelect<ItemOption> label="Item do frete" required source={`${wording.payable.path}/itens`} value={freight.item}
          error={errors['freight_entry.item_id']} onChange={(item) => onFreight({ item })} />
        <MoneyField label="Valor do frete" required value={freight.amount} error={errors['freight_entry.amount']}
          onValueChange={(amount) => onFreight({ amount })} />
        <DateField label="Vencimento do frete" required value={freight.due_on} error={errors['freight_entry.due_on']}
          onChange={(due_on) => onFreight({ due_on })} />
        <p className="formField__hint business-form__control-start entry-hint">Cria outra conta a pagar, ligada a esta. Não soma aqui.</p>
      </>)}
      {linked && !separate && <Select label={`Despesa de frete ${linked.number}`} required value={freight.action}
        error={errors.freight_entry_action} onChange={(action) => onFreight({ action })} options={[
          { value: '', label: 'Selecione' }, { value: 'keep', label: 'Manter' }, { value: 'cancel', label: 'Cancelar também' },
        ]} />}
      {!perItem && <>
        <MoneyField label="Outros custos" value={totals.other_costs} error={errors['totals.other_costs']}
          onValueChange={(other_costs) => onTotals({ other_costs })} />
        <MoneyField label="Outras despesas" value={totals.other_expenses} error={errors['totals.other_expenses']}
          onValueChange={(other_expenses) => onTotals({ other_expenses })} />
      </>}
      <MoneyField label="Desconto geral" value={totals.discount} error={excessive ? 'O desconto não pode passar do valor dos itens.' : errors['totals.discount']}
        info="Repartido entre os itens. Com ele, o desconto de cada item fica só para leitura." onValueChange={(discount) => onTotals({ discount })} />
      {(several || perItem) && <div className="business-form__control-start entry-toggle"><ChoiceControl type="checkbox" tone="primary" id={id} checked={perItem}
        onChange={onPerItem} label="Informar frete, custos e despesas em cada item" /></div>}
    </>}
  </>;
}
