import { useId, useState } from 'react';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import CompactButton from '@/components/CompactButton/CompactButton';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents, toCents } from '@/utils/money';
import { receivableName, receivableOrigin, type ClearingData } from './CardClearing.types';
import { depositNumbers, shareFee, type DepositState } from './clearingMath';

// Um depósito como está no banco: o que caiu, a taxa do demonstrativo, os estornos descontados e o que continua a receber.
export default function ClearingDeposit({ state, data, account, field, errors, onChange, onRemove }: {
  state: DepositState; data: ClearingData; account: string; field: string; errors: ApiErrors;
  onChange: (state: DepositState) => void; onRemove?: (receivable: number) => void;
}) {
  const id = useId();
  const numbers = depositNumbers(state, data);
  const { rows, single, difference } = numbers;
  const [opened, setOpened] = useState(false);
  const first = rows[0]?.row;
  const itemErrors = Object.keys(errors).some((key) => key.startsWith(`${field}.items.`));
  const listed = !single && (opened || difference !== 0 || numbers.pending > 0 || itemErrors);
  const name = single && first ? receivableName(first) : `${rows.length} recebíveis`;
  const adjustments = data.adjustments
    .filter((row) => row.operator_key === first?.operator_key && !rows.some(({ id: receivable }) => receivable === row.receivable_id));
  const type = (receivable: number, typed: Partial<DepositState['typed'][number]>) =>
    onChange({ ...state, typed: { ...state.typed, [receivable]: { ...state.typed[receivable], ...typed } } });
  const change = (next: Partial<DepositState>) => onChange({ ...state, ...next });
  const feeChanged = numbers.fee !== numbers.expected;

  function choose(receivable: number, open: string, checked: boolean) {
    const { [receivable]: _, ...others } = state.adjustments;
    // A operadora desconta até o que tinha a depositar. O resto fica para o próximo depósito.
    const taken = Object.values(others).reduce((sum, amount) => sum + toCents(amount), 0);
    const room = Math.max(0, numbers.open - numbers.fee - numbers.pending - taken);
    change({ adjustments: checked ? { ...others, [receivable]: fromCents(Math.min(toCents(open), room)) } : others });
  }

  // Os demais ficam com o que já mostram, e este acompanha o depósito.
  function absorb(receivable: number) {
    change({ rest: receivable, typed: Object.fromEntries(rows.map((row) => [row.id, { ...state.typed[row.id], pending: fromCents(row.pending) }])) });
  }

  const pendingFields = (row: (typeof rows)[number], index: number) => <>
    <Select label="Motivo da diferença" layout="stacked" required value={row.nature} error={errors[`${field}.items.${index}.nature`]}
      options={[{ value: '', label: 'Selecione' }, ...data.natures]} onChange={(nature) => type(row.id, { nature })} />
    <Field label="Observação" layout="stacked" maxLength={500} value={row.note} onChange={(event) => type(row.id, { note: event.target.value })} />
  </>;

  return <section className="clearing" aria-label="Depósito">
    <p className="clearing__title"><strong>{name}</strong>{first && `, ${first.operator}`}, na conta {account}</p>
    <div className="clearing__fields">
      <DateField label="Data do depósito" layout="stacked" required max={data.today} value={numbers.on} error={errors[`${field}.effective_on`]}
        onChange={(on) => change({ on })} />
      <div data-initial-focus><MoneyField label="Valor depositado" layout="stacked" required value={fromCents(numbers.amount)}
        error={difference !== 0 ? undefined : errors[`${field}.amount`]} onValueChange={(amount) => change({ amount })} /></div>
      <div><MoneyField label="Taxa cobrada" layout="stacked" value={fromCents(numbers.fee)} error={single ? errors[`${field}.items.0.fee`] : undefined}
        onValueChange={(fee) => onChange(shareFee(state, numbers, fee))} />
        <p className="formField__hint clearing__hint">Prevista: {formatCents(numbers.expected)}</p></div>
      <Field label="Referência bancária" layout="stacked" maxLength={60} value={state.reference} error={errors[`${field}.reference`]}
        onChange={(event) => change({ reference: event.target.value })} />
    </div>
    {feeChanged && <div className="clearing__fields">
      <div><p className="formField__hint">A taxa é diferente da prevista.</p>
        <ChoiceControl type="checkbox" tone="primary" id={id + 'fee'} label="Conferi no demonstrativo da operadora" checked={state.confirmed}
          onChange={(confirmed) => change({ confirmed })} />
        {errors[`${field}.fee_confirmed`] && !state.confirmed && <p role="alert" className="formField__error">{errors[`${field}.fee_confirmed`]}</p>}</div>
      <Field label="Motivo da taxa diferente" layout="stacked" required maxLength={500} value={state.reason} error={errors[`${field}.fee_reason`]}
        onChange={(event) => change({ reason: event.target.value })} />
    </div>}
    {adjustments.length > 0 && <fieldset className="clearing__adjustments"><legend>Estornos descontados pela operadora</legend>
      {adjustments.map((row) => <div key={row.receivable_id} className="clearing__adjustment">
        <ChoiceControl type="checkbox" tone="primary" id={`${id}adjustment${row.receivable_id}`} checked={row.receivable_id in state.adjustments}
          label={`${receivableName(row)}, ${receivableOrigin(row)}, ${formatMoney(row.open)}`}
          onChange={(checked) => choose(row.receivable_id, row.open, checked)} />
        {row.receivable_id in state.adjustments && <MoneyField label="Descontado" layout="stacked" value={state.adjustments[row.receivable_id]}
          onValueChange={(amount) => change({ adjustments: { ...state.adjustments, [row.receivable_id]: amount } })} />}
      </div>)}
      {errors[`${field}.adjustments`] && <p role="alert" className="formField__error">{errors[`${field}.adjustments`]}</p>}
    </fieldset>}
    {single && rows[0].pending > 0 && <>
      <p className="clearing__notice" role="status">{formatCents(rows[0].pending)} continuam a receber deste recebível. Se foi taxa, corrija a Taxa cobrada.</p>
      <div className="clearing__fields">{pendingFields(rows[0], 0)}</div>
    </>}
    {single && ['receivable_id', 'pending'].map((name) => errors[`${field}.items.0.${name}`] && <p key={name} role="alert" className="formField__error">
      {errors[`${field}.items.0.${name}`]}</p>)}
    {difference !== 0 && <p className="formField__error" role="status">{difference > 0
      ? `Faltam ${formatCents(difference)} no depósito. Se foi taxa, corrija a Taxa cobrada. Se não, indique abaixo em qual recebível falta.`
      : numbers.pending > 0 ? `O depósito cobre ${formatCents(-difference)} a mais. Diminua esse valor em Continua a receber.`
        : state.trimmed ? `Sem o recebível retirado, o depósito passa ${formatCents(-difference)}. Confira o valor depositado ou os recebíveis.`
          : `O depósito passa ${formatCents(-difference)} do que há a receber. Lance o excedente separado, com a origem dele.`}</p>}
    {errors[`${field}.items`] && <p role="alert" className="formField__error">{errors[`${field}.items`]}</p>}
    {!single && <CompactButton icon={listed ? 'fa-chevron-up' : 'fa-chevron-down'} aria-expanded={listed} onClick={() => setOpened(!opened)}>
      {listed ? 'Recebíveis deste depósito' : `Ver os ${rows.length} recebíveis`}</CompactButton>}
    {listed && <div className="clearing__rows">{rows.map((row, index) => {
      const prefix = `${field}.items.${index}.`;
      return <div key={row.id} className="clearing__row">
        <p><strong>{receivableName(row.row)}</strong> Previsto para {formatDate(row.row.due_on)}, {receivableOrigin(row.row)}.
          {' '}{formatCents(row.open)}, entra {formatCents(row.open - row.fee - row.pending)}</p>
        <div className="clearing__fields">
          <MoneyField label="Taxa" layout="stacked" value={fromCents(row.fee)} error={errors[prefix + 'fee']} onValueChange={(fee) => type(row.id, { fee })} />
          <MoneyField label="Continua a receber" layout="stacked" value={fromCents(row.pending)} error={errors[prefix + 'pending']}
            onValueChange={(pending) => change({ rest: undefined, typed: { ...state.typed, [row.id]: { ...state.typed[row.id], pending } } })} />
          {row.pending > 0 && pendingFields(row, index)}
        </div>
        {difference > 0 && <CompactButton icon="fa-arrow-down" onClick={() => absorb(row.id)}>
          {formatCents(difference)} faltam neste</CompactButton>}
        {onRemove && <CompactButton icon="fa-times" onClick={() => onRemove(row.id)} aria-label={`Não está neste depósito: ${receivableName(row.row)}`}>Não está neste depósito</CompactButton>}
        {errors[prefix + 'receivable_id'] && <p role="alert" className="formField__error">{errors[prefix + 'receivable_id']}</p>}
      </div>;
    })}</div>}
    <dl className="entry-summary" aria-live="polite">
      <div><dt>Recebíveis</dt><dd>{rows.length}</dd></div>
      <div><dt>Valor bruto</dt><dd>{formatCents(numbers.open)}</dd></div>
      <div><dt>{feeChanged ? 'Taxa cobrada' : 'Taxas previstas'}</dt><dd>{formatCents(numbers.fee)}</dd></div>
      {numbers.discounted > 0 && <div><dt>Estornos</dt><dd>{formatCents(numbers.discounted)}</dd></div>}
      {numbers.pending > 0 && <div><dt>Continua a receber</dt><dd>{formatCents(numbers.pending)}</dd></div>}
      <div><dt>Depositado</dt><dd>{formatCents(numbers.amount)}</dd></div>
    </dl>
  </section>;
}
