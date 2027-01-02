import { useId, useState, type ReactNode } from 'react';
import BusyRegion from '@/components/BusyRegion/BusyRegion';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import CompactButton from '@/components/CompactButton/CompactButton';
import FormTable from '@/components/FormTable/FormTable';
import { DateField, MoneyField } from '@/components/MainForm/FormFields';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents, toCents } from '@/utils/money';
import { warn } from '@/utils/toast';
import { useEntryScope } from '@/app/modules/finance/entries/Entry.types';
import { PURCHASE_LIMIT, purchasePayload, type CycleRow, type PurchaseState } from '@/app/modules/finance/entries/settlementMath';
import InstallmentCount, { validCount } from '@/app/modules/finance/shared/InstallmentCount';
import { focusToggle } from '@/app/modules/finance/shared/focusToggle';
import { useSimulation, type Simulation } from '@/app/modules/finance/shared/useSimulation';
import { billsPath, dueFor } from './CorporateCard.types';
import '@/app/modules/finance/cards/Cards.css';

// Compra paga com cartão de crédito: quantas vezes e em quais faturas ela entra.
export function usePurchaseSimulation(purchase: PurchaseState | undefined, cardId: string | null, amount: number, on: string) {
  const payload = { ...purchasePayload(purchase, [], amount), corporate_card_id: cardId };
  return useSimulation<CycleRow>(`${billsPath}/simular`, purchase && cardId && amount > 0 && on && validCount(payload.installments, 1, PURCHASE_LIMIT)
    ? JSON.stringify({ card: payload, amount: fromCents(amount), purchased_on: on }) : '', 'Não foi possível calcular as faturas.');
}

export default function CorporatePurchaseFields({ purchase, simulation: { current: simulation, previous, loading }, cardId, amount, on, prefix, errors, onChange, children }: {
  purchase: PurchaseState; simulation: Simulation<CycleRow>; cardId: string | null; amount: number; on: string; prefix: string; errors: ApiErrors;
  onChange: (purchase: PurchaseState) => void; children: ReactNode;
}) {
  const id = useId();
  const [open, setOpen] = useState(false);
  const days = useEntryScope().options.corporate_cards.find(({ value }) => value === cardId);
  const payload = { ...purchasePayload(purchase, [], amount), corporate_card_id: cardId };
  const error = (name: string) => simulation ? simulation.errors[`card.${name}`] : errors[`${prefix}.${name}`];
  // Mudar a compra volta a agenda ao calculado.
  const change = (next: PurchaseState) => {
    if (purchase.schedule && !purchase.restored && !('schedule' in next)) warn('O ajuste das faturas voltou ao calculado.');
    onChange({ ...purchase, schedule: undefined, same_day: false, ...next });
  };
  const rows = simulation?.rows.length ? simulation.rows : payload.schedule ?? (!simulation && cardId ? previous : []);
  // Linhas da conta anterior não podem ser ajustadas.
  const stale = !simulation && !purchase.schedule;
  const edit = (index: number, next: Partial<CycleRow>) => onChange({
    ...purchase, restored: false, same_day: false, schedule: rows.map((row, position) => position === index ? { ...row, ...next } : row),
  });
  const missing = amount - rows.reduce((total, row) => total + toCents(row.amount), 0);
  const failure = error('schedule') ?? simulation?.errors.card;
  const shown = open || Boolean(purchase.schedule && failure);
  const sameDay = rows.some((row) => row.closing_on === row.due_on);
  const several = rows.length > 1;

  return <div className="card-sale" role="group" aria-label="Compra no cartão">
    <div className="card-sale__fields">
      <InstallmentCount label="Parcelas no cartão" min={1} max={PURCHASE_LIMIT} value={payload.installments} error={error('installments')}
        onChange={(installments) => change({ installments, first_on: undefined })} />
      <DateField label={payload.installments > 1 ? 'Primeiro fechamento' : 'Fechamento da fatura'} layout="stacked" required min={on}
        value={rows[0]?.closing_on ?? purchase.first_on ?? ''} error={error('first_on')} onChange={(first_on) => change({ first_on })} />
      {children}
    </div>
    {rows.length > 0 && <div className="card-sale__summary" role="status">
      <span>{several ? `${rows.length} faturas, a primeira vence em ${formatDate(rows[0].due_on)}, de ${formatMoney(rows[0].amount)}.`
        : `Entra na fatura que vence em ${formatDate(rows[0].due_on)}.`}</span>
      <CompactButton tone="edit" icon={shown ? 'fa-chevron-up' : 'fa-pencil'} onClick={() => setOpen(!shown)}>{shown ? 'Concluir ajuste' : 'Ajustar faturas'}</CompactButton>
    </div>}
    {(loading || (!open && !failure && several)) && <BusyRegion busy={loading} label="Atualizando as faturas">
      {!open && !failure && several && <div className="entry-simulation"><FormTable label="Simulação das faturas" title="Simulação" striped columnCount={4} header={<>
        <th scope="col">Parcela</th><th scope="col">Fecha em</th><th scope="col">Vence em</th><th scope="col">Valor</th></>}>
        {rows.map((row, index) => <tr key={index}><td>{index + 1}/{rows.length}</td><td>{formatDate(row.closing_on)}</td><td>{formatDate(row.due_on)}</td><td>{formatMoney(row.amount)}</td></tr>)}
      </FormTable></div>}
    </BusyRegion>}
    {shown && rows.length > 0 && <div role="group" aria-label="Parcelas no cartão">
      {rows.map((row, index) => <div key={index} className="card-sale__row card-sale__row--cycle">
        <strong>{index + 1}</strong>
        <DateField label="Fecha em" layout="stacked" required disabled={stale} min={on} value={row.closing_on} error={error(`schedule.${index}.closing_on`)}
          onChange={(closing_on) => edit(index, { closing_on, ...(closing_on && days ? { due_on: dueFor(closing_on, days.closing_day, days.due_day) } : {}) })} />
        <DateField label="Vence em" layout="stacked" required disabled={stale} min={row.closing_on} value={row.due_on} error={error(`schedule.${index}.due_on`)}
          onChange={(due_on) => edit(index, { due_on })} />
        <MoneyField label="Valor" layout="stacked" required disabled={stale} readOnly={!several} value={row.amount} error={error(`schedule.${index}.amount`)}
          onValueChange={(value) => { if (toCents(value) !== toCents(row.amount)) edit(index, { amount: value }); }} />
      </div>)}
      {purchase.schedule && <p><CompactButton icon="fa-undo" onClick={(event) => { focusToggle(event.currentTarget); change({ schedule: undefined }); }}>Voltar ao calculado</CompactButton></p>}
    </div>}
    {failure && <p role="alert" className="formField__error">{purchase.schedule && missing !== 0
      ? missing > 0 ? `Faltam ${formatCents(missing)} nas parcelas.` : `As parcelas passam ${formatCents(-missing)} do valor da compra.` : failure}</p>}
    {sameDay && <>
      <ChoiceControl type="checkbox" tone="primary" id={id + 'same'} checked={Boolean(purchase.same_day)} onChange={(same_day) => onChange({ ...purchase, same_day })}
        label="A fatura fecha e vence no mesmo dia, e as datas estão certas" />
      {errors[`${prefix}.same_day`] && !purchase.same_day && <p role="alert" className="formField__error">{errors[`${prefix}.same_day`]}</p>}
    </>}
  </div>;
}
