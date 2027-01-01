import { useId, useState } from 'react';
import Button from '@/components/Button/Button';
import CompactButton from '@/components/CompactButton/CompactButton';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import Modal from '@/components/Modal/Modal';
import TableLabel from '@/components/TableLabel/TableLabel';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents, toCents } from '@/utils/money';
import { emptyInstallment, generateInstallments, type InstallmentState } from './entryMath';
import { statusLabels, useEntryScope, type InstallmentDetails } from './Entry.types';

// Com parcelas já digitadas, gerar pode trocar todas ou só distribuir o que falta.
function GenerateDialog({ due, next, net, rest, several, replaceable, method, onGenerate, onClose }: {
  // Mantidas as atuais, as novas seguem a última parcela.
  due: string; next: string; net: number; rest: number; several: boolean; replaceable: boolean; method: string;
  onGenerate: (rows: InstallmentState[], keep: boolean) => void; onClose: () => void;
}) {
  const { options } = useEntryScope();
  const [count, setCount] = useState('2');
  const [interval, setInterval] = useState<'month' | 'days'>('month');
  const [days, setDays] = useState('30');
  const [description, setDescription] = useState('');
  const [forecast, setForecast] = useState(method);
  const [keep, setKeep] = useState(!replaceable || (several && rest > 0));
  const [value, setValue] = useState<string>();
  const [chosenFirst, setFirst] = useState<string>();
  const first = chosenFirst ?? (keep ? next : due);
  const total = value === undefined ? Math.max(0, keep ? rest : net) : toCents(value);
  const amount = Number(count);
  const valid = first && Number.isInteger(amount) && amount >= 1 && amount <= 120 && total >= amount
    && (interval === 'month' || (Number.isInteger(Number(days)) && Number(days) >= 1 && Number(days) <= 365));
  const rows = valid ? generateInstallments({ first, count: amount, interval, days: Number(days), total, description, method: forecast }) : [];
  return <Modal open bootstrap manageFocus form title="Parcelar" onClose={onClose} footer={(dismiss) => <>
    <Button tone="white" onClick={() => void dismiss()}>Cancelar</Button>
    <Button tone="primary" disabled={!rows.length} onClick={() => onGenerate(rows, keep)}>Gerar parcelas</Button>
  </>}>
    <div className="business-form">
      {several && replaceable && <Select label="Parcelas atuais" value={keep ? 'keep' : 'replace'} onChange={(next) => { setKeep(next === 'keep'); setValue(undefined); }}
        options={[{ value: 'keep', label: 'Manter e acrescentar' }, { value: 'replace', label: 'Substituir' }]} />}
      {(several || !replaceable) && <MoneyField label="Valor a distribuir" required value={fromCents(total)} onValueChange={setValue} />}
      <Field label="Quantidade" required compact inputMode="numeric" maxLength={3} value={count} onChange={(event) => setCount(event.target.value.replace(/\D/g, ''))}
        error={count && (amount < 1 || amount > 120) ? 'Use de 1 a 120 parcelas.' : undefined} />
      <DateField label="Primeiro vencimento" required value={first} onChange={setFirst} />
      <Select label="Periodicidade" value={interval} onChange={(value) => setInterval(value as 'month' | 'days')}
        options={[{ value: 'month', label: 'Mensal' }, { value: 'days', label: 'A cada número de dias' }]} />
      {interval === 'days' && <Field label="Dias entre parcelas" compact inputMode="numeric" maxLength={3} value={days}
        onChange={(event) => setDays(event.target.value.replace(/\D/g, ''))} />}
      <Field label="Descrição" maxLength={255} value={description} onChange={(event) => setDescription(event.target.value)} />
      <Select label="Forma prevista" searchable value={forecast} onChange={setForecast} options={[{ value: '', label: 'Não informada' }, ...options.methods]} />
      <p className="formField__hint" role="status">{rows.length
        ? `${rows.length} ${rows.length === 1 ? 'parcela' : 'parcelas'} de ${formatMoney(rows[rows.length - 1].amount)}${rows[0].amount === rows[rows.length - 1].amount ? '' : ` a ${formatMoney(rows[0].amount)}`}, de ${formatDate(rows[0].due_on)} a ${formatDate(rows[rows.length - 1].due_on)}. Total ${formatCents(total)}.`
        : net < 1 ? 'Informe antes o valor dos itens.' : total < 1 ? 'Informe o valor a distribuir.' : 'Confira a quantidade e as datas.'}</p>
    </div>
  </Modal>;
}

