import { useState } from 'react';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import { DateField, Field } from '@/components/MainForm/FormFields';
import Modal from '@/components/Modal/Modal';
import { formatDate, formatTimestamp } from '@/utils/businessDates';

export type PeriodLockRow = { id: number; locked_through: string | null; reason: string; user: string; at: string };

export default function PeriodLock({ locks, canClose, canReopen }: {
  locks: PeriodLockRow[]; canClose: boolean; canReopen: boolean;
}) {
  const [dialog, setDialog] = useState<'change' | 'clear'>();
  const current = locks[0]?.locked_through ?? null;
  const close = () => setDialog(undefined);
  return <CardBox data-tour="financial-period-lock">
    <h2 className="financial-settings__heading">Bloqueio por data</h2>
    <p className="financial-settings__note">{current ? <>Nada pode ser registrado, alterado ou estornado até <strong>{formatDate(current)}</strong>.</>
      : 'Nenhum período bloqueado.'}</p>
    <div className="business-list__actions">
      {(canClose || (canReopen && current)) && <Button tone="primary" aria-haspopup="dialog" onClick={() => setDialog('change')}>
        {current ? 'Mudar a data' : 'Bloquear período'}</Button>}
      {canReopen && current && <Button tone="white" aria-haspopup="dialog" onClick={() => setDialog('clear')}>Remover bloqueio</Button>}
    </div>
    {locks.length > 0 && <ul className="list-unstyled financial-settings__history">{locks.map((lock) => <li key={lock.id}>
      {formatTimestamp(lock.at)}, {lock.user}: {lock.locked_through ? `bloqueado até ${formatDate(lock.locked_through)}` : 'bloqueio removido'}.
      {' '}Motivo: {lock.reason}
    </li>)}</ul>}
    {dialog && <Modal open bootstrap manageFocus form onClose={close} title={dialog === 'clear' ? 'Remover bloqueio' : 'Bloquear período'}>
      <MainForm action="@/configuracoes/financeiro/bloqueio" onSuccess={close} options={{ preserveScroll: true }}>
        {({ errors, processing }) => <>
          {dialog === 'change' ? <DateField label="Bloquear até" name="locked_through" required defaultValue={current ?? ''}
            error={errors.locked_through} /> : <>
            <p>Os períodos anteriores voltam a aceitar registros.</p>
            <input type="hidden" name="clear" value="1" />
          </>}
          <Field label="Motivo" name="reason" required maxLength={500} error={errors.reason} />
          <MainFormActions inline processing={processing} onCancel={close} />
        </>}
      </MainForm>
    </Modal>}
  </CardBox>;
}
