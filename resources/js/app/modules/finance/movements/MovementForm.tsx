import { useState } from 'react';
import MainForm, { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import RecordDialog from '@/app/shared/RecordDialog';
import AcknowledgeField from '@/app/modules/finance/shared/AcknowledgeField';
import type { AccountOption } from '@/app/modules/finance/shared/Finance.types';
import { useAccountBalance } from '@/app/modules/finance/shared/useAccountBalance';
import { useSubmissionKey } from '@/app/modules/finance/shared/useSubmissionKey';
import { formatDate } from '@/utils/businessDates';
import { formatMoney } from '@/utils/money';
import type { MovementRow } from './Movement.types';
import './Movements.css';

const types = {
  transfer: { value: 'transfer', label: 'Transferência entre contas' },
  entry: { value: 'entry', label: 'Lançamento para saldo' },
};

export default function MovementForm({ abilities, accounts, today, account, replaces, onClose }: {
  abilities: { transfer: boolean; entry: boolean };
  accounts: AccountOption[];
  today: string;
  account?: string;
  // Corrigir: estorna a operação e registra a nova na mesma gravação.
  replaces?: MovementRow;
  onClose: () => void;
}) {
  const submission = useSubmissionKey();
  const available = [...(abilities.transfer ? [types.transfer] : []), ...(abilities.entry ? [types.entry] : [])];
  const [type, setType] = useState(replaces ? (replaces.kind === 'transfer' ? 'transfer' : 'entry') : available[0]?.value ?? '');
  const transfer = type === 'transfer';
  const [source, setSource] = useState(String((replaces?.kind === 'transfer' ? replaces.source_id : replaces?.target_id) ?? account ?? ''));
  const [target, setTarget] = useState(String((replaces?.kind === 'transfer' && replaces.target_id) || ''));
  const [direction, setDirection] = useState<string>(replaces?.direction ?? '');
  const [date, setDate] = useState(replaces?.date ?? today);
  const balance = useAccountBalance(replaces ? '' : source, date);
  const options = (except = '') => [{ value: '', label: 'Selecione' }, ...accounts.filter(({ value }) => value !== except)];

  return <RecordDialog open manageFocus onClose={onClose}
    title={replaces ? `Corrigir ${replaces.type.toLowerCase()} ${replaces.number}` : 'Cadastrar movimentação'}>
    <MainForm action={`@/financeiro/movimentacoes/${transfer ? 'transferencias' : 'lancamentos'}`}>
      {({ errors, processing }) => <>
        <input type="hidden" name="submission_key" value={submission} />
        {replaces && <input type="hidden" name="replaces_id" value={replaces.id} />}
        <MainFormSection title="Dados da movimentação" tourTarget="movement-form">
          <Select label="Tipo de lançamento" name="type" required value={type} onChange={setType} options={available} />
          <Select key={type} label={transfer ? 'Conta de origem' : 'Conta'} name={transfer ? 'source_id' : 'financial_account_id'}
            required searchable value={source} onChange={setSource} options={options(transfer ? target : '')}
            error={transfer ? errors.source_id : errors.financial_account_id} />
          {balance !== null && <p className="formField__hint business-form__control-start movement-hint">
            Saldo em {formatDate(date)}: {formatMoney(balance)}</p>}
          {transfer && <Select label="Conta de destino" name="target_id" required searchable value={target} onChange={setTarget}
            options={options(source)} error={errors.target_id} />}
          <DateField label="Data" name="effective_on" required value={date} onChange={setDate} max={today} error={errors.effective_on} />
          <Field label="Número do documento" name="document_number" required maxLength={60} defaultValue={replaces?.document ?? ''}
            error={errors.document_number} />
          <Field label="Descrição" name="description" required maxLength={255}
            defaultValue={replaces?.description ?? replaces?.reason ?? ''} error={errors.description} />
          {!transfer && <Select label="Tipo de movimentação" name="direction" required value={direction} onChange={setDirection}
            error={errors.direction} options={[
              { value: '', label: 'Selecione' }, { value: 'credit', label: 'Crédito' }, { value: 'debit', label: 'Débito' },
            ]} />}
          <MoneyField label="Valor" name="amount" required defaultValue={replaces?.amount.replace('-', '')} error={errors.amount} />
          {replaces && <Field label="Motivo da correção" name="replace_reason" required maxLength={500} error={errors.replace_reason} />}
          <AcknowledgeField errors={errors} />
        </MainFormSection>
        <MainFormActions processing={processing} onCancel={onClose} />
      </>}
    </MainForm>
  </RecordDialog>;
}
