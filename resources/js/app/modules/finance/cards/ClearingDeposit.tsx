import { useId, useState } from 'react';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import CompactButton from '@/components/CompactButton/CompactButton';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents } from '@/utils/money';
import { receivableName, receivableOrigin, type ClearingData } from './CardClearing.types';
import { depositNumbers, shareFee, withoutRefunds, type DepositState } from './clearingMath';

// Um depósito como está no banco: o que caiu, a taxa do demonstrativo, as devoluções descontadas e o que continua a receber.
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
  const refunds = data.refunds.filter(({ operator_key }) => operator_key === first?.operator_key);
  const type = (receivable: number, typed: Partial<DepositState['typed'][number]>) =>
    onChange({ ...state, typed: { ...state.typed, [receivable]: { ...state.typed[receivable], ...typed } } });
  const change = (next: Partial<DepositState>) => onChange({ ...state, ...next });
  const feeChanged = numbers.fee !== numbers.expected;

  function choose(entry: number, open: string, checked: boolean) {
    const { [entry]: _, ...others } = state.refunds;
    setRefunds(checked ? { ...others, [entry]: open } : others);
  }

  // Mudar as devoluções distribui de novo os valores pelos recebíveis.
  function setRefunds(next: DepositState['refunds']) {
    change({ typed: withoutRefunds(state.typed), refunds: next });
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
    {refunds.length > 0 && <fieldset className="clearing__refunds"><legend>Devoluções descontadas pela operadora</legend>
      {refunds.map((refund) => <div key={refund.entry_id} className="clearing__refund">
        <ChoiceControl type="checkbox" tone="primary" id={`${id}refund${refund.entry_id}`} checked={refund.entry_id in state.refunds}
          label={`${refund.counterparty ?? 'Devolução'}, lançamento ${refund.number} de ${formatDate(refund.issued_on)}, ${formatMoney(refund.open)}`}
          onChange={(checked) => choose(refund.entry_id, refund.open, checked)} />
        {refund.entry_id in state.refunds && <MoneyField label="Descontado" layout="stacked" value={state.refunds[refund.entry_id]}
          onValueChange={(amount) => setRefunds({ ...state.refunds, [refund.entry_id]: amount })} />}
      </div>)}
      {errors[`${field}.refunds`] && <p role="alert" className="formField__error">{errors[`${field}.refunds`]}</p>}
    </fieldset>}
    {single && rows[0].pending > 0 && <>
      <p className="clearing__notice" role="status">{formatCents(rows[0].pending)} continuam a receber deste recebível. Se foi taxa, corrija a Taxa cobrada.</p>
      <div className="clearing__fields">{pendingFields(rows[0], 0)}</div>
    </>}
    {single && ['receivable_id', 'refund', 'pending'].map((name) => errors[`${field}.items.0.${name}`] && <p key={name} role="alert" className="formField__error">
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
          {' '}{formatCents(row.open)}, entra {formatCents(row.open - row.fee - row.refund - row.pending)}</p>
        <div className="clearing__fields">
          <MoneyField label="Taxa" layout="stacked" value={fromCents(row.fee)} error={errors[prefix + 'fee']} onValueChange={(fee) => type(row.id, { fee })} />
          {numbers.refunded > 0 && <MoneyField label="Devolução" layout="stacked" value={fromCents(row.refund)} error={errors[prefix + 'refund']}
            onValueChange={(refund) => type(row.id, { refund })} />}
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
      {numbers.refunded > 0 && <div><dt>Devoluções</dt><dd>{formatCents(numbers.refunded)}</dd></div>}
      {numbers.pending > 0 && <div><dt>Continua a receber</dt><dd>{formatCents(numbers.pending)}</dd></div>}
      <div><dt>Depositado</dt><dd>{formatCents(numbers.amount)}</dd></div>
    </dl>
  </section>;
}
