import { useState, type FormEvent } from 'react';
import Button from '@/components/Button/Button';
import CompactButton from '@/components/CompactButton/CompactButton';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import { useApiForm } from '@/hooks/useApiForm';
import { formatCents, toCents } from '@/utils/money';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import type { Option } from '@/app/modules/finance/shared/Finance.types';
import { cardModalities } from '@/app/modules/finance/entries/Entry.types';
import { newKey } from '@/app/modules/finance/entries/entryMath';
import { receivablesPath } from './CardClearing.types';

const blank = () => ({ key: newKey(), sold_on: '', due_on: '', description: '', receipt: '', gross: '0.00', fee: '0.00' });

// Repasses de vendas anteriores ao sistema. Entram na agenda e no saldo da maquineta, sem gerar receita.
export default function CardOpeningDialog({ terminals, today, onClose, onSaved }: {
  terminals: Option[]; today: string; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const form = useApiForm({});
  const { errors } = form;
  const submission = useSubmissionKey();
  const [terminal, setTerminal] = useState(terminals.length === 1 ? terminals[0].value : '');
  const [modality, setModality] = useState('');
  const [on, setOn] = useState(today);
  const [rows, setRows] = useState(() => [blank()]);
  const change = (key: string, next: Partial<ReturnType<typeof blank>>) => setRows(rows.map((row) => row.key === key ? { ...row, ...next } : row));

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    void form.submit('post', `${receivablesPath}/cargas`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      terminal_id: terminal || null, modality: modality || null, effective_on: on, submission_key: submission,
      rows: rows.map(({ key: _, ...row }) => ({ ...row, description: row.description || null, receipt: row.receipt || null })),
    });
  }

  return <Modal open bootstrap manageFocus form size="large" title="Repasses anteriores ao sistema" onClose={onClose}>
    <form className="business-form" noValidate onSubmit={submit}>
      <p className="formField__hint business-form__control-start">Informe o que a operadora ainda deve de vendas antigas. Nenhuma receita é lançada.</p>
      <Select label="Maquineta" required searchable value={terminal} error={errors.terminal_id} onChange={setTerminal}
        options={[{ value: '', label: 'Selecione' }, ...terminals]} />
      <Select label="Modalidade" required value={modality} error={errors.modality} onChange={setModality}
        options={[{ value: '', label: 'Selecione' }, ...cardModalities]} />
      <DateField label="Início no sistema" required max={today} value={on} error={errors.effective_on} onChange={setOn} />
      {rows.map((row, index) => <section key={row.key} className="clearing" aria-label={`Repasse ${index + 1}`}><div className="clearing__fields">
        <DateField label="Data da venda" layout="stacked" required max={on} value={row.sold_on} error={errors[`rows.${index}.sold_on`]} onChange={(sold_on) => change(row.key, { sold_on })} />
        <DateField label="Previsto para" layout="stacked" required value={row.due_on} error={errors[`rows.${index}.due_on`]} onChange={(due_on) => change(row.key, { due_on })} />
        <Field label="Identificação" layout="stacked" maxLength={120} value={row.description} error={errors[`rows.${index}.description`]} onChange={(event) => change(row.key, { description: event.target.value })} />
        <Field label="Recibo" layout="stacked" maxLength={120} value={row.receipt} error={errors[`rows.${index}.receipt`]} onChange={(event) => change(row.key, { receipt: event.target.value })} />
        <MoneyField label="Valor" layout="stacked" required value={row.gross} error={errors[`rows.${index}.gross`]} onValueChange={(gross) => change(row.key, { gross })} />
        <MoneyField label="Taxa prevista" layout="stacked" value={row.fee} error={errors[`rows.${index}.fee`]} onValueChange={(fee) => change(row.key, { fee })} />
      </div>{rows.length > 1 && <Button tone="danger" iconOnly leftIconClass="fa fa-eraser" title="Remover" aria-label={`Remover repasse ${index + 1}`}
        onClick={() => setRows(rows.filter(({ key }) => key !== row.key))} />}</section>)}
      {rows.length < 100 && <CompactButton icon="fa-plus" onClick={() => setRows([...rows, blank()])}>Adicionar repasse</CompactButton>}
      <dl className="entry-summary" aria-live="polite"><div><dt>Total</dt><dd>{formatCents(rows.reduce((sum, { gross }) => sum + toCents(gross), 0))}</dd></div></dl>
      {(errors.rows ?? errors._form) && <p className="formField__error" role="alert">{errors.rows ?? errors._form}</p>}
      <MainFormActions inline processing={form.processing} onCancel={onClose} />
    </form>
  </Modal>;
}
