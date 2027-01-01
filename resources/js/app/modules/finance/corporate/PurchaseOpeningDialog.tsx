import { useState, type FormEvent } from 'react';
import Button from '@/components/Button/Button';
import CompactButton from '@/components/CompactButton/CompactButton';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import { useApiForm } from '@/hooks/useApiForm';
import { formatCents, toCents } from '@/utils/money';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import { newKey } from '@/app/modules/finance/entries/entryMath';
import { billsPath, type CardOption } from './CorporateCard.types';
import '@/app/modules/finance/cards/Cards.css';

const blank = () => ({ key: newKey(), description: '', receipt: '', purchased_on: '', closing_on: '', due_on: '', amount: '0.00' });

// Parcelas de compras anteriores ao sistema. Entram no que a empresa deve ao cartão, sem gerar despesa.
export default function PurchaseOpeningDialog({ cards, card: initial, today, onClose, onSaved }: {
  cards: CardOption[]; card: string; today: string; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const form = useApiForm({});
  const { errors } = form;
  const submission = useSubmissionKey();
  const [card, setCard] = useState(initial || (cards.length === 1 ? cards[0].value : ''));
  const [on, setOn] = useState(today);
  const [rows, setRows] = useState(() => [blank()]);
  const change = (key: string, next: Partial<ReturnType<typeof blank>>) => setRows(rows.map((row) => row.key === key ? { ...row, ...next } : row));

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    void form.submit('post', `${billsPath}/cargas`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      card_id: card || null, effective_on: on, submission_key: submission, rows: rows.map(({ key: _, ...row }) => ({ ...row, receipt: row.receipt || null })),
    });
  }

  return <Modal open bootstrap manageFocus form size="large" title="Compras anteriores ao sistema" onClose={onClose}>
    <form className="business-form" noValidate onSubmit={submit}>
      <p className="formField__hint business-form__control-start">Informe as parcelas que ainda vão entrar em fatura. Nenhuma despesa é lançada.</p>
      <Select label="Cartão" required searchable value={card} error={errors.card_id} onChange={setCard} options={[{ value: '', label: 'Selecione' }, ...cards]} />
      <DateField label="Início no sistema" required max={today} value={on} error={errors.effective_on} onChange={setOn} />
      {rows.map((row, index) => <section key={row.key} className="clearing" aria-label={`Parcela ${index + 1}`}><div className="clearing__fields">
        <Field label="Fornecedor ou compra" layout="stacked" required maxLength={120} value={row.description} error={errors[`rows.${index}.description`]} onChange={(event) => change(row.key, { description: event.target.value })} />
        <Field label="Recibo" layout="stacked" maxLength={120} value={row.receipt} error={errors[`rows.${index}.receipt`]} onChange={(event) => change(row.key, { receipt: event.target.value })} />
        <DateField label="Data da compra" layout="stacked" required max={on} value={row.purchased_on} error={errors[`rows.${index}.purchased_on`]} onChange={(purchased_on) => change(row.key, { purchased_on })} />
        <DateField label="Fecha em" layout="stacked" required value={row.closing_on} error={errors[`rows.${index}.closing_on`]} onChange={(closing_on) => change(row.key, { closing_on })} />
        <DateField label="Vence em" layout="stacked" required value={row.due_on} error={errors[`rows.${index}.due_on`]} onChange={(due_on) => change(row.key, { due_on })} />
        <MoneyField label="Valor da parcela" layout="stacked" required value={row.amount} error={errors[`rows.${index}.amount`]} onValueChange={(amount) => change(row.key, { amount })} />
      </div>{rows.length > 1 && <Button tone="danger" iconOnly leftIconClass="fa fa-eraser" title="Remover" aria-label={`Remover parcela ${index + 1}`}
        onClick={() => setRows(rows.filter(({ key }) => key !== row.key))} />}</section>)}
      {rows.length < 100 && <CompactButton icon="fa-plus" onClick={() => setRows([...rows, blank()])}>Adicionar parcela</CompactButton>}
      <dl className="entry-summary" aria-live="polite"><div><dt>Total</dt><dd>{formatCents(rows.reduce((sum, { amount }) => sum + toCents(amount), 0))}</dd></div></dl>
      {(errors.rows ?? errors._form) && <p className="formField__error" role="alert">{errors.rows ?? errors._form}</p>}
      <MainFormActions inline processing={form.processing} onCancel={onClose} />
    </form>
  </Modal>;
}
