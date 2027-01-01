import { useId, type ReactNode } from 'react';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import { DateField, Field, MoneyField } from '@/components/MainForm/FormFields';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, fromCents, toCents } from '@/utils/money';
import PaymentLines from './PaymentLines';
import { useEntryScope } from './Entry.types';
import { forecastMethod, missingText, paymentChoices, settlementNumbers, type Payable, type SettlementState } from './settlementMath';
import './Entries.css';

const chargeLabels = { discount: 'Desconto', interest: 'Juros', fine: 'Multa' } as const;
type Charge = keyof typeof chargeLabels;

// Um só editor de recebimentos e pagamentos, usado no cadastro, em Receber ou Pagar e em Corrigir.
export default function SettlementEditor({ installments, state, errors, onChange, children }: {
  installments: Payable[]; state: SettlementState; errors: ApiErrors;
  onChange: (state: SettlementState) => void; children?: ReactNode;
}) {
  const id = useId();
  const { options, abilities, text, direction } = useEntryScope();
  const numbers = settlementNumbers(state, installments);
  const single = installments.length === 1;
  const { methods } = paymentChoices(options, direction);
  const forecast = forecastMethod(state, installments, methods);
  const change = (next: Partial<SettlementState>) => onChange({ ...state, ...next });
  const part = (ref: string, next: Record<string, string>) => change({
    parts: { ...state.parts, [ref]: { ...state.parts[ref], ...next } },
  });
  const position = (ref: string) => numbers.rows.findIndex((row) => row.ref === ref);

  function toggle(ref: string, checked: boolean) {
    const selected = installments.filter((row) => row.ref === ref ? checked : state.selected.includes(row.ref)).map((row) => row.ref);
    change({ selected, parts: { ...state.parts, [ref]: {} } });
  }

  return <div className="settlement-editor">
    <DateField label={text.settledOn} required value={state.effective_on} max={options.today}
      onChange={(effective_on) => change({ effective_on })} error={errors['settlement.effective_on']} />
    {single ? <>
      <MoneyField label="Baixar agora" required value={fromCents(numbers.rows[0]?.principal ?? 0)}
        error={errors['settlement.installments.0.principal']} onValueChange={(principal) => part(installments[0].ref, { principal })} />
      <p className="formField__hint business-form__control-start entry-hint">Saldo da parcela: {formatCents(installments[0].balance)}</p>
    </> : <div className="entry-lines business-form__control-start" role="group" aria-label="Parcelas desta baixa">
      {installments.map((row) => {
        const index = position(row.ref);
        return <div key={row.ref} className="entry-line entry-line--installment">
          <ChoiceControl type="checkbox" tone="primary" id={id + row.ref} checked={index >= 0} onChange={(checked) => toggle(row.ref, checked)}
            label={`Parcela ${row.sequence}, ${row.due_on ? formatDate(row.due_on) : 'sem vencimento'}, saldo ${formatCents(row.balance)}`} />
          {index >= 0 && <MoneyField label="Baixar agora" layout="stacked" required value={fromCents(numbers.rows[index].principal)}
            error={errors[`settlement.installments.${index}.principal`]} onValueChange={(principal) => part(row.ref, { principal })} />}
        </div>;
      })}
    </div>}
    {abilities.adjust_charges && <div className="business-form__control-start entry-toggle">
      <ChoiceControl type="checkbox" tone="primary" id={id + 'charges'} checked={state.charges} onChange={(charges) => change({ charges })}
        label="Informar desconto, juros ou multa" />
    </div>}
    {state.charges && numbers.rows.map((row, index) => <div key={row.ref} className="entry-line entry-line--charges business-form__control-start">
      {!single && <strong>Parcela {installments.find(({ ref }) => ref === row.ref)?.sequence}</strong>}
      {(Object.keys(chargeLabels) as Charge[]).map((key) => <MoneyField key={key} label={chargeLabels[key]} layout="stacked"
        disabled={!options.configured[key]} value={options.configured[key] ? fromCents(row[key]) : '0.00'}
        error={errors[`settlement.installments.${index}.${key}`]} onValueChange={(value) => part(row.ref, { [key]: value })} />)}
    </div>)}
    {state.charges && (Object.keys(chargeLabels) as Charge[]).some((key) => !options.configured[key])
      && <p className="formField__hint business-form__control-start entry-hint">
        {(Object.keys(chargeLabels) as Charge[]).filter((key) => !options.configured[key]).map((key) => chargeLabels[key]).join(', ')}:
        {' '}escolha a classificação em Configurações, Financeiro.</p>}
    <PaymentLines payments={state.payments} amounts={numbers.payments} on={state.effective_on} forecast={forecast} methods={methods}
      outgoing={direction === 'payable'} prefix="settlement.payments" label={text.history} errors={errors}
      onChange={(payments) => change({ payments })}>{text.add}</PaymentLines>
    <Field label="Observações" maxLength={1000} value={state.notes} error={errors['settlement.notes']}
      onChange={(event) => change({ notes: event.target.value })} />
    {children}
    <dl className="entry-summary" aria-live="polite">
      <div><dt>{text.total}</dt><dd>{formatCents(numbers.due)}</dd></div>
      <div><dt>{text.informed}</dt><dd>{formatCents(numbers.paid)}</dd></div>
      <div><dt>Saldo restante do lançamento</dt><dd>{formatCents(Math.max(0, numbers.remaining))}</dd></div>
    </dl>
    {errors['settlement.payments'] ? <p role="alert" className="formField__error entry-summary__error">{errors['settlement.payments']}</p>
      : numbers.missing !== 0 && <p role="status" className="formField__error entry-summary__error">{missingText(numbers.missing)}</p>}
    {errors['settlement.installments'] && <p role="alert" className="formField__error entry-summary__error">{errors['settlement.installments']}</p>}
  </div>;
}

export function payableInstallments(rows: { id: number; sequence: number; due_on: string; balance: string; payment_method_id: string | null }[]): Payable[] {
  return rows.filter(({ balance }) => toCents(balance) > 0).map((row) => ({
    ref: String(row.id), sequence: row.sequence, due_on: row.due_on, balance: toCents(row.balance), method: row.payment_method_id ?? '',
  }));
}
