import { useState } from 'react';
import Button from '@/components/Button/Button';
import EditableTable from '@/components/FormTable/EditableTable';
import FormTable from '@/components/FormTable/FormTable';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import RowDialog from '@/components/Modal/RowDialog';
import TableLabel from '@/components/TableLabel/TableLabel';
import type { ApiErrors } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents, toCents } from '@/utils/money';
import DueDate from '@/app/modules/finance/shared/DueDate';
import { emptyInstallment, generateInstallments, rowErrors, type InstallmentState } from './entryMath';
import { statusLabels, useEntryScope, type InstallmentDetails } from './Entry.types';

// Com parcelas já digitadas, gerar pode trocar todas ou só distribuir o que falta. A simulação acompanha os campos.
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
  return <RowDialog title="Gerar parcelas" saveLabel="Gerar" disabled={!rows.length} onClose={onClose} onSave={() => { onGenerate(rows, keep); return true; }}>
    <div className="form-grid">
      {several && replaceable && <Select label="Parcelas atuais" layout="stacked" value={keep ? 'keep' : 'replace'} onChange={(choice) => { setKeep(choice === 'keep'); setValue(undefined); }}
        options={[{ value: 'keep', label: 'Manter e acrescentar' }, { value: 'replace', label: 'Substituir' }]} />}
      <div data-span="4"><DateField label="Primeiro vencimento" layout="stacked" required value={first} onChange={setFirst} /></div>
      <div data-span="4" data-initial-focus><Field label="Quantidade de parcelas" layout="stacked" required inputMode="numeric" maxLength={3} value={count}
        onChange={(event) => setCount(event.target.value.replace(/\D/g, ''))} error={count && (amount < 1 || amount > 120) ? 'Use de 1 a 120 parcelas.' : undefined} /></div>
      <div data-span="4"><MoneyField label="Valor a dividir" layout="stacked" required value={fromCents(total)} onValueChange={setValue} /></div>
      <div data-span="6"><Select label="Periodicidade" layout="stacked" value={interval} onChange={(choice) => setInterval(choice as 'month' | 'days')}
        options={[{ value: 'month', label: 'Mensal' }, { value: 'days', label: 'A cada número de dias' }]} /></div>
      {interval === 'days' && <div data-span="6"><Field label="Intervalo de dias" layout="stacked" required inputMode="numeric" maxLength={3} value={days}
        onChange={(event) => setDays(event.target.value.replace(/\D/g, ''))} /></div>}
      <div data-span="6"><Select label="Forma prevista" layout="stacked" searchable value={forecast} onChange={setForecast} options={[{ value: '', label: 'Não informada' }, ...options.methods]} /></div>
      <div data-span="6"><Field label="Descrição" layout="stacked" maxLength={255} value={description} onChange={(event) => setDescription(event.target.value)} /></div>
    </div>
    {rows.length ? <div className="entry-simulation">
      <FormTable label="Simulação das parcelas" title="Simulação" striped columnCount={3} header={<><th scope="col">Parcela</th><th scope="col">Vencimento</th><th scope="col">Valor</th></>}>
        {rows.map((row, index) => <tr key={row.key}><td>{index + 1}/{rows.length}</td><td>{formatDate(row.due_on)}</td><td>{formatMoney(row.amount)}</td></tr>)}
      </FormTable>
    </div> : <p className="formField__hint" role="status">{total < 1 ? net < 1 ? 'Adicione antes os itens ou informe o valor a dividir.' : 'Informe o valor a dividir.'
      : first ? 'Confira a quantidade e o intervalo.' : 'Informe o primeiro vencimento para ver a simulação.'}</p>}
  </RowDialog>;
}

