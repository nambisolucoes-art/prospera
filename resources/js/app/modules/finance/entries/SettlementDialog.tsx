import { useCallback, useEffect, useState, type FormEvent } from 'react';
import CompactButton from '@/components/CompactButton/CompactButton';
import { Field } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import { useApiForm } from '@/hooks/useApiForm';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest } from '@/utils/apiRequest';
import { formatDate } from '@/utils/businessDates';
import { toCents } from '@/utils/money';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import SettlementEditor, { payableInstallments } from './SettlementEditor';
import { newKey } from './entryMath';
import { paymentChoices, settlementPayload, startSettlement, type Payable, type SettlementState } from './settlementMath';
import { useEntryScope, type EntryDetails, type SettlementDetails } from './Entry.types';

function Editor({ entry, installment, replaces, onClose, onSaved, onReload }: {
  entry: EntryDetails; onReload: () => Promise<void>; installment?: number; replaces?: SettlementDetails; onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const { text, options, direction } = useEntryScope();
  const submission = useSubmissionKey();
  const form = useApiForm({});
  // Corrigir devolve o valor da baixa antiga ao saldo antes de informar a nova.
  const installments: Payable[] = payableInstallments(entry.installments.map((row) => {
    const restored = replaces?.installments.find(({ installment_id }) => installment_id === row.id);
    return restored ? { ...row, balance: ((toCents(row.balance) + toCents(restored.principal)) / 100).toFixed(2) } : row;
  }));
  const [state, setState] = useState<SettlementState>(() => replaces ? {
    effective_on: replaces.effective_on, notes: replaces.notes ?? '',
    selected: replaces.installments.map(({ installment_id }) => String(installment_id)),
    parts: Object.fromEntries(replaces.installments.map((row) => [String(row.installment_id), row])),
    payments: replaces.payments.map((row) => ({
      key: newKey(), payment_method_id: row.payment_method_id ?? '', financial_account_id: row.financial_account_id ?? '',
      amount: replaces.payments.length > 1 ? row.amount : undefined, effective_on: replaces.effective_on, reference: row.reference ?? '',
      card: row.card ? {
        terminal_id: row.card.terminal_id, terminal_name: row.card.terminal, modality: row.card.modality, installments: row.card.installments, restored: true,
        schedule: row.card.receivables.map(({ due_on, gross }) => ({ due_on, amount: gross })),
      } : undefined,
      purchase: row.purchase ? {
        corporate_card_id: row.purchase.card_id, card_name: row.purchase.card, installments: row.purchase.installments, restored: true,
        schedule: row.purchase.charges.map(({ closing_on, due_on, amount }) => ({ closing_on, due_on, amount })),
        same_day: row.purchase.charges.some(({ closing_on, due_on }) => closing_on === due_on),
      } : undefined,
    })),
  } : startSettlement(options.today, [String(installment ?? installments[0]?.ref)], installments, options, direction));
  const [reason, setReason] = useState('');

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    const confirmation = Object.fromEntries(new FormData(event.currentTarget));
    void form.submit('post', `${text.path}/${entry.id}/baixas`, { afterSave: async () => { await onSaved(); onClose(); } }, {
      settlement: settlementPayload(state, installments, 'id', paymentChoices(options, direction)), version: entry.version, submission_key: submission,
      acknowledged: confirmation.acknowledged === '1',
      ...(replaces ? { replaces_id: replaces.operation_id, replace_reason: reason } : {}),
    });
  }

  const only = installments.length === 1 ? entry.installments.find(({ id }) => String(id) === installments[0].ref) : undefined;
  const subject = [
    entry.counterparty.label, `lançamento ${entry.number}`, entry.document_number && `documento ${entry.document_number}`,
    only && `parcela ${only.sequence}/${entry.last_sequence}, vence em ${formatDate(only.due_on)}`,
  ].filter(Boolean).join(', ');

  if (!installments.length) return <p>Este lançamento não tem saldo em aberto.</p>;
  return <form className="business-form" noValidate onSubmit={submit}>
    <p className="entry-dialog__subject">{subject}</p>
    <SettlementEditor installments={installments} state={state} errors={form.errors} onChange={(next) => { setState(next); form.clearErrorsUnder('settlement.'); }}>
      {replaces && <Field label="Motivo da correção" required maxLength={500} value={reason} error={form.errors.replace_reason}
        onChange={(event) => setReason(event.target.value)} />}
    </SettlementEditor>
    <AcknowledgeField errors={form.errors} />
    {form.errors._form && <p className="formField__error" role="alert">{form.errors._form}</p>}
    {form.conflict && <p className="entry-links business-form__control-start"><CompactButton icon="fa-refresh" onClick={() => { form.clearErrors(); void onReload(); }}>
      Atualizar saldo</CompactButton><span className="formField__hint">O que você preencheu continua aqui.</span></p>}
    <MainFormActions inline processing={form.processing} onCancel={onClose} />
  </form>;
}

// Receber, Pagar e Corrigir, da listagem ou da ficha.
export default function SettlementDialog({ entryId, details, onClose, ...props }: {
  entryId: number; details?: EntryDetails; installment?: number; replaces?: SettlementDetails;
  onClose: () => void; onSaved: () => Promise<unknown>;
}) {
  const { text } = useEntryScope();
  const resolve = useContextUrl();
  const [entry, setEntry] = useState(details);
  const [failure, setFailure] = useState('');
  const load = useCallback((signal?: AbortSignal) => apiRequest<EntryDetails>(resolve(`${text.path}/${entryId}`), { signal }).then(setEntry)
    .catch((error: unknown) => { if (!signal?.aborted) setFailure(error instanceof Error ? error.message : 'Não foi possível carregar.'); }),
  [entryId, resolve, text.path]);
  useEffect(() => {
    if (details) return;
    const request = new AbortController();
    void load(request.signal);
    return () => request.abort();
  }, [details, load]);
  const title = props.replaces ? `Corrigir ${text.settlement} ${props.replaces.number}` : `Registrar ${text.settlement}`;
  return <Modal open bootstrap manageFocus form size="large" title={title} onClose={onClose}>
    {failure ? <p role="alert" className="formField__error">{failure}</p> : entry
      ? <Editor entry={entry} onClose={onClose} onReload={() => load()} {...props} /> : <p role="status">Carregando lançamento…</p>}
  </Modal>;
}
