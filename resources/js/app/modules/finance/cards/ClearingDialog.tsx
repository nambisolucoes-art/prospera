import { useCallback, useEffect, useState, type FormEvent } from 'react';
import CompactButton from '@/components/CompactButton/CompactButton';
import { Field, Select } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import SelectControl from '@/components/SelectControl/SelectControl';
import { useApiForm } from '@/hooks/useApiForm';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { formatCents, formatMoney } from '@/utils/money';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import { receivableName, receivableOrigin, receivablesPath, type ClearingData } from './CardClearing.types';
import { depositFrom, depositNumbers, depositPayload, dropReceivables, groupDeposits, newDeposit, type DepositState } from './clearingMath';
import ClearingDeposit from './ClearingDeposit';
import '@/app/modules/finance/entries/Entries.css';
import './Cards.css';

export type ClearingSelection = { ids: number[] } | { filters: Record<string, string>; count: number } | { correct: number };
type Mode = '' | 'one' | 'each' | 'custom';

function Editor({ data, correct, onClose, onSaved, onReload }: {
  data: ClearingData; correct?: number; onClose: () => void; onSaved: () => Promise<unknown>;
  onReload: () => Promise<void>;
}) {
  const submission = useSubmissionKey();
  const form = useApiForm({});
  const { errors } = form;
  const [removed, setRemoved] = useState<number[]>([]);
  const rows = data.receivables.filter(({ id }) => !removed.includes(id));
  const several = rows.length > 1 && !data.deposit;
  const groups = new Set(rows.map(({ group }) => group)).size;
  const [mode, setMode] = useState<Mode>('');
  const [deposits, setDeposits] = useState<DepositState[]>(() => data.deposit ? [depositFrom(data.deposit, data.receivables)] : several ? [] : [newDeposit(rows.map(({ id }) => id))]);
  const [drafts, setDrafts] = useState<Partial<Record<Mode, DepositState[]>>>({});
  const [restore, setRestore] = useState<{ removed: number[]; deposits: DepositState[]; drafts: typeof drafts }>();
  const [reason, setReason] = useState('');
  const impeded = data.deposit ? [] : rows.filter(({ impediment }) => impediment);
  const total = deposits.reduce((sum, state) => sum + depositNumbers(state, data).amount, 0);

  function choose(next: string) {
    setMode(next as Mode);
    form.clearErrors();
    // O que já foi preenchido em cada opção volta ao escolher de novo.
    setDrafts({ ...drafts, [mode]: deposits });
    setDeposits(drafts[next as Mode] ?? (next === 'each' ? rows.map(({ id }) => newDeposit([id])) : next === '' ? [] : groupDeposits(rows)));
  }

  function remove(ids: number[]) {
    const left = rows.filter(({ id }) => !ids.includes(id));
    const next = deposits.map((state) => dropReceivables(state, ids)).filter((state) => state.ids.length);
    setRestore({ removed, deposits, drafts });
    setRemoved([...removed, ...ids]);
    setDrafts({});
    setDeposits(next.length || left.length !== 1 ? next : [newDeposit([left[0].id])]);
    form.clearErrors();
  }

  // Mover um repasse recalcula o valor dos dois depósitos.
  function move(id: number, target: number) {
    const next = deposits.map((state, index) => {
      const ids = state.ids.filter((row) => row !== id);
      return index === target || ids.length !== state.ids.length ? { ...state, amount: undefined, ids: index === target ? [...ids, id] : ids } : state;
    });
    setDeposits((target === deposits.length ? [...next, newDeposit([id])] : next).filter(({ ids }) => ids.length));
    form.clearErrors();
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    const confirmation = Object.fromEntries(new FormData(event.currentTarget));
    void form.submit('post', `${receivablesPath}/depositos`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      deposits: deposits.map((state) => depositPayload(state, data)), submission_key: submission, acknowledged: confirmation.acknowledged === '1',
      ...(correct ? { replaces_id: correct, replace_reason: reason } : {}),
    });
  }

  return <form className="business-form" noValidate onSubmit={submit}>
    {impeded.length > 0 && <div role="alert" className="clearing__impeded">
      {impeded.map((row) => <p key={row.id} className="formField__error">{receivableName(row)}: {row.impediment}</p>)}
      {impeded.length < rows.length && <CompactButton icon="fa-times" onClick={() => remove(impeded.map(({ id }) => id))}>Retirar da seleção</CompactButton>}
    </div>}
    {several && <Select label="Como o dinheiro caiu" required value={mode} onChange={choose} options={[
      { value: '', label: 'Selecione' }, { value: 'one', label: groups > 1 ? 'Um depósito por operadora e conta' : 'Um só depósito' },
      { value: 'each', label: 'Um depósito para cada repasse' }, { value: 'custom', label: 'Vou separar os repasses' },
    ]} />}
    {mode === 'custom' && <div className="clearing__assign" role="group" aria-label="Depósito de cada repasse">{rows.map((row) => <div key={row.id} className="clearing__assigned">
      <span><strong>{receivableName(row)}</strong><small className="entry-marks">{formatDate(row.due_on)}, {row.terminal}, {receivableOrigin(row)}</small></span>
      <span>{formatMoney(row.open)}</span>
      <SelectControl id={`clearing-assign-${row.id}`} label={`Depósito de ${receivableName(row)}`} value={String(deposits.findIndex(({ ids }) => ids.includes(row.id)))} onChange={(target) => move(row.id, Number(target))}
      options={[...deposits.map((_, index) => ({ value: String(index), label: `Depósito ${index + 1}` })),
        { value: String(deposits.length), label: 'Novo depósito' }]} /></div>)}</div>}
    {deposits.map((state, index) => <ClearingDeposit key={state.key} state={state} data={data} field={`deposits.${index}`} errors={errors}
      onRemove={rows.length > 1 ? (id) => remove([id]) : undefined} title={deposits.length > 1 ? `Depósito ${index + 1}` : undefined}
      onChange={(next) => setDeposits(deposits.map((row) => row.key === next.key ? next : row))} />)}
    {restore && <p className="entry-links"><span className="formField__hint">{removed.length === 1 ? '1 repasse retirado.' : `${removed.length} repasses retirados.`}</span>
      <CompactButton icon="fa-undo" onClick={() => { setRemoved(restore.removed); setDeposits(restore.deposits); setDrafts(restore.drafts); setRestore(undefined); form.clearErrors(); }}>Desfazer</CompactButton></p>}
    {correct && <Field label="Motivo da correção" required maxLength={500} value={reason} error={errors.replace_reason}
      onChange={(event) => setReason(event.target.value)} />}
    {deposits.length > 1 && <p className="entry-dialog__subject">{deposits.length} depósitos, {formatCents(total)} no total</p>}
    <AcknowledgeField errors={errors} />
    {errors._form && <p className="formField__error" role="alert">{errors._form}</p>}
    {!errors._form && Object.keys(errors).some((key) => key.startsWith('deposits')) && <p className="formField__error" role="alert">
      Nenhum depósito foi gravado. Confira os campos indicados.</p>}
    {form.conflict && <p className="entry-links business-form__control-start"><CompactButton icon="fa-refresh"
      onClick={() => { void onReload().then(() => form.clearErrors()); }}>Atualizar valores</CompactButton>
      <span className="formField__hint">O que você preencheu continua aqui.</span></p>}
    <MainFormActions inline processing={form.processing} submitDisabled={!deposits.length || impeded.length > 0} onCancel={onClose} />
  </form>;
}

