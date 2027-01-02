import { useContext, useEffect, useId, useRef, useState, type FormEvent } from 'react';
import CardBox from '@/components/CardBox/CardBox';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import CollapsePanel from '@/components/CollapsePanel/CollapsePanel';
import CompactButton from '@/components/CompactButton/CompactButton';
import FormField from '@/components/FormField/FormField';
import FormTable from '@/components/FormTable/FormTable';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import { RecordTabTitle } from '@/components/PageTabs/RecordTabs';
import { RecordFormContext } from '@/components/PageTabs/RecordTabsContext';
import TableLabel from '@/components/TableLabel/TableLabel';
import TextArea from '@/components/TextArea/TextArea';
import TotalCards from '@/components/TotalCards/TotalCards';
import { useUnsavedChanges } from '@/components/UnsavedChanges/useUnsavedChanges';
import { useApiForm } from '@/hooks/useApiForm';
import { addMonths, formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, fromCents, percentCents, percentValue, toCents } from '@/utils/money';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import DueDate from '@/app/modules/finance/shared/DueDate';
import EntryInstallments from './EntryInstallments';
import EntryItems from './EntryItems';
import { statusLabels, useEntryScope, type RenegotiationPage } from './Entry.types';
import { composeEntry, emptyInstallment, itemPayload, type InstallmentState, type ItemState } from './entryMath';
import './Entries.css';

type Mode = 'amount' | 'percent';
type Adjustment = { mode: Mode; value: string };
const none = { discount: '0.00', freight: '0.00', other_costs: '0.00', other_expenses: '0.00' };

// Correção e desconto, em reais ou em percentual do saldo.
function AdjustmentFields({ label, name, state, cents, error, onChange }: {
  label: string; name: string; state: Adjustment; cents: number; error?: string; onChange: (state: Adjustment) => void;
}) {
  return <>
    <div data-span="3"><Select label={`Tipo ${name}`} layout="stacked" value={state.mode} onChange={(mode) => onChange({ mode: mode as Mode, value: '' })}
      options={[{ value: 'amount', label: 'Valor (R$)' }, { value: 'percent', label: 'Percentual (%)' }]} /></div>
    <div data-span="3">{state.mode === 'amount'
      ? <MoneyField label={label} layout="stacked" value={state.value || '0.00'} onValueChange={(value) => onChange({ ...state, value })} error={error} />
      : <><Field label={`${label} (%)`} layout="stacked" inputMode="decimal" maxLength={6} placeholder="0,00" value={state.value}
        error={/^\d+\.\d{2}$/.test(percentValue(state.value)) ? error : 'Use um percentual com até duas casas decimais.'}
        onChange={(event) => onChange({ ...state, value: event.target.value.replace(/[^\d,.]/g, '') })} />
      {cents > 0 && <p className="formField__hint entry-line__hint">{formatCents(cents)} sobre o saldo</p>}</>}</div>
  </>;
}

