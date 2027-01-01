import { useState, type ReactNode } from 'react';
import BusyRegion from '@/components/BusyRegion/BusyRegion';
import CompactButton from '@/components/CompactButton/CompactButton';
import FormTable from '@/components/FormTable/FormTable';
import { DateField, MoneyField, Select } from '@/components/MainForm/FormFields';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents, toCents } from '@/utils/money';
import { warn } from '@/utils/toast';
import { cardModalities, useEntryScope, type CardKind } from '@/app/modules/finance/entries/Entry.types';
import { cardPayload, type CardState, type ScheduleRow } from '@/app/modules/finance/entries/settlementMath';
import InstallmentCount from '@/app/modules/finance/shared/InstallmentCount';
import { focusToggle } from '@/app/modules/finance/shared/focusToggle';
import { useSimulation, type Simulation } from '@/app/modules/finance/shared/useSimulation';
import './Cards.css';

type Simulated = ScheduleRow & { fee: string; net: string };

export function useCardSimulation(card: ReturnType<typeof cardPayload>, amount: number, soldOn: string) {
  return useSimulation<Simulated>('@/financeiro/cartoes-a-receber/simular', card.terminal_id && card.modality && card.installments > 0 && amount > 0 && soldOn
    ? JSON.stringify({ card, amount: fromCents(amount), sold_on: soldOn }) : '', 'Não foi possível simular os repasses.');
}

export default function CardSaleFields({ card, kind, simulation: { current: simulation, previous, loading }, amount, soldOn, prefix, errors, onChange, children }: {
  card: CardState; kind?: CardKind; simulation: Simulation<Simulated>; children: ReactNode; amount: number; soldOn: string; prefix: string; errors: ApiErrors; onChange: (card: CardState) => void;
}) {
  const { options } = useEntryScope();
  const payload = cardPayload(card, options.terminals, amount);
  const [open, setOpen] = useState(false);
  const limit = options.terminals.find(({ value }) => value === payload.terminal_id)?.limit ?? 12;
  // A simulação é mais nova que o erro do último Salvar.
  const error = (name: string) => simulation ? simulation.errors[`card.${name}`] : errors[`${prefix}.${name}`];
  // Mudar a venda volta a agenda ao calculado.
  const change = (next: CardState) => {
    if (card.schedule && !card.restored && !('schedule' in next)) warn('O ajuste dos repasses voltou ao calculado.');
    onChange({ ...card, schedule: undefined, ...next });
  };
  const rows: (ScheduleRow & Partial<Simulated>)[] = simulation?.rows.length ? simulation.rows : payload.schedule ?? (!simulation && card.modality && payload.terminal_id ? previous : []);
  // Linhas da conta anterior não podem ser ajustadas.
  const stale = !simulation && !card.schedule;
  const sum = (key: 'fee' | 'net') => formatCents((simulation?.rows ?? []).reduce((total, row) => total + toCents(row[key]), 0));
  const edit = (index: number, next: Partial<ScheduleRow>) => onChange({
    ...card, restored: false, schedule: rows.map(({ due_on, amount: value }, row) => ({ due_on, amount: value, ...(row === index ? next : {}) })),
  });
  const missing = amount - rows.reduce((total, row) => total + toCents(row.amount), 0);
  const failure = error('schedule') ?? simulation?.errors.card;
  const shown = open || Boolean(card.schedule && failure);

  return <div className="card-sale" role="group" aria-label="Venda no cartão">
    <div className="card-sale__fields">
      {kind !== 'debit' && <Select label="Modalidade" layout="stacked" required value={card.modality ?? ''} error={error('modality')}
        options={[{ value: '', label: 'Selecione' }, ...cardModalities.filter(({ value }) => !kind || value !== 'debit')]}
        onChange={(modality) => change({ modality, first_on: undefined })} />}
      {card.modality === 'installments' && <InstallmentCount label="Parcelas" min={2} max={Math.max(2, limit)} value={payload.installments} error={error('installments')}
        onChange={(installments) => change({ installments })} />}
      {card.modality && <DateField label={payload.installments > 1 ? 'Primeiro repasse em' : 'Repasse em'} layout="stacked" required min={soldOn}
        value={rows[0]?.due_on ?? card.first_on ?? ''} error={error('first_on')} onChange={(first_on) => change({ first_on })} />}
      {children}
    </div>
    {rows.length > 0 && <div className="card-sale__summary" role="status">
      {simulation?.rows.length ? <span>{simulation.rows.length > 1 && `${simulation.rows.length} repasses, até ${formatDate(simulation.rows[simulation.rows.length - 1].due_on)}. `}
        Taxa prevista {sum('fee')}, líquido {sum('net')}</span>
        : <span>{failure ? 'A taxa aparece quando a soma fechar.' : loading ? 'Calculando a taxa.' : 'Informe o valor para simular.'}</span>}
      {rows.length > 1 && <CompactButton tone="edit" icon={shown ? 'fa-chevron-up' : 'fa-pencil'} onClick={() => setOpen(!shown)}>{shown ? 'Concluir ajuste' : 'Ajustar repasses'}</CompactButton>}
    </div>}
    {(loading || (!open && !failure && rows.length > 1)) && <BusyRegion busy={loading} label="Atualizando os repasses">
      {!open && !failure && rows.length > 1 && <div className="entry-simulation"><FormTable label="Simulação dos repasses" title="Simulação" striped columnCount={5} header={<>
        <th scope="col">Parcela</th><th scope="col">Data prevista</th><th scope="col">Valor</th><th scope="col" className="form-table__wide">Taxa</th><th scope="col">Líquido</th></>}>
        {rows.map((row, index) => <tr key={index}><td>{index + 1}/{rows.length}</td><td>{formatDate(row.due_on)}</td><td>{formatMoney(row.amount)}</td>
          <td className="form-table__wide">{row.fee !== undefined && formatMoney(row.fee)}</td><td>{row.net !== undefined && formatMoney(row.net)}</td></tr>)}
      </FormTable></div>}
    </BusyRegion>}
    {shown && rows.length > 1 && <div role="group" aria-label="Repasses">
      {rows.map((row, index) => <div key={index} className="card-sale__row">
        <strong>{index + 1}</strong>
        <DateField label="Data prevista" layout="stacked" required disabled={stale} min={soldOn} value={row.due_on} error={error(`schedule.${index}.due_on`)}
          onChange={(due_on) => edit(index, { due_on })} />
        <MoneyField label="Valor" layout="stacked" required disabled={stale} value={row.amount} error={error(`schedule.${index}.amount`)}
          onValueChange={(value) => { if (toCents(value) !== toCents(row.amount)) edit(index, { amount: value }); }} />
        <small>{row.fee !== undefined && `Taxa ${formatMoney(row.fee)}, líquido ${formatMoney(row.net)}`}</small>
      </div>)}
      {card.schedule && <p><CompactButton icon="fa-undo" onClick={(event) => { focusToggle(event.currentTarget); change({ schedule: undefined }); }}>Voltar ao calculado</CompactButton></p>}
    </div>}
    {failure && <p role="alert" className="formField__error">{card.schedule && missing !== 0
      ? missing > 0 ? `Faltam ${formatCents(missing)} nos repasses.` : `Os repasses passam ${formatCents(-missing)} do valor da venda.` : failure}</p>}
  </div>;
}