// Registra o que a operadora depositou. Nada é pré-marcado quando há mais de um repasse: só o extrato do banco responde.
export default function ClearingDialog({ selection, onClose, onSaved }: {
  selection: ClearingSelection; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const resolve = useContextUrl();
  const correct = 'correct' in selection ? selection.correct : undefined;
  const [data, setData] = useState<ClearingData>();
  const [failure, setFailure] = useState('');
  const load = useCallback((ids?: number[]) => correct
    ? apiRequest<ClearingData>(resolve(`${receivablesPath}/depositos/${correct}/corrigir`))
    : apiRequest<ClearingData>(resolve(`${receivablesPath}/preparar`), {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(ids ? { ids } : selection),
    }), [correct, resolve, selection]);

  useEffect(() => {
    let active = true;
    load().then((next) => { if (active) setData(next); }, (error: Error) => { if (active) setFailure(error.message); });
    return () => { active = false; };
    // A seleção não muda com a janela aberta.
  }, []);

  return <Modal open bootstrap manageFocus form size="large" title={correct ? 'Corrigir depósito' : 'Compensar cartões'} onClose={onClose}>
    {failure ? <p role="alert" className="formField__error">{failure}</p> : !data ? <p role="status">Carregando...</p>
      : <Editor data={data} correct={correct} onClose={onClose} onSaved={onSaved}
        onReload={() => load(data.receivables.map(({ id }) => id)).then(setData)} />}
  </Modal>;
}