function InstallmentDialog({ initial, position, readOnly, datesOnly, locked, settled, billed, issued, suggest, errors, onSave, onClose }: {
  initial: InstallmentState; position: number; readOnly: boolean; datesOnly: boolean; locked: boolean; settled: boolean; billed: boolean; issued: string;
  // Próxima parcela em branco, depois de guardar a atual.
  suggest: (after: InstallmentState) => InstallmentState;
  errors: ApiErrors; onSave: (row: InstallmentState) => void; onClose: () => void;
}) {
  const { options } = useEntryScope();
  const [draft, setDraft] = useState(initial);
  const [adding] = useState(position < 0);
  const [attempted, setAttempted] = useState(false);
  const change = (next: Partial<InstallmentState>) => setDraft({ ...draft, ...next });
  const missing = (): ApiErrors => ({
    // A parcela do faturamento vence no dia da fatura, mesmo com a emissão depois dele.
    ...(billed ? {} : !draft.due_on ? { due_on: 'Informe o vencimento.' } : issued && draft.due_on < issued ? { due_on: 'O vencimento não pode ser anterior à emissão.' } : {}),
    ...(toCents(draft.amount) > 0 ? {} : { amount: 'Informe um valor maior que zero.' }),
  });
  // Corrigido o campo, o erro dele sai na hora.
  const failed = { ...(position < 0 || draft !== initial ? {} : rowErrors(errors, `installments.${position}.`)), ...(attempted ? missing() : {}) };

  function save(again: boolean) {
    setAttempted(true);
    if (Object.keys(missing()).length) return false;
    onSave(draft);
    if (again) {
      setDraft(suggest(draft));
      setAttempted(false);
    }
    return true;
  }

  return <RowDialog title={adding ? 'Adicionar parcela' : 'Editar parcela'} again={adding} disabled={readOnly} onSave={save} onClose={onClose}>
    <div key={draft.key} className="form-grid">
      <div data-span="6" data-initial-focus><DateField label="Vencimento" layout="stacked" required value={draft.due_on} disabled={readOnly || settled || billed} min={issued || undefined}
        onChange={(due_on) => change({ due_on })} error={failed.due_on} /></div>
      <div data-span="6"><MoneyField label="Valor" layout="stacked" required value={draft.amount} disabled={locked || billed} onValueChange={(amount) => change({ amount })} error={failed.amount} /></div>
      <div data-span="6"><Field label="Descrição" layout="stacked" maxLength={255} value={draft.description} readOnly={readOnly || datesOnly}
        onChange={(event) => change({ description: event.target.value })} error={failed.description} /></div>
      <div data-span="6"><Field label="Documento" layout="stacked" maxLength={60} value={draft.document_number} readOnly={locked}
        onChange={(event) => change({ document_number: event.target.value })} error={failed.document_number} /></div>
      <Select label="Forma prevista" layout="stacked" searchable value={draft.payment_method_id} disabled={locked} options={[{ value: '', label: 'Não informada' }, ...options.methods]}
        onChange={(payment_method_id) => change({ payment_method_id })} error={failed.payment_method_id} />
    </div>
  </RowDialog>;
}

