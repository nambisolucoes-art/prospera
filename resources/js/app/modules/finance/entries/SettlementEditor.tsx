import { useId, type ReactNode } from 'react';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import { Field, MoneyField } from '@/components/MainForm/FormFields';
import TotalCards from '@/components/TotalCards/TotalCards';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, fromCents, toCents } from '@/utils/money';
import PaymentLines from './PaymentLines';
import { useEntryScope } from './Entry.types';
import { forecastMethod, missingText, paymentChoices, settlementNumbers, type Payable, type SettlementState } from './settlementMath';
import './Entries.css';

const chargeLabels = { discount: 'Desconto', interest: 'Juros', fine: 'Multa' } as const;
const charges = Object.keys(chargeLabels) as (keyof typeof chargeLabels)[];

// Um só editor de recebimentos e pagamentos, usado no cadastro, em Receber ou Pagar e em Corrigir.
export default function SettlementEditor({ installments, state, errors, onChange, children }: {
  installments: Payable[]; state: SettlementState; errors: ApiErrors;
  onChange: (state: SettlementState) => void; children?: ReactNode;
}) {
  const id = useId();
  const { options, abilities, text, direction } = useEntryScope();
  const numbers = settlementNumbers(state, installments);
  const single = installments.length === 1;
  // Sem a permissão, os encargos só aparecem ao corrigir uma baixa que já os tinha.
  const charged = abilities.adjust_charges || numbers.rows.some((row) => row.discount + row.interest + row.fine > 0);
  const unconfigured = charges.filter((key) => !options.configured[key]);
  const { methods } = paymentChoices(options, direction);
  const forecast = forecastMethod(state.selected, installments, methods);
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
    <div className="entry-lines" role="group" aria-label="Parcelas desta baixa">
      {installments.map((row) => {
        const index = position(row.ref);
        const label = `Parcela ${row.sequence}, ${row.due_on ? formatDate(row.due_on) : 'sem vencimento'}, saldo ${formatCents(row.balance)}`;
        return <div key={row.ref} className="entry-line entry-line--installment" data-charges={charged || undefined} data-selected={index >= 0 || undefined}>
          {single ? <span>{label}</span>
            : <ChoiceControl type="checkbox" tone="primary" id={id + row.ref} checked={index >= 0} onChange={(checked) => toggle(row.ref, checked)} label={label} />}
          {index >= 0 && <MoneyField label="Baixar agora" layout="stacked" required value={fromCents(numbers.rows[index].principal)}
            error={errors[`settlement.installments.${index}.principal`]} onValueChange={(principal) => part(row.ref, { principal })} />}
          {index >= 0 && charged && charges.map((key) => <MoneyField key={key} label={chargeLabels[key]} layout="stacked"
            disabled={!options.configured[key]} value={fromCents(numbers.rows[index][key])}
            error={errors[`settlement.installments.${index}.${key}`]} onValueChange={(value) => part(row.ref, { [key]: value })} />)}
        </div>;
      })}
      {charged && unconfigured.length > 0 && <p className="formField__hint">
        {unconfigured.map((key) => chargeLabels[key]).join(', ')}: escolha a classificação em Configurações, Financeiro.</p>}
    </div>
    <div className="entry-payments">
      <PaymentLines payments={state.payments} amounts={numbers.payments} due={numbers.due} on={state.effective_on} dateLabel={text.settledOn} forecast={forecast} methods={methods}
        outgoing={direction === 'payable'} prefix="settlement.payments" label={direction === 'payable' ? 'Pagamentos' : 'Recebimentos'} name={text.settlement} errors={errors}
        onChange={(payments) => change({ payments })} />
      {errors['settlement.effective_on'] && <p role="alert" className="formField__error">{errors['settlement.effective_on']}</p>}
      {errors['settlement.payments'] ? <p role="alert" className="formField__error">{errors['settlement.payments']}</p>
        : state.payments.length > 0 && numbers.missing !== 0 && <p role="status" className="formField__error">{missingText(numbers.missing)}</p>}
    </div>
    <Field label="Observações" maxLength={1000} value={state.notes} error={errors['settlement.notes']}
      onChange={(event) => change({ notes: event.target.value })} />
    {children}
    <TotalCards totals={[
      { label: text.total, value: formatCents(numbers.due) }, { label: text.informed, value: formatCents(numbers.paid) },
      { label: 'Saldo restante', value: formatCents(Math.max(0, numbers.remaining)) },
    ]} />
    {errors['settlement.installments'] && <p role="alert" className="formField__error entry-summary__error">{errors['settlement.installments']}</p>}
  </div>;
}

export function payableInstallments(rows: { id: number; sequence: number; due_on: string; balance: string; payment_method_id: string | null }[]): Payable[] {
  return rows.filter(({ balance }) => toCents(balance) > 0).map((row) => ({
    ref: String(row.id), sequence: row.sequence, due_on: row.due_on, balance: toCents(row.balance), method: row.payment_method_id ?? '',
  }));
}
