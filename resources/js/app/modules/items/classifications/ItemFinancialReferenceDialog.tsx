import { Field } from '@/components/MainForm/FormFields';
import { resultLabels } from './FinancialRegistryFields';
import SelectCreateDialog from '@/components/SelectControl/SelectCreateDialog';
import type { ContextKind, Reference } from '@/app/modules/items/catalog/ItemCatalog.types';

export default function ItemFinancialReferenceDialog({ kind, classification, onClose, onSave }: {
  kind: Reference['kind'];
  classification?: ContextKind;
  onClose: () => void;
  onSave: (reference: Reference) => void;
}) {
  const plan = kind === 'plan';

  return <SelectCreateDialog<{ reference: Reference }>
    title={plan ? 'Cadastrar conta de resultado' : 'Cadastrar centro de custos'}
    action={plan ? '@/plano-de-contas' : '@/centros-de-custo'} onClose={onClose}
    onSave={({ reference }) => onSave(reference)}>
    {(errors) => <>
      <Field label="Descrição" name="name" required maxLength={120} error={errors.name} />
      <input type="hidden" name="analytical" value="1" />
      {plan && classification && <>
        <Field label="Natureza" value="Resultado" readOnly error={errors.nature} />
        <Field label="Classificação de resultado" value={resultLabels[classification]}
          readOnly error={errors.result_classification} />
        <input type="hidden" name="nature" value="result" />
        <input type="hidden" name="result_classification" value={classification} />
      </>}
    </>}
  </SelectCreateDialog>;
}
