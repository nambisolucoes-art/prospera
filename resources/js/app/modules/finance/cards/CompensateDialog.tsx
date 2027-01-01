import { useState, type FormEvent } from 'react';
import CompactButton from '@/components/CompactButton/CompactButton';
import FormTable from '@/components/FormTable/FormTable';
import { DateField } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import { useApiForm } from '@/hooks/useApiForm';
import { formatCents, toCents } from '@/utils/money';
import { warn } from '@/utils/toast';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import { receivableName, receivablesPath, suggestedDate, type ClearingData, type ClearingReceivable, type ClearingSelection } from './CardClearing.types';
import { useClearingData } from './useClearingData';
import '@/app/modules/finance/entries/Entries.css';
import './Cards.css';

const sum = (rows: ClearingReceivable[], key: 'open' | 'expected_fee') => rows.reduce((total, row) => total + toCents(row[key]), 0);

function Editor({ data, onClose, onSaved, onReload }: {
  data: ClearingData; onClose: () => void; onSaved: () => Promise<unknown>; onReload: () => Promise<void>;
}) {
  const submission = useSubmissionKey();
  const form = useApiForm({});
  const { errors } = form;
  const rows = data.receivables;
  const [on, setOn] = useState(() => suggestedDate(rows, data.today));
  const impeded = rows.filter(({ impediment }) => impediment);
  const terminals = [...new Set(rows.map(({ terminal_key }) => terminal_key))].map((key) => rows.filter(({ terminal_key }) => terminal_key === key))
    .sort((left, right) => left[0].terminal.localeCompare(right[0].terminal));
  const [gross, fee] = [sum(rows, 'open'), sum(rows, 'expected_fee')];
  const dateError = errors.effective_on ?? Object.entries(errors).find(([key]) => key.endsWith('.effective_on'))?.[1];
  const refusals = [...new Set(Object.entries(errors).filter(([key]) => key !== 'acknowledged' && !key.endsWith('effective_on')).map(([, message]) => message))];

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    if (impeded.length) return warn('Há recebível que não pode ser compensado. Desmarque na listagem para continuar.');
    const confirmation = Object.fromEntries(new FormData(event.currentTarget));
    void form.submit('post', `${receivablesPath}/compensar`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      effective_on: on, submission_key: submission, acknowledged: confirmation.acknowledged === '1',
      receivables: rows.map((row) => ({ id: row.id, open: row.open, fee: row.expected_fee, account_id: row.account_id })),
    });
  }

  return <form className="business-form" noValidate onSubmit={submit}>
    {impeded.length > 0 && <div role="alert" className="clearing__impeded">
      {impeded.map((row) => <p key={row.id} className="formField__error">{receivableName(row)}: {row.impediment}</p>)}
    </div>}
    <div className="clearing__fields"><DateField label="Data da compensação" layout="stacked" required max={data.today} value={on} error={dateError} onChange={(next) => { setOn(next); form.clearErrors(); }} /></div>
    <FormTable label="Crédito de cada maquineta" title="Maquinetas" columnCount={7} header={<>
      <th scope="col">Maquineta</th><th scope="col" className="entry-cell--wide">Operadora</th><th scope="col">Conta</th>
      <th scope="col" className="entry-cell--wide">Recebíveis</th><th scope="col" className="entry-cell--end entry-cell--wide">Bruto</th>
      <th scope="col" className="entry-cell--end entry-cell--wide">Taxas</th><th scope="col" className="entry-cell--end">Líquido</th>
    </>}>{terminals.map((group) => <tr key={group[0].terminal_key}>
      <td>{group[0].terminal}<small className="card-note">{group.length === 1 ? '1 recebível' : `${group.length} recebíveis`}, bruto {formatCents(sum(group, 'open'))}, taxas {formatCents(sum(group, 'expected_fee'))}</small></td><td className="entry-cell--wide">{group[0].operator === group[0].terminal ? '' : group[0].operator}</td><td>{group[0].account}</td>
      <td className="entry-cell--wide">{group.length}</td><td className="entry-cell--end entry-cell--wide">{formatCents(sum(group, 'open'))}</td>
      <td className="entry-cell--end entry-cell--wide">{formatCents(sum(group, 'expected_fee'))}</td>
      <td className="entry-cell--end">{formatCents(sum(group, 'open') - sum(group, 'expected_fee'))}</td>
    </tr>)}</FormTable>
    <dl className="entry-summary" aria-label="Total da compensação">
      <div><dt>Recebíveis</dt><dd>{rows.length}</dd></div><div><dt>Valor bruto</dt><dd>{formatCents(gross)}</dd></div>
      <div><dt>Taxas</dt><dd>{formatCents(fee)}</dd></div><div><dt>Total líquido</dt><dd>{formatCents(gross - fee)}</dd></div>
    </dl>
    <AcknowledgeField errors={errors} />
    {refusals.map((message) => <p key={message} className="formField__error" role="alert">{message}</p>)}
    {form.conflict && <p className="entry-links"><CompactButton icon="fa-refresh" onClick={() => { void onReload().then(() => form.clearErrors()); }}>Atualizar valores</CompactButton></p>}
    <MainFormActions inline processing={form.processing} submit="Compensar" tone="success" onCancel={onClose} />
  </form>;
}

// Compensação convencional: só a data. Conta, taxas e líquido vêm do cadastro da maquineta e da venda.
export default function CompensateDialog({ selection, onClose, onSaved }: {
  selection: ClearingSelection; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const { data, failure, reload } = useClearingData(selection);
  return <Modal open bootstrap manageFocus form size="large" title="Compensar cartões" onClose={onClose}>
    {failure ? <p role="alert" className="formField__error">{failure}</p> : !data ? <p role="status">Carregando...</p>
      : <Editor data={data} onClose={onClose} onSaved={onSaved} onReload={reload} />}
  </Modal>;
}
