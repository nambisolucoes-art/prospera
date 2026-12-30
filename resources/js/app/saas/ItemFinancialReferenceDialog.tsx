import { Field } from '@/components/BusinessForm/BusinessFormFields';
import SelectCreateDialog from '@/components/SelectControl/SelectCreateDialog';
import type { Reference } from './ItemCatalog.types';

export default function ItemFinancialReferenceDialog({ kind, onClose, onSave }: {
  kind: Reference['kind'];
  onClose: () => void;
  onSave: (reference: Reference) => void;
}) {
  const plan = kind === 'plan';

  return <SelectCreateDialog<{ reference: Reference }>
    title={plan ? 'Cadastrar plano de contas' : 'Cadastrar centro de custo'}
    action={plan ? '@/plano-de-contas' : '@/centros-de-custo'} onClose={onClose}
    onSave={({ reference }) => onSave(reference)}>
    {(errors) => <>
      <Field label="Descrição" name="name" required maxLength={120} error={errors.name} />
      <input type="hidden" name="analytical" value="1" />
    </>}
  </SelectCreateDialog>;
}