// Encerra o saldo das parcelas escolhidas e gera outro título, com ajustes, novos itens e novas parcelas.
export default function RenegotiationForm({ entry, installment_ids: chosen, carried, not_before: notBefore }: RenegotiationPage) {
  const id = useId();
  const { text, options, abilities } = useEntryScope();
  const record = useContext(RecordFormContext);
  const setDirty = useUnsavedChanges();
  const submission = useSubmissionKey();
  const form = useApiForm({});
  const { errors, processing } = form;
  const element = useRef<HTMLFormElement>(null);
  const [date, setDate] = useState(options.today);
  const [chosenCompetence, setCompetence] = useState<string>();
  const [description, setDescription] = useState(entry.description ?? entry.items[0]?.description ?? '');
  const [document, setDocument] = useState(entry.document_number ?? '');
  const [notes, setNotes] = useState('');
  const [correction, setCorrection] = useState<Adjustment>({ mode: 'amount', value: '' });
  const [discount, setDiscount] = useState<Adjustment>({ mode: 'amount', value: '' });
  const [interest, setInterest] = useState('0.00');
  const [fine, setFine] = useState('0.00');
  const [items, setItems] = useState<ItemState[]>([]);
  const [rows, setRows] = useState<InstallmentState[]>(() => [{ ...emptyInstallment(addMonths(options.today, 1)), follows: true }]);
  const [reason, setReason] = useState('');
  const [confirmed, setConfirmed] = useState(false);

  const competence = chosenCompetence ?? date.slice(0, 7);
  const leaving = entry.installments.filter((row) => chosen.includes(row.id));
  const balance = leaving.reduce((sum, row) => sum + toCents(row.balance), 0);
  const amountOf = ({ mode, value }: Adjustment) => mode === 'amount' ? toCents(value) : percentCents(balance, value);
  const corrected = amountOf(correction);
  const reduced = amountOf(discount);
  const charges = toCents(interest) + toCents(fine);
  const compose = (list: ItemState[]) => composeEntry(list, none, { generalDiscount: false, generalCharges: true, charges: [] });
  const added = compose(items).net;
  const net = balance + corrected + charges - reduced + added;
  const installments = rows.map((row) => rows.length === 1 && row.follows ? { ...row, amount: fromCents(Math.max(0, net)) } : row);

  function change(prefix?: string) {
    if (prefix) form.clearErrorsUnder(prefix);
    setDirty(true);
  }

  useEffect(() => {
    if (!Object.keys(errors).length) return;
    const field = element.current?.querySelector<HTMLElement>('[aria-invalid="true"]');
    (field ?? element.current?.querySelector<HTMLElement>('.formField__error'))?.scrollIntoView({ block: 'center' });
    field?.focus({ preventScroll: true });
  }, [errors]);

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (event.target !== event.currentTarget) return;
    const value = ({ mode, value: typed }: Adjustment) => mode === 'amount' ? typed || '0.00' : percentValue(typed);
    void form.submit('post', `${text.path}/${entry.id}/renegociacao`, { afterSave: async () => { await record?.saved(); } }, {
      installment_ids: chosen, version: entry.version, submission_key: submission, renegotiated_on: date, competence, description: description.trim() || null,
      document_number: document || null, notes: notes || null, reason: reason.trim(), confirmed,
      correction_mode: correction.mode, correction: value(correction), discount_mode: discount.mode, discount: value(discount), interest, fine,
      items: items.map((row) => itemPayload(row)),
      installments: installments.map((row) => ({
        key: row.key, due_on: row.due_on, amount: row.amount, description: row.description || null, document_number: row.document_number || null,
        payment_method_id: row.payment_method_id || null,
      })),
    });
  }

  return <section className="record-tabs__editor entry-form">
    <RecordTabTitle>Renegociar {text.entry} {entry.number}</RecordTabTitle>
    <CardBox>
      <form ref={element} className="business-form" noValidate onSubmit={submit}
        onInput={(event) => { if (event.currentTarget.contains(event.target as Node) && !(event.target as Element).closest('.form-table__selection')) change(); }}>
        <section className="business-form__section entry-table" aria-label="Título original">
          <p className="entry-dialog__subject">{[entry.description ?? entry.items[0]?.description, entry.counterparty.label].filter(Boolean).join(', ')}</p>
          <FormTable label="Parcelas para renegociar" title="Parcelas para renegociar" striped columnCount={6} header={<>
            <th scope="col" className="form-table__wide entry-cell--sequence">Parcela</th><th scope="col">Vencimento</th><th scope="col" className="form-table__wide form-table__short">Situação</th>
            <th scope="col" className="form-table__wide form-table__amount">Valor</th><th scope="col" className="form-table__wide form-table__amount">{text.paid}</th><th scope="col" className="form-table__amount">A renegociar</th></>}>
            {leaving.map((row) => {
              const label = <TableLabel tone={statusLabels[row.status].tone}>{statusLabels[row.status].label}</TableLabel>;
              return <tr key={row.id}><td className="form-table__wide entry-cell--sequence">{row.sequence}/{entry.last_sequence}</td>
                <td><small className="form-table__narrow entry-marks">Parcela {row.sequence}/{entry.last_sequence}, {formatMoney(row.amount)}</small><DueDate on={row.due_on} late={row.overdue} /><span className="form-table__narrow">{label}</span></td><td className="form-table__wide form-table__short">{label}</td>
                <td className="form-table__wide form-table__amount">{formatMoney(row.amount)}</td><td className="form-table__wide form-table__amount">{formatCents(toCents(row.settled) - toCents(row.reduced))}{toCents(row.reduced) > 0 && <small className="entry-marks">Desconto {formatMoney(row.reduced)}</small>}</td>
                <td className="form-table__amount"><strong>{formatMoney(row.balance)}</strong></td></tr>;
            })}
          </FormTable>
          <CollapsePanel title="Classificação do saldo" summary={<small>{formatCents(balance)}</small>}>
            <div className="entry-panel"><FormTable label="Classificação do saldo" title="Plano de contas e centro de custos seguem os do título original" striped columnCount={3} header={<>
              <th scope="col">Origem</th><th scope="col">Plano de contas</th><th scope="col" className="form-table__amount">Saldo</th></>}>
              {carried.map((row, index) => <tr key={index}><td>{row.description}</td>
                <td>{row.plan ?? 'Não informado'}{row.centers.filter(({ name }) => name).map(({ name, amount }) => <small key={name} className="entry-marks">{name}, {formatMoney(amount)}</small>)}</td>
                <td className="form-table__amount">{formatMoney(row.amount)}</td></tr>)}
            </FormTable></div>
          </CollapsePanel>
        </section>

        {abilities.adjust_charges && <MainFormSection title="Ajuste de valores">
          <div className="form-grid">
            <AdjustmentFields label="Correção" name="de correção" state={correction} cents={corrected} error={errors.correction}
              onChange={(next) => { setCorrection(next); change('correction'); }} />
            <AdjustmentFields label="Desconto" name="de desconto" state={discount} cents={reduced} onChange={(next) => { setDiscount(next); change('discount'); }}
              error={errors.discount ?? (reduced > balance ? 'O desconto não pode passar do saldo.' : undefined)} />
            <div data-span="3"><MoneyField label="Juros" layout="stacked" value={interest} onValueChange={(next) => { setInterest(next); change('interest'); }} error={errors.interest} /></div>
            <div data-span="3"><MoneyField label="Multa" layout="stacked" value={fine} onValueChange={(next) => { setFine(next); change('fine'); }} error={errors.fine} /></div>
          </div>
        </MainFormSection>}

        {abilities.create && <section className="business-form__section entry-table" aria-label="Novos itens">
          <EntryItems label="Novos itens" required={false} items={items} compose={compose} errors={errors} perItemCharges={false} generalDiscount={false}
            onChange={(next) => { setItems(next); change('items'); }} />
        </section>}

        <MainFormSection title="Novo título">
          <Field label="Descrição" maxLength={180} value={description} error={errors.description} onChange={(event) => { setDescription(event.target.value); change('description'); }} />
          <DateField label="Data da renegociação" required value={date} min={notBefore} max={options.today} error={errors.renegotiated_on}
            onChange={(next) => { setDate(next); change('renegotiated_on'); form.clearErrors('competence'); }} />
          <DateField label="Competência" month required value={competence} error={errors.competence} onChange={(next) => { setCompetence(next); change('competence'); }} />
          <Field label="Documento" maxLength={60} value={document} error={errors.document_number} onChange={(event) => { setDocument(event.target.value); change('document_number'); }} />
        </MainFormSection>

        <section className="business-form__section entry-table" aria-label="Novas parcelas">
          <EntryInstallments label="Novas parcelas" installments={installments} net={net} issued={date} details={[]} errors={errors} canceled={false}
            onChange={(next) => { setRows(next); change('installments'); }} />
          <TotalCards totals={[
            { label: 'Saldo transferido', value: formatCents(balance) },
            ...(corrected + charges > 0 ? [{ label: 'Correção, juros e multa', value: `+ ${formatCents(corrected + charges)}` }] : []),
            ...(reduced > 0 ? [{ label: 'Desconto', value: `- ${formatCents(reduced)}`, ...(reduced > balance ? { tone: 'danger' as const } : {}) }] : []),
            ...(added > 0 ? [{ label: 'Novos itens', value: `+ ${formatCents(added)}` }] : []),
            { label: 'Total do novo título', value: formatCents(Math.max(0, net)) },
          ]} />
        </section>

        <MainFormSection title="Confirmação">
          <Field label="Motivo" required maxLength={500} value={reason} error={errors.reason} onChange={(event) => { setReason(event.target.value); change('reason'); }} />
          <FormField id={id + 'notes'} label="Observações" layout="horizontal" error={errors.notes}>
            <TextArea id={id + 'notes'} rows={2} maxLength={2000} value={notes} onChange={(event) => { setNotes(event.target.value); change('notes'); }} />
          </FormField>
          <div className="business-form__control-start">
            <ChoiceControl type="checkbox" tone="primary" id={id + 'confirmed'} checked={confirmed} invalid={Boolean(errors.confirmed)}
              describedBy={errors.confirmed ? id + 'confirmed-error' : undefined} onChange={(next) => { setConfirmed(next); change('confirmed'); }}
              label={`Confirmo: ${formatCents(balance)} saem deste título, e o novo fica em ${formatCents(Math.max(0, net))}`} />
            {errors.confirmed && <p id={id + 'confirmed-error'} role="alert" className="formField__error">{errors.confirmed}</p>}
          </div>
        </MainFormSection>
        {errors._form && <p className="formField__error" role="alert">{errors._form}</p>}
        {form.conflict && <p className="entry-links business-form__control-start"><CompactButton icon="fa-refresh" onClick={() => void record?.refresh?.()}>Carregar versão atual</CompactButton>
          <span className="formField__hint">O que você digitou será descartado.</span></p>}
        <MainFormActions submit="Renegociar" processing={processing} />
      </form>
    </CardBox>
  </section>;
}

// Recarregado o título, a ficha recomeça com o saldo atual.
export function RenegotiationRecord(page: RenegotiationPage) {
  return <RenegotiationForm key={`${page.entry.version}-${page.installment_ids.join()}`} {...page} />;
}
