import { useId, useState } from 'react';
import FormField from '@/components/FormField/FormField';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import Modal from '@/components/Modal/Modal';
import CountedBalance from './CountedBalance';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import { useAccountBalance } from '@/app/modules/finance/shared/useAccountBalance';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import { addDays, formatDate } from '@/utils/businessDates';
import { formatMoney, fromCents, toCents } from '@/utils/money';

export type MovementKind = 'transfer' | 'opening_balance' | 'adjustment';
export type MovementRow = {
  id: number; number: number; kind: MovementKind; type: string; date: string;
  source: string | null; source_id: number | null; target: string | null; target_id: number | null;
  document: string | null; description: string | null; reason: string | null; direction: 'credit' | 'debit' | null;
  amount: string; counted: string | null; computed: string | null; user: string; registered_at: string;
  outdated: boolean; replaces: number | null; replaced_by: number | null;
  reversed: boolean; reversal_reason: string | null; reversed_at: string | null; reversed_by: string | null;
};

const settings = {
  transfer: { title: 'Transferência entre contas', path: 'transferencias' },
  opening_balance: { title: 'Saldo inicial', path: 'saldos-iniciais' },
  adjustment: { title: 'Ajuste de saldo', path: 'ajustes' },
};

export default function MovementDialog({ kind, accounts, today, account, replaces, onClose }: {
  kind: MovementKind;
  accounts: AccountOption[];
  today: string;
  account?: string;
  // Corrigir: estorna a operação e registra a nova na mesma gravação.
  replaces?: MovementRow;
  onClose: () => void;
}) {
  const id = useId();
  const submission = useSubmissionKey();
  const [source, setSource] = useState(String((kind === 'transfer' ? replaces?.source_id : replaces?.target_id) ?? account ?? ''));
  const [target, setTarget] = useState(String(replaces?.target_id ?? ''));
  const [direction, setDirection] = useState<string>(replaces?.direction ?? 'credit');
  const [counted, setCounted] = useState(replaces?.counted ?? '');
  const [date, setDate] = useState(replaces?.date);
  const selected = accounts.find(({ value }) => value === source);
  // O saldo inicial vale ao fim do dia, e os movimentos só começam depois dele.
  const suggested = kind === 'opening_balance' ? addDays(selected?.first_on ?? today, -1) : today;
  const on = date ?? suggested;
  const balance = useAccountBalance(kind === 'opening_balance' || replaces ? '' : source, on);
  const available = kind === 'opening_balance' && !replaces ? accounts.filter(({ opened }) => !opened) : accounts;
  const options = (label: string, except = '') => [{ value: '', label }, ...available.filter(({ value }) => value !== except)];
  const { title, path } = settings[kind];
  const amount = replaces?.amount.replace('-', '');

  return <Modal open bootstrap manageFocus form title={replaces ? `Corrigir ${replaces.type.toLowerCase()} ${replaces.number}` : title}
    onClose={onClose}>
    <MainForm action={`@/financeiro/movimentacoes/${path}`} onSuccess={onClose} options={{ preserveScroll: true }}>
      {({ errors, processing }) => <>
        <input type="hidden" name="submission_key" value={submission} />
        {replaces && <input type="hidden" name="replaces_id" value={replaces.id} />}
        {kind === 'transfer' ? <>
          <Select label="Conta de origem" name="source_id" required searchable value={source} onChange={setSource}
            options={options('Selecione', target)} error={errors.source_id} />
          {balance !== null && <p className="formField__hint business-form__control-start movement-hint">
            Saldo em {formatDate(on)}: {formatMoney(balance)}</p>}
          <Select label="Conta de destino" name="target_id" required searchable value={target} onChange={setTarget}
            options={options('Selecione', source)} error={errors.target_id} />
          <MoneyField label="Valor" name="amount" required defaultValue={amount} error={errors.amount} />
        </> : <Select label="Conta" name="financial_account_id" required searchable value={source} onChange={setSource}
          options={options('Selecione')} error={errors.financial_account_id} />}
        {kind === 'opening_balance' && <>
          <MoneyField label="Saldo no fim do dia" name="amount" required allowZero defaultValue={amount} error={errors.amount} />
          {selected?.allows_negative ? <Select label="Posição" name="direction" value={direction} onChange={setDirection}
            error={errors.direction} options={[
              { value: 'credit', label: 'Tenho este valor' }, { value: 'debit', label: 'Devo este valor' },
            ]} /> : <input type="hidden" name="direction" value="credit" />}
        </>}
        <DateField label="Data" name="effective_on" required value={on} onChange={setDate} max={today} error={errors.effective_on} />
        {kind === 'opening_balance' && <p className="formField__hint business-form__control-start movement-hint">
          Os movimentos começam no dia seguinte.</p>}
        {kind === 'adjustment' && <>
          <FormField id={id + 'counted'} label="Saldo contado" layout="horizontal" passiveLabel requiredIndicator
            error={errors.counted_balance}>
            <CountedBalance key={selected?.value} id={id + 'counted'} initial={replaces?.counted ?? undefined}
              signed={selected?.allows_negative ?? false} invalid={Boolean(errors.counted_balance)} onChange={setCounted} />
          </FormField>
          {balance !== null && <p className="formField__hint business-form__control-start movement-hint">
            No sistema em {formatDate(on)}: {formatMoney(balance)}
            {counted && <>. Diferença: <strong>{formatMoney(fromCents(toCents(counted) - toCents(balance)))}</strong></>}
          </p>}
          <Field label="Motivo do ajuste" name="reason" required maxLength={500} defaultValue={replaces?.reason ?? ''}
            error={errors.reason} />
        </>}
        <Field label="Documento" name="document_number" maxLength={60} defaultValue={replaces?.document ?? ''}
          error={errors.document_number} />
        {kind !== 'adjustment' && <Field label="Descrição" name="description" maxLength={255} defaultValue={replaces?.description ?? ''}
          placeholder={kind === 'transfer' ? 'Ex.: depósito do caixa' : undefined} error={errors.description} />}
        {replaces && <Field label="Motivo da correção" name="replace_reason" required maxLength={500} error={errors.replace_reason} />}
        <AcknowledgeField errors={errors} />
        <MainFormActions inline processing={processing} onCancel={onClose} />
      </>}
    </MainForm>
  </Modal>;
}
