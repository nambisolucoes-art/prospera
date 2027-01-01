import { useState, type FormEvent } from 'react';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import TotalCards from '@/components/TotalCards/TotalCards';
import { useApiForm } from '@/hooks/useApiForm';
import { formatCents, fromCents, toCents } from '@/utils/money';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import ConflictReload, { useCurrentEntry } from './ConflictReload';
import PaymentLines from './PaymentLines';
import { cardRefunds, paymentAmounts, refundPayment, type PaymentState } from './settlementMath';
import { refundEffects, refundOutcomes, useEntryScope, type EntryDetails, type RefundOutcome } from './Entry.types';

// Dinheiro que voltou de fato. A escolha do que aconteceu decide se o saldo reabre ou se a venda diminui.
export default function RefundDialog({ entry: opened, onSaved, onClose }: {
  entry: EntryDetails; onSaved: () => Promise<unknown>; onClose: () => void;
}) {
  const { text, options, direction } = useEntryScope();
  const submission = useSubmissionKey();
  const { entry, reload } = useCurrentEntry(opened);
  const form = useApiForm({});
  const { errors } = form;
  const receivable = direction === 'receivable';
  const received = toCents(entry.refundable);
  const [outcome, setOutcome] = useState<RefundOutcome | ''>('');
  const [effectiveOn, setEffectiveOn] = useState(options.today);
  const [chosenCompetence, setCompetence] = useState<string>();
  const [reason, setReason] = useState('');
  const [returned, setReturned] = useState('0.00');
  const [amounts, setAmounts] = useState<Record<number, string>>({});
  const [payments, setPayments] = useState<PaymentState[]>([]);

  // Dívida mantida: valor por parcela. Nos outros casos, o valor por parcela é o saldo abatido.
  const owed = outcome === 'owed';
  const full = outcome === 'full';
  const open = entry.installments.filter((row) => toCents(row.balance) > 0);
  const rows = (owed ? entry.installments.filter((row) => toCents(row.refundable) > 0) : open).map((row, index) => ({
    ...row, index, limit: toCents(owed ? row.refundable : row.balance), amount: full ? toCents(row.balance) : toCents(amounts[row.id]),
  }));
  const sum = rows.reduce((total, { amount }) => total + amount, 0);
  const cash = owed ? sum : full ? received : toCents(returned);
  const abated = owed ? 0 : sum;
  const balance = open.reduce((total, row) => total + toCents(row.balance), 0);
  const lines = paymentAmounts(payments, cash);
  const missing = cash - lines.reduce((total, amount) => total + amount, 0);
  const label = (row: { sequence: number; limit: number }, name: string) => entry.installments.length === 1 ? name : `${name}, parcela ${row.sequence}`;

  function choose(next: string) {
    setOutcome(next as RefundOutcome | '');
    setAmounts({});
    // Com a dívida mantida, a operadora não desconta.
    if (next === 'owed') setPayments(payments.map((row) => row.payment_method_id.startsWith('withhold:') ? { ...row, payment_method_id: '' } : row));
    form.clearErrors();
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    const confirmation = Object.fromEntries(new FormData(event.currentTarget));
    void form.submit('post', `${text.path}/${entry.id}/devolucoes`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      outcome, effective_on: effectiveOn, competence: owed ? null : chosenCompetence ?? effectiveOn.slice(0, 7), reason, total: fromCents(cash),
      installments: rows.map((row) => ({ id: row.id, amount: fromCents(row.amount) })),
      payments: payments.map((payment, index) => refundPayment(payment, lines[index], entry)),
      version: entry.version, submission_key: submission, acknowledged: confirmation.acknowledged === '1',
    });
  }

  return <Modal open bootstrap manageFocus form size="large" title="Registrar devolução" onClose={onClose}>
    <form className="business-form" noValidate onSubmit={submit}>
      <p className="entry-dialog__subject">{entry.counterparty.label}, lançamento {entry.number}{entry.document_number && `, documento ${entry.document_number}`}</p>
      <Select label="O que aconteceu" required value={outcome} error={errors.outcome} onChange={choose}
        options={[{ value: '', label: 'Selecione' }, ...Object.entries(refundOutcomes[direction]).map(([value, name]) => ({ value, label: name }))]} />
      {outcome !== '' && <p className="formField__hint business-form__control-start entry-hint">{refundEffects[direction][outcome]}</p>}
      {outcome !== '' && !owed && !options.configured.refund && !errors.outcome && <p className="formField__error business-form__control-start entry-hint">
        Escolha antes a classificação das devoluções em Configurações, Financeiro.</p>}
      <DateField label="Data da devolução" required value={effectiveOn} max={options.today} onChange={setEffectiveOn} error={errors.effective_on} />
      {outcome !== '' && <>
        {!owed && <DateField label="Competência" month required value={chosenCompetence ?? effectiveOn.slice(0, 7)} onChange={setCompetence} error={errors.competence} />}
        {!owed && <>
          <MoneyField label={receivable ? 'Devolver ao cliente' : 'Devolvido a nós'} required readOnly={full} value={fromCents(cash)} onValueChange={setReturned} />
          <p className="formField__hint business-form__control-start entry-hint">{text.paid} e ainda não devolvido: {formatCents(received)}</p>
        </>}
        {rows.map((row) => <div key={row.id}>
          <MoneyField label={label(row, owed ? receivable ? 'Devolver' : 'Devolvido a nós' : 'Abater do saldo')} required={owed} readOnly={full} value={fromCents(row.amount)}
            error={errors[`installments.${row.index}.amount`]} onValueChange={(value) => setAmounts({ ...amounts, [row.id]: value })} />
          <p className="formField__hint business-form__control-start entry-hint">{owed ? text.paid : 'Saldo'}: {formatCents(row.limit)}</p>
        </div>)}
        <div className="entry-payments">
          <PaymentLines payments={payments} amounts={lines} due={cash} on={effectiveOn} source={entry}
            methods={[...cardRefunds(entry, owed), ...options.refund_methods]} outgoing={receivable} prefix="payments"
            label="Formas da devolução" name="forma" errors={errors}
            onChange={(next) => { setPayments(next); form.clearErrorsUnder('payments'); }} />
          {errors.payments ? <p role="alert" className="formField__error">{errors.payments}</p>
            : payments.length > 0 && missing !== 0 && <p role="status" className="formField__error">
              {missing > 0 ? `Faltam ${formatCents(missing)} nas formas.` : `As formas passam ${formatCents(-missing)}.`}</p>}
        </div>
      </>}
      <Field label="Motivo" required maxLength={500} value={reason} error={errors.reason} onChange={(event) => setReason(event.target.value)} />
      {outcome !== '' && <TotalCards totals={[
        { label: 'Total devolvido', value: formatCents(cash) }, ...(!owed && balance > 0 ? [{ label: 'Saldo abatido', value: formatCents(abated) }] : []),
        { label: 'Saldo depois', value: formatCents(Math.max(0, balance + (owed ? cash : -abated))) },
      ]} />}
      <AcknowledgeField errors={errors} />
      {errors._form && <p className="formField__error" role="alert">{errors._form}</p>}
      <ConflictReload form={form} onReload={reload} />
      <MainFormActions inline processing={form.processing} onCancel={onClose} />
    </form>
  </Modal>;
}