// Parcelas do lançamento. A soma precisa fechar com os itens, e a diferença fica sempre à vista no rodapé.
export default function EntryInstallments({ installments, net, issued, details, lastSequence, focus, errors, canceled, datesOnly = false, fixed = false, label = 'Parcelas', onChange }: {
  installments: InstallmentState[]; net: number; issued: string;
  // Maior número já usado, quando a numeração está congelada.
  lastSequence?: number; details: InstallmentDetails[]; focus?: number; errors: ApiErrors;
  canceled: boolean;
  // Só o vencimento muda: nem incluir, nem excluir, nem outros campos.
  datesOnly?: boolean;
  // Sem incluir, gerar nem excluir: a parcela única do faturamento de um cartão.
  fixed?: boolean; label?: string; onChange: (installments: InstallmentState[]) => void;
}) {
  const { options } = useEntryScope();
  const [generating, setGenerating] = useState(false);
  const [editing, setEditing] = useState<InstallmentState>();
  const rest = net - installments.reduce((sum, { amount }) => sum + toCents(amount), 0);
  const detail = (row: InstallmentState) => details.find((saved) => saved.id === row.id);
  const replaceable = details.length === 0;
  const latest = installments.reduce((last, { due_on }) => due_on > last ? due_on : last, '');
  const nextDue = (after: string) => after && generateInstallments({ first: after, count: 2, interval: 'month', days: 30, total: 2, description: '', method: '' })[1].due_on;
  const added = installments.filter(({ id: saved }) => saved === undefined);
  const number = (row: InstallmentState, index: number) => lastSequence === undefined ? index + 1
    : detail(row)?.sequence ?? lastSequence + 1 + added.indexOf(row);
  const last = lastSequence === undefined ? installments.length : lastSequence + added.length;
  const methodOf = (row: InstallmentState) => options.methods.find(({ value }) => value === row.payment_method_id)?.label ?? detail(row)?.method ?? 'Não informada';
  const failure = (index: number) => Object.values(rowErrors(errors, `installments.${index}.`))[0];
  const saved = editing && detail(editing);

  function save(row: InstallmentState) {
    const others = installments.filter(({ key }) => key !== row.key);
    const next = { ...row, follows: !row.billed && !others.length && toCents(row.amount) === net };
    onChange(installments.length === others.length ? [...installments, next] : installments.map((current) => current.key === row.key ? next : current));
  }

  return <>
    <EditableTable label={label} required={!canceled && !datesOnly} error={errors.installments} rowInvalid={(index) => failure(index) !== undefined}
      rows={installments} rowKey={({ key }) => key} rowName={(row, index) => `parcela ${number(row, index)}`} readOnly={canceled || datesOnly}
      empty="Nenhuma parcela adicionada." addLabel="Adicionar parcela" editLabel="Editar"
      actions={!fixed && (replaceable || rest > 0) && <Button tone="primary" iconOnly leftIconClass="fa fa-bolt" title="Gerar parcelas" aria-label="Gerar parcelas" aria-haspopup="dialog"
        onClick={() => setGenerating(true)} />}
      onAdd={fixed ? undefined : () => setEditing(emptyInstallment(nextDue(latest), fromCents(Math.max(0, rest))))} onEdit={canceled ? undefined : setEditing}
      onRemove={fixed ? undefined : (keys) => onChange(installments.filter(({ key }) => !keys.includes(key)))}
      removable={(row) => !detail(row)?.has_history && !detail(row)?.changes.length}
      highlighted={(row) => installments.length > 1 && focus !== undefined && focus === row.id}
      totals={[
        ...(installments.length && rest !== 0 ? [{ label: rest > 0 ? 'Faltam' : 'Excedem', value: formatCents(Math.abs(rest)), tone: 'danger' as const }] : []),
        { label: 'Total', value: formatCents(net - rest) },
      ]} columns={[
        { label: 'Parcela', className: 'form-table__wide entry-cell--sequence', render: (row, index) => `${number(row, index)}/${last}` },
        { label: 'Vencimento', render: (row, index) => {
          const current = detail(row);
          return <><small className="form-table__narrow entry-marks">Parcela {number(row, index)}/{last}{current && `, ${statusLabels[current.status].label}`}</small>{row.due_on ? <DueDate on={row.due_on} late={Boolean(current?.overdue) && current?.due_on === row.due_on} /> : 'Não informado'}
            {current && current.due_on !== current.original_due_on && <small className="entry-marks">Original {formatDate(current.original_due_on)}</small>}
            {failure(index) && <span role="alert" className="formField__error">{failure(index)}</span>}</>;
        } },
        { label: 'Descrição', className: 'form-table__wide', render: ({ description }) => description },
        { label: 'Documento', className: 'form-table__wide', render: ({ document_number: document }) => document },
        { label: 'Forma prevista', className: 'form-table__wide', render: methodOf },
        ...(details.length ? [{ label: 'Situação', className: 'form-table__wide form-table__short', render: (row: InstallmentState) => {
          const current = detail(row);
          return current ? <TableLabel tone={statusLabels[current.status].tone}>{statusLabels[current.status].label}</TableLabel> : 'Nova';
        } }] : []),
        { label: 'Valor', className: 'form-table__amount', render: (row) => <>{formatMoney(row.amount)}
          {toCents(detail(row)?.renegotiated) > 0 && <small className="entry-marks">Renegociado {formatMoney(detail(row)?.renegotiated)}</small>}
          {detail(row)?.status === 'partial' && <small className="entry-marks">Saldo {formatMoney(detail(row)?.balance ?? '0')}</small>}</> },
      ]} />
    {editing && <InstallmentDialog initial={editing} position={installments.findIndex(({ key }) => key === editing.key)} readOnly={canceled} datesOnly={datesOnly} billed={Boolean(editing.billed)} settled={saved?.status === 'settled' || saved?.status === 'renegotiated'}
      locked={canceled || datesOnly || (saved !== undefined && (saved.settled !== '0.00' || saved.renegotiated !== '0.00'))} issued={issued} errors={errors} onSave={save} onClose={() => setEditing(undefined)}
      suggest={(after) => emptyInstallment(nextDue(after.due_on > latest ? after.due_on : latest), fromCents(Math.max(0, rest - toCents(after.amount))))} />}
    {generating && <GenerateDialog due={installments[0]?.due_on ?? ''} next={nextDue(latest)} net={net} rest={rest} several={installments.length > 0} replaceable={replaceable}
      method={installments[0]?.payment_method_id ?? ''} onClose={() => setGenerating(false)} onGenerate={(rows, keep) => onChange(keep ? [...installments, ...rows] : rows)} />}
  </>;
}
