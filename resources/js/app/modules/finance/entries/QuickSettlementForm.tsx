import { useContext, useId, useRef, useState, type FormEvent } from 'react';
import CardBox from '@/components/CardBox/CardBox';
import CompactButton from '@/components/CompactButton/CompactButton';
import FormField from '@/components/FormField/FormField';
import EditableTable from '@/components/FormTable/EditableTable';
import { DateField, Select } from '@/components/MainForm/FormFields';
import { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import { RecordTabTitle } from '@/components/PageTabs/RecordTabs';
import { RecordFormContext } from '@/components/PageTabs/RecordTabsContext';
import TextArea from '@/components/TextArea/TextArea';
import TotalCards from '@/components/TotalCards/TotalCards';
import { useUnsavedChanges } from '@/components/UnsavedChanges/useUnsavedChanges';
import { useApiForm } from '@/hooks/useApiForm';
import { useErrorFocus } from '@/hooks/useErrorFocus';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney, toCents } from '@/utils/money';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useAccountBalance } from '@/app/modules/finance/shared/useAccountBalance';
import { newSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import { useEntryScope, type BatchInstallment } from './Entry.types';
import { paymentChoices } from './settlementMath';
import './Entries.css';

// Quitação rápida: o saldo inteiro de cada parcela, com a mesma data, forma e conta. Cada uma recebe a própria baixa.
export default function QuickSettlementForm({ rows: loaded }: { rows: BatchInstallment[] }) {
  const id = useId();
  const { text, direction, options } = useEntryScope();
  const record = useContext(RecordFormContext);
  const setDirty = useUnsavedChanges();
  const [submission, setSubmission] = useState(newSubmissionKey);
  const form = useApiForm({});
  const { errors, processing } = form;
  const element = useRef<HTMLFormElement>(null);
  useErrorFocus(element, errors, processing);
  const methods = paymentChoices(options, direction).methods.filter(({ behavior }) => behavior === 'direct');
  const [removed, setRemoved] = useState<number[]>([]);
  const [on, setOn] = useState(options.today);
  const [method, setMethod] = useState(methods.length === 1 ? methods[0].value : '');
  const [account, setAccount] = useState(options.accounts.length === 1 ? options.accounts[0].value : '');
  const [notes, setNotes] = useState('');
  const [stale, setStale] = useState(false);
  const balance = useAccountBalance(direction === 'payable' ? account : '', on);
  const rows = loaded.filter((row) => !removed.includes(row.id));
  const total = rows.reduce((sum, row) => sum + toCents(row.balance), 0);
  const failure = (index: number) => errors[`installments.${index}`] ?? (toCents(rows[index]?.balance) > 0 ? undefined : 'Sem saldo em aberto.');

  function change(field: string) {
    form.clearErrorsUnder(field);
    setDirty(true);
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (event.target !== event.currentTarget) return;
    const confirmation = Object.fromEntries(new FormData(event.currentTarget));
    void form.submit('post', `${text.path}/lote/quitacao`, { afterSave: async () => { await record?.saved(); } }, {
      installments: rows.map((row) => ({ id: row.id, balance: row.balance })), effective_on: on || null, payment_method_id: method || null,
      financial_account_id: account || null, notes: notes.trim() || null, submission_key: submission, acknowledged: confirmation.acknowledged === '1',
    });
  }

  return <section className="record-tabs__editor entry-form">
    <RecordTabTitle>Quitação rápida de {text.title.toLowerCase()}</RecordTabTitle>
    <CardBox>
      <form ref={element} className="business-form" noValidate onSubmit={submit}>
        <section className="business-form__section entry-table" aria-label="Lista de títulos">
          <EditableTable label="Lista de títulos" rows={rows} rowKey={(row) => String(row.id)} rowName={(row) => `lançamento ${row.number}, parcela ${row.sequence}`}
            empty="Nenhum título na lista." error={errors.installments} rowInvalid={(index) => failure(index) !== undefined}
            onRemove={(keys) => { setRemoved([...removed, ...keys.map(Number)]); change('installments'); }}
            totals={[{ label: 'Total', value: formatCents(total) }]} columns={[
              { label: direction === 'receivable' ? 'Cliente' : 'Fornecedor', render: (row, index) => <>{row.counterparty}
                <small className="form-table__narrow entry-marks">{row.title}, {row.number}, {row.sequence}/{row.count}, vence {formatDate(row.due_on)}</small>
                {failure(index) && <span role="alert" className="formField__error">{failure(index)}</span>}</> },
              { label: 'Descrição', className: 'form-table__wide', render: (row) => row.title },
              { label: 'Número', className: 'form-table__wide entry-cell--sequence', render: (row) => row.number },
              { label: 'Parcela', className: 'form-table__wide entry-cell--sequence', render: (row) => `${row.sequence}/${row.count}` },
              { label: 'Vencimento', className: 'form-table__wide form-table__short', render: (row) => formatDate(row.due_on) },
              { label: 'Valor', className: 'form-table__wide form-table__amount', render: (row) => formatMoney(row.amount) },
              { label: 'Já quitado', className: 'form-table__wide form-table__amount', render: (row) => formatMoney(row.settled) },
              { label: 'A quitar', className: 'form-table__amount', render: (row) => <strong>{formatMoney(row.balance)}</strong> },
            ]} />
        </section>
        <MainFormSection title="Data, forma e conta de todos os títulos">
          <div className="form-grid">
            <div data-span="4"><DateField label={text.settledOn} layout="stacked" required value={on} max={options.today} error={errors.effective_on}
              onChange={(next) => { setOn(next); change('effective_on'); }} /></div>
            <div data-span="4"><Select label="Forma" layout="stacked" required searchable value={method} error={errors.payment_method_id}
              options={[{ value: '', label: 'Selecione' }, ...methods]} onChange={(next) => { setMethod(next); change('payment_method_id'); }} /></div>
            <div data-span="4"><Select label="Caixa ou banco" layout="stacked" required searchable value={account} error={errors.financial_account_id}
              options={[{ value: '', label: 'Selecione' }, ...options.accounts]} onChange={(next) => { setAccount(next); change('financial_account_id'); }} />
              {balance !== null && <p className="formField__hint entry-line__hint">Saldo: {formatMoney(balance)}</p>}</div>
          </div>
          <FormField id={id + 'notes'} label="Observações" layout="stacked" error={errors.notes}>
            <TextArea id={id + 'notes'} rows={2} maxLength={1000} value={notes} onChange={(event) => { setNotes(event.target.value); change('notes'); }} />
          </FormField>
        </MainFormSection>
        <TotalCards totals={[{ label: 'Parcelas', value: String(rows.length) }, { label: text.total, value: formatCents(total) }]} />
        <AcknowledgeField errors={errors} />
        {errors._form && <p className="formField__error" role="alert">{errors._form}</p>}
        {(form.conflict || Object.keys(errors).some((key) => key.startsWith('installments.'))) && <p className="entry-links business-form__control-start">
          <CompactButton icon="fa-refresh" onClick={() => {
            setStale(false);
            record?.refresh?.().then(() => { form.clearErrors(); setSubmission(newSubmissionKey()); }, () => setStale(true));
          }}>Atualizar lista</CompactButton>{stale && <span role="alert" className="formField__error">Não foi possível atualizar. Tente de novo.</span>}</p>}
        <MainFormActions processing={processing} submitDisabled={!rows.length} />
      </form>
    </CardBox>
  </section>;
}
