import { useEffect, useId, useState, type ReactNode } from 'react';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import CompactButton from '@/components/CompactButton/CompactButton';
import { DateField, MoneyField, Select } from '@/components/MainForm/FormFields';
import { useContextUrl } from '@/hooks/useContextUrl';
import { ApiError, apiRequest, type ApiErrors } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents, toCents } from '@/utils/money';
import { useEntryScope } from '@/app/modules/finance/entries/Entry.types';
import { purchasePayload, type CycleRow, type PurchaseState } from '@/app/modules/finance/entries/settlementMath';
import { billsPath, dueFor } from './CorporateCard.types';
import '@/app/modules/finance/cards/Cards.css';

type Simulation = { request: string; rows: CycleRow[]; errors: ApiErrors };

// O servidor calcula fechamentos, vencimentos e centavos: a tela mostra a mesma agenda que será gravada.
function usePurchaseSimulation(card: ReturnType<typeof purchasePayload>, amount: number, on: string): Simulation | undefined {
  const resolve = useContextUrl();
  const request = card.corporate_card_id && amount > 0 && on ? JSON.stringify({ card, amount: fromCents(amount), purchased_on: on }) : '';
  const [result, setResult] = useState<Simulation>();
  const url = resolve(`${billsPath}/simular`);
  useEffect(() => {
    if (!request) return;
    const abort = new AbortController();
    const timer = window.setTimeout(() => {
      apiRequest<{ rows: CycleRow[] }>(url, { method: 'POST', body: request, headers: { 'Content-Type': 'application/json' }, signal: abort.signal })
        .then(({ rows }) => setResult({ request, rows, errors: {} }))
        .catch((error: unknown) => {
          if (!abort.signal.aborted) setResult({
            request, rows: [], errors: error instanceof ApiError && Object.keys(error.errors).length ? error.errors : { card: 'Não foi possível calcular as faturas.' },
          });
        });
    }, 250);
    return () => { window.clearTimeout(timer); abort.abort(); };
  }, [request, url]);
  return request && result?.request === request ? result : undefined;
}

// Compra paga com cartão da empresa: quantas vezes e em quais faturas ela entra.
export default function CorporatePurchaseFields({ purchase, cardId, amount, on, prefix, errors, onChange, children }: {
  purchase: PurchaseState; cardId: string | null; amount: number; on: string; prefix: string; errors: ApiErrors;
  onChange: (purchase: PurchaseState) => void; children: ReactNode;
}) {
  const id = useId();
  const [open, setOpen] = useState(false);
  const days = useEntryScope().options.corporate_cards.find(({ value }) => value === cardId);
  const payload = { ...purchasePayload(purchase, []), corporate_card_id: cardId };
  const simulation = usePurchaseSimulation(payload, amount, on);
  const error = (name: string) => simulation ? simulation.errors[`card.${name}`] : errors[`${prefix}.${name}`];
  // Mudar a compra volta a agenda ao calculado.
  const change = (next: PurchaseState) => onChange({ ...purchase, schedule: undefined, same_day: false, ...next });
  const rows = simulation?.rows.length ? simulation.rows : purchase.schedule ?? [];
  const edit = (index: number, next: Partial<CycleRow>) => onChange({
    ...purchase, same_day: false, schedule: rows.map((row, position) => position === index ? { ...row, ...next } : row),
  });
  const missing = amount - rows.reduce((total, row) => total + toCents(row.amount), 0);
  const failure = error('schedule') ?? simulation?.errors.card;
  const sameDay = rows.some((row) => row.closing_on === row.due_on);
  const several = rows.length > 1;

  return <div className="card-sale" role="group" aria-label="Compra no cartão">
    <div className="card-sale__fields">
      <Select label="Parcelas no cartão" layout="stacked" required value={String(payload.installments)} error={error('installments')}
        options={Array.from({ length: 24 }, (_, index) => ({ value: String(index + 1), label: `${index + 1}x` }))}
        onChange={(value) => change({ installments: Number(value), first_on: undefined })} />
      <DateField label={payload.installments > 1 ? 'Primeiro fechamento' : 'Fechamento da fatura'} layout="stacked" required min={on}
        value={rows[0]?.closing_on ?? purchase.first_on ?? ''} error={error('first_on')} onChange={(first_on) => change({ first_on })} />
      {children}
    </div>
    {rows.length > 0 && <div className="card-sale__summary" role="status">
      <span>{several ? `${rows.length} faturas, a primeira vence em ${formatDate(rows[0].due_on)}, de ${formatMoney(rows[0].amount)}.`
        : `Entra na fatura que vence em ${formatDate(rows[0].due_on)}.`}</span>
      <CompactButton icon={open ? 'fa-chevron-up' : 'fa-pencil'} onClick={() => setOpen(!open)}>{open ? 'Ocultar faturas' : 'Ver e ajustar faturas'}</CompactButton>
    </div>}
    {(open || Boolean(purchase.schedule && failure)) && rows.length > 0 && <div role="group" aria-label="Parcelas no cartão">
      {rows.map((row, index) => <div key={index} className="card-sale__row card-sale__row--cycle">
        <strong>{index + 1}</strong>
        <DateField label="Fecha em" layout="stacked" required min={on} value={row.closing_on} error={error(`schedule.${index}.closing_on`)}
          onChange={(closing_on) => edit(index, { closing_on, ...(closing_on && days ? { due_on: dueFor(closing_on, days.closing_day, days.due_day) } : {}) })} />
        <DateField label="Vence em" layout="stacked" required min={row.closing_on} value={row.due_on} error={error(`schedule.${index}.due_on`)}
          onChange={(due_on) => edit(index, { due_on })} />
        <MoneyField label="Valor" layout="stacked" required readOnly={!several} value={row.amount} error={error(`schedule.${index}.amount`)}
          onValueChange={(value) => { if (toCents(value) !== toCents(row.amount)) edit(index, { amount: value }); }} />
      </div>)}
      {purchase.schedule && <p><CompactButton icon="fa-undo" onClick={() => change({})}>Voltar ao calculado</CompactButton></p>}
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