// Uma parcela acompanha o valor do lançamento. Com várias, a soma precisa fechar, e a diferença fica sempre à vista.
export default function EntryInstallments({ installments, net, issued, details, lastSequence, focus, errors, canceled, onReschedule, onChange }: {
  installments: InstallmentState[]; net: number; issued: string;
  // Maior número já usado, quando a numeração está congelada.
  lastSequence?: number; details: InstallmentDetails[]; focus?: number; errors: ApiErrors;
  // Abre o reparcelamento de uma parcela salva e com saldo.
  onReschedule?: (installment: InstallmentDetails) => void;
  canceled: boolean; onChange: (installments: InstallmentState[]) => void;
}) {
  const id = useId();
  const { options } = useEntryScope();
  const [generating, setGenerating] = useState(false);
  const single = installments.length === 1;
  const rest = net - installments.reduce((sum, { amount }) => sum + toCents(amount), 0);
  const update = (key: string, change: Partial<InstallmentState>) => onChange(installments.map((row) => row.key === key ? { ...row, ...change } : row));
  const methods = [{ value: '', label: 'Não informada' }, ...options.methods];
  const detail = (row: InstallmentState) => details.find((saved) => saved.id === row.id);
  const settled = details.some((row) => row.settled !== '0.00');
  const due = installments[installments.length - 1]?.due_on ?? '';
  const replaceable = details.length === 0;
  const latest = installments.filter((row) => toCents(row.amount) > 0).reduce((last, { due_on }) => due_on > last ? due_on : last, '');
  const next = latest && generateInstallments({ first: latest, count: 2, interval: 'month', days: 30, total: 2, description: '', method: '' })[1].due_on;
  const added = installments.filter(({ id: saved }) => saved === undefined);
  const number = (row: InstallmentState, index: number) => lastSequence === undefined ? index + 1
    : detail(row)?.sequence ?? lastSequence + 1 + added.indexOf(row);
  const last = lastSequence === undefined ? installments.length : lastSequence + added.length;

  return <>
    <div className="entry-lines" role="group" aria-labelledby={id}>
      <span id={id} hidden>Parcelas</span>
      {installments.map((row, index) => {
        const saved = detail(row);
        const locked = canceled || (saved !== undefined && saved.settled !== '0.00');
        const prefix = `installments.${index}.`;
        return <div key={row.key} className="entry-line entry-line--due" data-highlight={(!single && focus !== undefined && focus === row.id) || undefined}>
          {(!single || saved) && <div className="entry-line__status"><strong>{number(row, index)}/{last}</strong>
            {saved && <TableLabel tone={saved.overdue ? 'danger' : statusLabels[saved.status].tone}>
              {saved.overdue ? 'Vencida' : statusLabels[saved.status].label}</TableLabel>}
            {saved?.status === 'partial' && <small>Saldo {formatMoney(saved.balance)}</small>}
            {saved && saved.due_on !== saved.original_due_on && <small>Vencimento original {formatDate(saved.original_due_on)}</small>}</div>}
          <DateField label="Vencimento" layout="stacked" required value={row.due_on} disabled={locked || saved !== undefined} min={issued || undefined}
            onChange={(due_on) => update(row.key, { due_on })} error={errors[prefix + 'due_on']} />
          <MoneyField label="Valor da parcela" layout="stacked" required value={row.amount} disabled={locked} readOnly={single && !settled}
            onValueChange={(amount) => update(row.key, { amount })} error={errors[prefix + 'amount'] && single && net <= 0
              ? net < 0 ? undefined : 'O valor do lançamento precisa ser maior que zero.' : errors[prefix + 'amount']} />
          <Select label="Forma prevista" layout="stacked" searchable value={row.payment_method_id} disabled={locked} options={methods}
            onChange={(payment_method_id) => update(row.key, { payment_method_id })} error={errors[prefix + 'payment_method_id']} />
          <Field label="Descrição" layout="stacked" maxLength={255} value={row.description} readOnly={canceled}
            onChange={(event) => update(row.key, { description: event.target.value })} error={errors[prefix + 'description']} />
          {(!single || row.document_number) && <Field label="Documento" layout="stacked" maxLength={60} value={row.document_number} readOnly={locked}
            onChange={(event) => update(row.key, { document_number: event.target.value })} error={errors[prefix + 'document_number']} />}
          {(saved || !single) && <div className="entry-line__actions">
            {saved && onReschedule && (saved.status === 'open' || saved.status === 'partial') && <Button tone="white" size="sm" className="entry-line__reschedule" title="Reparcelar o saldo"
              aria-label={`Mudar vencimento da parcela ${number(row, index)}`} aria-haspopup="dialog" onClick={() => onReschedule(saved)}>Mudar vencimento</Button>}
            {!single && !canceled && <Button tone="danger" iconOnly leftIconClass="fa fa-trash" title="Remover parcela" disabled={saved && (saved.has_history || saved.changes.length > 0)}
            aria-label={`Remover parcela ${number(row, index)}`} onClick={() => onChange(installments.filter(({ key }) => key !== row.key))} />}
          </div>}
        </div>;
      })}
    </div>
    {!canceled && <div className="entry-links">
      {(replaceable || rest > 0) && <CompactButton icon="fa-list-ol" aria-haspopup="dialog" onClick={() => setGenerating(true)}>Parcelar</CompactButton>}
      <CompactButton icon="fa-plus" onClick={() => onChange([...installments, emptyInstallment(due, fromCents(Math.max(0, rest)))])}>Adicionar parcela</CompactButton>
      {!single && rest !== 0 && <span role="status" className="formField__error">{rest > 0 ? 'Faltam' : 'Excedem'} {formatCents(Math.abs(rest))}</span>}
      {!single && rest === 0 && <span role="status" className="formField__hint">Parcelas somam {formatCents(net)}</span>}
    </div>}
    {errors.installments && <p role="alert" className="formField__error">{errors.installments}</p>}
    {generating && <GenerateDialog due={installments[0]?.due_on ?? ''} next={next} net={net} rest={rest} several={!single} replaceable={replaceable}
      method={installments[0]?.payment_method_id ?? ''} onClose={() => setGenerating(false)} onGenerate={(rows, keep) => {
        // Linhas ainda sem valor dão lugar às geradas.
        onChange(keep ? [...installments.filter((row) => row.id !== undefined || toCents(row.amount) > 0), ...rows] : rows);
        setGenerating(false);
      }} />}
  </>;
}
