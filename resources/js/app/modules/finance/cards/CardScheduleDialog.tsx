import { useState, type FormEvent } from 'react';
import CompactButton from '@/components/CompactButton/CompactButton';
import { DateField, Field, MoneyField } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import { useApiForm } from '@/hooks/useApiForm';
import { formatCents, toCents } from '@/utils/money';
import type { CardSale } from '@/app/modules/finance/entries/Entry.types';
import './Cards.css';

const openRows = (sale: CardSale) => sale.receivables.filter(({ status }) => status === 'open')
  .map(({ id, sequence, due_on, gross }) => ({ id, sequence, due_on, amount: gross }));

// Muda data e valor dos repasses em aberto. A soma não muda, e nenhum dinheiro se move.
export default function CardScheduleDialog({ sale, onClose, onSaved }: { sale: CardSale; onClose: () => void; onSaved: () => Promise<unknown> }) {
  const form = useApiForm({});
  const [rows, setRows] = useState(() => openRows(sale));
  const [version, setVersion] = useState(sale.version);
  const [reloading, setReloading] = useState(false);
  const total = openRows(sale).reduce((sum, row) => sum + toCents(row.amount), 0);
  const [reason, setReason] = useState('');
  const missing = total - rows.reduce((sum, row) => sum + toCents(row.amount), 0);
  const change = (index: number, next: Partial<(typeof rows)[number]>) => {
    if (form.errors._form && !form.conflict) form.clearErrors('_form');
    setRows(rows.map((row, position) => position === index ? { ...row, ...next } : row));
  };

  // A agenda de outra pessoa substitui a desta janela. O motivo digitado fica.
  if (reloading && sale.version !== version) {
    setReloading(false);
    setVersion(sale.version);
    setRows(openRows(sale));
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    void form.submit('post', `@/financeiro/cartoes-a-receber/${sale.id}/agenda`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      version, reason, schedule: rows.map(({ id, due_on, amount }) => ({ id, due_on, amount })),
    });
  }

  return <Modal open bootstrap manageFocus form title="Ajustar agenda" onClose={onClose}>
    <form className="business-form" noValidate onSubmit={submit}>
      <p className="entry-dialog__subject">{sale.terminal}, {sale.modality_label}, {formatCents(total)} a repassar</p>
      <div className="entry-lines business-form__control-start" role="group" aria-label="Repasses em aberto">{rows.map((row, index) => <div key={row.id} className="card-sale__row">
        <strong>{row.sequence}</strong>
        <DateField label="Data prevista" layout="stacked" required min={sale.sold_on} value={row.due_on} error={form.errors[`schedule.${index}.due_on`]}
          onChange={(due_on) => change(index, { due_on })} />
        <MoneyField label="Valor" layout="stacked" required value={row.amount} error={form.errors[`schedule.${index}.amount`]}
          onValueChange={(amount) => change(index, { amount })} /><small />
      </div>)}</div>
      <p className="formField__hint business-form__control-start">A soma precisa continuar {formatCents(total)}. As taxas previstas são recalculadas.</p>
      {(missing !== 0 || form.errors.schedule) && <p role="alert" className="formField__error business-form__control-start">{missing === 0 ? form.errors.schedule
        : missing > 0 ? `Faltam ${formatCents(missing)} nos repasses.` : `Os repasses passam ${formatCents(-missing)} do total.`}</p>}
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
