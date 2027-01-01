import { useState } from 'react';
import { Field } from '@/components/MainForm/FormFields';
import RemoteSelect from '@/components/SelectControl/RemoteSelect';
import SelectCreateDialog from '@/components/SelectControl/SelectCreateDialog';
import TableLabel from '@/components/TableLabel/TableLabel';
import { useApiPage } from '@/hooks/useApiPage';
import { useEntryScope, wording, type CounterpartyOption } from './Entry.types';

// Cliente ou fornecedor, com busca no servidor e cadastro rápido.
export default function CounterpartyField({ label = 'Contraparte', side, value, error, disabled, onChange }: {
  label?: string; side?: 'receivable' | 'payable'; value: CounterpartyOption | null; error?: string; disabled?: boolean;
  onChange: (option: CounterpartyOption | null) => void;
}) {
  const scope = useEntryScope();
  const text = wording[side ?? scope.direction];
  const { props: { auth } } = useApiPage();
  const [creating, setCreating] = useState(false);
  return <>
    <RemoteSelect<CounterpartyOption> label={label} required minimum={3} source={`${text.path}/contrapartes`} value={value} error={error}
      disabled={disabled} onChange={onChange} menuTourTarget="entry-counterparty"
      renderValue={(option) => option.label} renderOption={(option) => <>{option.label}
        {option.document && <small className="entry-option__note"> {option.document}</small>}
        {option.overdue && <> <TableLabel tone="danger">Inadimplente</TableLabel></>}</>}
      menuAction={auth.permissions.includes(text.createPermission)
        ? { label: `Cadastrar ${text.counterparty}`, onSelect: () => setCreating(true) } : undefined} />
    {value?.overdue && <p role="status" className="formField__error business-form__control-start entry-hint">Há parcelas vencidas desta contraparte.</p>}
    {creating && <SelectCreateDialog<{ option: CounterpartyOption }> title={`Cadastrar ${text.counterparty}`}
      action={`${text.path}/contrapartes`} onClose={() => setCreating(false)} onSave={({ option }) => {
        onChange(option);
        setCreating(false);
      }}>{(errors) => <>
        <Field label="CPF ou CNPJ" name="document" required maxLength={18} error={errors.document ?? errors.person_type} />
        <Field label="Nome" name="name" required maxLength={255} error={errors.name}
          info="Se o documento já existir na conta, o cadastro atual é aproveitado com o nome que já tem." />
      </>}</SelectCreateDialog>}
  </>;
}
