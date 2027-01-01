import { useEffect, useState, type ReactNode } from 'react';
import CompactButton from '@/components/CompactButton/CompactButton';
import { DateField, MoneyField, Select } from '@/components/MainForm/FormFields';
import { useContextUrl } from '@/hooks/useContextUrl';
import { ApiError, apiRequest, type ApiErrors } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents, toCents } from '@/utils/money';
import { cardModalities, useEntryScope, type CardKind } from '@/app/modules/finance/entries/Entry.types';
import { cardPayload, type CardState, type ScheduleRow } from '@/app/modules/finance/entries/settlementMath';
import './Cards.css';

type Simulated = ScheduleRow & { fee: string; net: string };

type CardSimulation = { request: string; rows: Simulated[]; errors: ApiErrors };

// O servidor calcula a agenda e as taxas: a tela mostra a mesma conta que será gravada.
export function useCardSimulation(card: ReturnType<typeof cardPayload>, amount: number, soldOn: string): CardSimulation | undefined {
  const resolve = useContextUrl();
  const request = card.terminal_id && card.modality && amount > 0 && soldOn
    ? JSON.stringify({ card, amount: fromCents(amount), sold_on: soldOn }) : '';
  const [result, setResult] = useState<CardSimulation>();
  const url = resolve('@/financeiro/cartoes-a-receber/simular');
  useEffect(() => {
    if (!request) return;
    const abort = new AbortController();
    const timer = window.setTimeout(() => {
      apiRequest<{ rows: Simulated[] }>(url, { method: 'POST', body: request, headers: { 'Content-Type': 'application/json' }, signal: abort.signal })
        .then(({ rows }) => setResult({ request, rows, errors: {} }))
        .catch((error: unknown) => {
          if (!abort.signal.aborted) setResult({
            request, rows: [], errors: error instanceof ApiError && Object.keys(error.errors).length ? error.errors : { card: 'Não foi possível simular os repasses.' },
          });
        });
    }, 250);
    return () => { window.clearTimeout(timer); abort.abort(); };
  }, [request, url]);
  return request && result?.request === request ? result : undefined;
}

export default function CardSaleFields({ card, kind, simulation, amount, soldOn, prefix, errors, onChange, children }: {
  card: CardState; kind?: CardKind; simulation?: CardSimulation; children: ReactNode; amount: number; soldOn: string; prefix: string; errors: ApiErrors; onChange: (card: CardState) => void;
}) {
  const { options } = useEntryScope();
  const payload = cardPayload(card, options.terminals);
  const [open, setOpen] = useState(false);
  const limit = options.terminals.find(({ value }) => value === payload.terminal_id)?.limit ?? 12;
  // A simulação é mais nova que o erro do último Salvar.
  const error = (name: string) => simulation ? simulation.errors[`card.${name}`] : errors[`${prefix}.${name}`];
  // Mudar a venda volta a agenda ao calculado.
  const change = (next: CardState) => onChange({ ...card, schedule: undefined, ...next });
  const rows: (ScheduleRow & Partial<Simulated>)[] = simulation?.rows.length ? simulation.rows : card.schedule ?? [];
  const sum = (key: 'fee' | 'net') => formatCents((simulation?.rows ?? []).reduce((total, row) => total + toCents(row[key]), 0));
  const edit = (index: number, next: Partial<ScheduleRow>) => onChange({
    ...card, schedule: rows.map(({ due_on, amount: value }, row) => ({ due_on, amount: value, ...(row === index ? next : {}) })),
  });
  const missing = amount - rows.reduce((total, row) => total + toCents(row.amount), 0);
  const failure = error('schedule') ?? simulation?.errors.card;

  return <div className="card-sale" role="group" aria-label="Venda no cartão">
    <div className="card-sale__fields">
      {kind !== 'debit' && <Select label="Modalidade" layout="stacked" required value={card.modality ?? ''} error={error('modality')}
        options={[{ value: '', label: 'Selecione' }, ...cardModalities.filter(({ value }) => !kind || value !== 'debit')]}
        onChange={(modality) => change({ modality, first_on: undefined })} />}
      {card.modality === 'installments' && <Select label="Parcelas" layout="stacked" required value={String(payload.installments)} error={error('installments')}
        options={Array.from({ length: Math.max(1, limit - 1) }, (_, index) => ({ value: String(index + 2), label: `${index + 2}x` }))}
        onChange={(value) => change({ installments: Number(value) })} />}
      {card.modality && <DateField label={payload.installments > 1 ? 'Primeiro repasse em' : 'Repasse em'} layout="stacked" required min={soldOn}
        value={rows[0]?.due_on ?? card.first_on ?? ''} error={error('first_on')} onChange={(first_on) => change({ first_on })} />}
      {children}
    </div>
    {rows.length > 0 && <div className="card-sale__summary" role="status">
      {!simulation?.rows.length ? <span>{failure ? 'A taxa aparece quando a soma fechar.' : 'Calculando a taxa.'}</span> : <span>{simulation.rows.length > 1 && `${simulation.rows.length} repasses, até ${formatDate(simulation.rows[simulation.rows.length - 1].due_on)}. `}
        Taxa prevista {sum('fee')}, líquido {sum('net')}</span>}
      {rows.length > 1 && <CompactButton icon={open ? 'fa-chevron-up' : 'fa-pencil'} onClick={() => setOpen(!open)}>{open ? 'Ocultar repasses' : 'Ver e ajustar repasses'}</CompactButton>}
    </div>}
    {(open || Boolean(card.schedule && failure)) && rows.length > 1 && <div role="group" aria-label="Repasses">
      {rows.map((row, index) => <div key={index} className="card-sale__row">
        <strong>{index + 1}</strong>
        <DateField label="Data prevista" layout="stacked" required min={soldOn} value={row.due_on} error={error(`schedule.${index}.due_on`)}
          onChange={(due_on) => edit(index, { due_on })} />
        <MoneyField label="Valor" layout="stacked" required value={row.amount} error={error(`schedule.${index}.amount`)}
          onValueChange={(value) => { if (toCents(value) !== toCents(row.amount)) edit(index, { amount: value }); }} />
        <small>{row.fee !== undefined && `Taxa ${formatMoney(row.fee)}, líquido ${formatMoney(row.net)}`}</small>
      </div>)}
      {card.schedule && <p><CompactButton icon="fa-undo" onClick={() => change({})}>Voltar ao calculado</CompactButton></p>}
    </div>}
    {failure && <p role="alert" className="formField__error">{card.schedule && missing !== 0
      ? missing > 0 ? `Faltam ${formatCents(missing)} nos repasses.` : `Os repasses passam ${formatCents(-missing)} do valor da venda.` : failure}</p>}
  </div>;
}
