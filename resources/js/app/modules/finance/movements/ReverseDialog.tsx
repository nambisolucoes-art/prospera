import type { ReactNode } from 'react';
import Button from '@/components/Button/Button';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import { Field } from '@/components/MainForm/FormFields';
import Modal, { type ModalSize } from '@/components/Modal/Modal';
import type { ApiErrors } from '@/utils/apiRequest';
import { useApiPage } from '@/hooks/useApiPage';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';

// Estorno com motivo obrigatório, igual para todas as operações financeiras.
export default function ReverseDialog({ title, action, submit = 'Estornar', version, children, instead, conflict, size, submitDisabled, onClose, onSaved }: {
  title: string; action: string; submit?: string; version?: number; size?: ModalSize; submitDisabled?: boolean;
  children: ReactNode | ((errors: ApiErrors) => ReactNode); onClose: () => void;
  // Conteúdo no lugar do motivo enquanto o estorno não é a ação certa.
  instead?: ReactNode;
  conflict?: (form: { conflict: boolean; clearErrors: () => void }) => ReactNode;
  // Troca a navegação padrão depois de gravar.
  onSaved?: () => Promise<void>;
}) {
  const submission = useSubmissionKey();
  const { props: { auth } } = useApiPage();
  const canUndoAdjustments = auth.permissions.includes('account.balance-adjustments.reverse')
    && auth.permissions.includes('account.financial-balances.view');
  return <Modal open bootstrap manageFocus form size={size} title={title} onClose={onClose}>
    <MainForm action={action} onSuccess={onSaved ? undefined : onClose} options={{ preserveScroll: true, afterSave: onSaved }}>
      {({ errors, processing, ...form }) => <>
        {typeof children === 'function' ? children(errors) : children}
        {instead !== undefined ? <>{instead}<div className="business-form__actions-inline business-form__control-start">
          <Button tone="white" onClick={onClose}>Cancelar</Button></div></> : <>
        <input type="hidden" name="submission_key" value={submission} />
        {version && <input type="hidden" name="version" value={version} />}
        <Field label="Motivo" name="reason" required maxLength={500} error={errors.reason} />
        <AcknowledgeField errors={errors} adjustments={canUndoAdjustments} />
        {conflict?.(form)}
        <MainFormActions inline processing={processing} onCancel={onClose} tone="danger" submit={submit} submitDisabled={submitDisabled} />
        </>}
      </>}
    </MainForm>
  </Modal>;
}
