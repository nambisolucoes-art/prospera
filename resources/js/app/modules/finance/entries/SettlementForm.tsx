import { useRef, useState, type FormEvent, type ReactNode } from 'react';
import Button from '@/components/Button/Button';
import CompactButton from '@/components/CompactButton/CompactButton';
import { Field } from '@/components/MainForm/FormFields';
import { MainFormActions } from '@/components/MainForm/MainForm';
import { useUnsavedChanges } from '@/components/UnsavedChanges/useUnsavedChanges';
import { useApiForm } from '@/hooks/useApiForm';
import { useErrorFocus } from '@/hooks/useErrorFocus';
import { toCents } from '@/utils/money';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { newSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import SettlementEditor, { payableInstallments } from './SettlementEditor';
import { newKey } from './entryMath';
import { paymentChoices, settlementNumbers, settlementPayload, startSettlement, type Payable, type SettlementState } from './settlementMath';
import { useEntryScope, type EntryDetails, type SettlementDetails } from './Entry.types';

// O que ficou registrado em uma baixa, para o resumo da sequência. Valores em centavos.
export type SettledResult = { paid: number; remaining: number };

// Baixa de um lançamento. A mesma ficha serve à aba Quitação e à janela Corrigir.
export default function SettlementForm({ entry, chosen = [], replaces, submit: submitLabel, header, onClose, onSaved, onSkip, onReload }: {
  entry: EntryDetails; onReload: () => Promise<void>;
  // Parcelas já marcadas. Sem nenhuma, a primeira com saldo.
  chosen?: number[]; replaces?: SettlementDetails; submit?: string;
  // Presente na janela: o rodapé fica dentro dela.
  onClose?: () => void;
  // Em sequência: passa ao próximo sem registrar nada neste.
  onSkip?: () => void; header?: (state: SettlementState) => ReactNode; onSaved: (result: SettledResult) => Promise<unknown>;
}) {
  const setDirty = useUnsavedChanges();
  const { text, options, direction } = useEntryScope();
  const [submission, setSubmission] = useState(newSubmissionKey);
  const form = useApiForm({});
  const element = useRef<HTMLFormElement>(null);
  useErrorFocus(element, form.errors, form.processing);
  // Corrigir devolve o valor da baixa antiga ao saldo antes de informar a nova.
  const installments: Payable[] = payableInstallments(entry.installments.map((row) => {
    const restored = replaces?.installments.find(({ installment_id }) => installment_id === row.id);
    return restored ? { ...row, balance: ((toCents(row.balance) + toCents(restored.principal)) / 100).toFixed(2) } : row;
  }));
  const marked = installments.filter(({ ref }) => chosen.includes(Number(ref))).map(({ ref }) => ref);
  const [state, setState] = useState<SettlementState>(() => replaces ? {
    effective_on: replaces.effective_on, notes: replaces.notes ?? '',
    selected: replaces.installments.map(({ installment_id }) => String(installment_id)),
    parts: Object.fromEntries(replaces.installments.map((row) => [String(row.installment_id), row])),
    payments: replaces.payments.map((row) => ({
      key: newKey(), payment_method_id: row.payment_method_id ?? '', financial_account_id: row.financial_account_id ?? '',
      amount: replaces.payments.length > 1 || row.check ? row.amount : undefined, effective_on: replaces.effective_on, reference: row.reference ?? '',
      check: row.check ? { chosen: row.check } : undefined,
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
  } : startSettlement(options.today, marked.length ? marked : [String(installments[0]?.ref)], installments, options, direction));
  const [reason, setReason] = useState('');

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    const confirmation = Object.fromEntries(new FormData(event.currentTarget));
    const { paid, remaining } = settlementNumbers(state, installments);
    void form.submit('post', `${text.path}/${entry.id}/baixas`, { afterSave: async () => { await onSaved({ paid, remaining }); onClose?.(); } }, {
      settlement: settlementPayload(state, installments, 'id', paymentChoices(options, direction)), version: entry.version, submission_key: submission,
      acknowledged: confirmation.acknowledged === '1',
      ...(replaces ? { replaces_id: replaces.operation_id, replace_reason: reason } : {}),
    });
  }

  return <form ref={element} className="business-form" noValidate onSubmit={submit}>
    {header?.(state)}
    <SettlementEditor installments={installments} state={state} errors={form.errors} onChange={(next) => { setState(next); form.clearErrorsUnder('settlement.'); setDirty(true); }}>
      {replaces && <Field label="Motivo da correção" required maxLength={500} value={reason} error={form.errors.replace_reason}
        onChange={(event) => setReason(event.target.value)} />}
    </SettlementEditor>
    <AcknowledgeField errors={form.errors} />
    {form.errors._form && <p className="formField__error" role="alert">{form.errors._form}</p>}
    {/* Com o saldo atualizado, o próximo envio é outra baixa. Se a leitura falhar, a versão antiga ainda é recusada. */}
    {form.conflict && <p className="entry-links business-form__control-start"><CompactButton icon="fa-refresh" onClick={() => { form.clearErrors(); setSubmission(newSubmissionKey()); void onReload(); }}>
      Atualizar saldo</CompactButton><span className="formField__hint">O que você preencheu continua aqui.</span></p>}
    <MainFormActions inline={Boolean(onClose)} submit={submitLabel} processing={form.processing} onCancel={onClose}>
      {onSkip && <Button tone="primary" disabled={form.processing} onClick={onSkip}>Pular</Button>}
    </MainFormActions>
  </form>;
}

