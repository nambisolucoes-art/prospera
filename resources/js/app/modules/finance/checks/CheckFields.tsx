import { useEffect, useState } from 'react';
import { DateField, Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import { useContextUrl } from '@/hooks/useContextUrl';
import { apiRequest, type ApiErrors } from '@/utils/apiRequest';
import { checksPath, type CheckDraft, type CheckKind, type CheckOptions } from './Check.types';

export { emptyCheck } from './Check.types';

const kindLabels: Record<CheckKind, string> = { third_party: 'De terceiro', own: 'Próprio' };

// Bancos e contas do cheque, buscados só quando `active`.
export function useCheckOptions(active = true): { options?: CheckOptions; failure: string } {
  const url = useContextUrl()(`${checksPath}/opcoes`);
  const [options, setOptions] = useState<CheckOptions>();
  const [failure, setFailure] = useState('');
  useEffect(() => {
    if (!active) return;
    const request = new AbortController();
    apiRequest<CheckOptions>(url, { signal: request.signal }).then(setOptions)
      .catch((error: Error) => { if (!request.signal.aborted) setFailure(error.message); });
    return () => request.abort();
  }, [active, url]);
  return { options, failure };
}

// Campos do cheque, iguais no Controle de cheques e dentro da baixa. Banco e agência do cheque próprio vêm da conta bancária.
export default function CheckFields({ value, errors, onChange, options, kinds, amount, layout = 'horizontal' }: {
  value: CheckDraft; errors: ApiErrors; onChange: (value: CheckDraft) => void; options: CheckOptions; kinds: CheckKind[];
  amount: boolean; layout?: 'horizontal' | 'stacked';
}) {
  const set = (changes: Partial<CheckDraft>) => onChange({ ...value, ...changes });
  const own = value.kind === 'own';
  return <>
    {kinds.length > 1 && <Select label="Tipo" layout={layout} required value={value.kind} error={errors.kind}
      options={kinds.map((kind) => ({ value: kind, label: kindLabels[kind] }))}
      onChange={(kind) => set({ kind: kind as CheckKind, financial_account_id: '', bank_id: '', branch: '', account_number: '' })} />}
    <DateField label="Data de cadastro" layout={layout} required max={options.today} value={value.registered_on} error={errors.registered_on}
      onChange={(registered_on) => set({ registered_on })} />
    <DateField label="Bom para" layout={layout} required value={value.good_on} error={errors.good_on} onChange={(good_on) => set({ good_on })} />
    <Select label={own ? 'Conta bancária' : 'Conta atual'} layout={layout} required searchable placeholder="Selecione"
      info={own ? undefined : 'Caixa em que o cheque fica guardado.'} value={value.financial_account_id} error={errors.financial_account_id}
      options={own ? options.bank_accounts : options.cash_accounts} onChange={(financial_account_id) => set({ financial_account_id })} />
    {!own && <>
      <Select label="Banco" layout={layout} required searchable placeholder="Selecione" value={value.bank_id} error={errors.bank_id} options={options.banks}
        onChange={(bank_id) => set({ bank_id })} />
      <Field label="Agência" layout={layout} required maxLength={12} value={value.branch} error={errors.branch} onChange={({ target }) => set({ branch: target.value })} />
      <Field label="Conta do emitente" layout={layout} required maxLength={24} value={value.account_number} error={errors.account_number}
        onChange={({ target }) => set({ account_number: target.value })} />
    </>}
    <Field label="Número do cheque" layout={layout} required maxLength={20} inputMode="numeric" value={value.number} error={errors.number}
      onChange={({ target }) => set({ number: target.value })} />
    <Field label="Titular" layout={layout} required maxLength={120} value={value.holder} error={errors.holder} onChange={({ target }) => set({ holder: target.value })} />
    {amount && <MoneyField label="Valor" layout={layout} required value={value.amount} error={errors.amount} onValueChange={(next) => set({ amount: next })} />}
  </>;
}
