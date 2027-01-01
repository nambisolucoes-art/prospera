import { useState, type FormEvent } from 'react';
import { DateField, Field, MoneyField } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import CompactButton from '@/components/CompactButton/CompactButton';
import Modal from '@/components/Modal/Modal';
import { useApiForm } from '@/hooks/useApiForm';
import { formatCents, toCents } from '@/utils/money';
import { billsPath, dueFor, type CorporatePurchase } from './CorporateCard.types';
import '@/app/modules/finance/cards/Cards.css';

const openRows = (purchase: CorporatePurchase) => purchase.charges.filter(({ open }) => toCents(open) > 0)
  .map(({ id, sequence, closing_on, due_on, open }) => ({ id, sequence, closing_on, due_on, amount: open }));

// Muda fechamento, vencimento e valor das parcelas ainda não faturadas. A soma não muda, e nenhum dinheiro se move.
export default function PurchaseScheduleDialog({ purchase, onClose, onSaved }: {
  purchase: CorporatePurchase; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const form = useApiForm({});
  const [version, setVersion] = useState(purchase.version);
  const [rows, setRows] = useState(() => openRows(purchase));
  const [reloading, setReloading] = useState(false);
  const [reason, setReason] = useState('');
  const total = openRows(purchase).reduce((sum, { amount }) => sum + toCents(amount), 0);
  const missing = total - rows.reduce((sum, { amount }) => sum + toCents(amount), 0);
  const change = (index: number, next: Partial<(typeof rows)[number]>) => {
    if (form.errors._form && !form.conflict) form.clearErrors('_form');
    setRows(rows.map((row, position) => position === index ? { ...row, ...next } : row));
  };
  // A agenda de outra pessoa substitui a desta janela. O motivo digitado fica.
  if (reloading && purchase.version !== version) {
    setReloading(false);
    setVersion(purchase.version);
    setRows(openRows(purchase));
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    void form.submit('post', `${billsPath}/compras/${purchase.id}/agenda`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      version, reason, schedule: rows.map(({ sequence: _, ...row }) => row),
    });
  }

  return <Modal open bootstrap manageFocus form size="large" title="Ajustar agenda do cartão" onClose={onClose}>
    <form className="business-form" noValidate onSubmit={submit}>
      <p className="entry-dialog__subject">{purchase.card}, {formatCents(total)} a faturar</p>
      <div className="entry-lines business-form__control-start" role="group" aria-label="Parcelas a faturar">{rows.map((row, index) => <div
        key={row.id} className="card-sale__row card-sale__row--cycle">
        <strong>{row.sequence}</strong>
        <DateField label="Fecha em" layout="stacked" required min={purchase.purchased_on} value={row.closing_on} error={form.errors[`schedule.${index}.closing_on`]}
          onChange={(closing_on) => change(index, { closing_on, ...(closing_on ? { due_on: dueFor(closing_on, purchase.closing_day, purchase.due_day) } : {}) })} />
        <DateField label="Vence em" layout="stacked" required min={row.closing_on} value={row.due_on} error={form.errors[`schedule.${index}.due_on`]}
          onChange={(due_on) => change(index, { due_on })} />
        <MoneyField label="Valor" layout="stacked" required value={row.amount} error={form.errors[`schedule.${index}.amount`]}
          onValueChange={(amount) => change(index, { amount })} />
      </div>)}</div>
      <p className="formField__hint business-form__control-start">A soma precisa continuar {formatCents(total)}. As parcelas já faturadas não mudam.</p>
      {(missing !== 0 || form.errors.schedule) && <p role="alert" className="formField__error business-form__control-start">{missing === 0 ? form.errors.schedule
        : missing > 0 ? `Faltam ${formatCents(missing)} nas parcelas.` : `As parcelas passam ${formatCents(-missing)} do total.`}</p>}
      <Field label="Motivo" required maxLength={500} value={reason} error={form.errors.reason} onChange={(event) => setReason(event.target.value)} />
      {form.errors._form && <p className="formField__error" role="alert">{form.errors._form}</p>}
      {form.conflict && <p className="entry-links business-form__control-start"><CompactButton icon="fa-refresh" onClick={() => {
        setReloading(true);
        void onSaved().then(() => form.clearErrors());
      }}>Carregar agenda atual</CompactButton><span className="formField__hint">As datas e os valores voltam ao que está gravado.</span></p>}
      <MainFormActions inline processing={form.processing} onCancel={onClose} />
    </form>
  </Modal>;
}
