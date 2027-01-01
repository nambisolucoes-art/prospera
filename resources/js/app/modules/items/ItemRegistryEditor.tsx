import { useContext, useState } from 'react';
import MainForm, { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import { RecordFormContext } from '@/components/PageTabs/RecordTabsContext';
import ItemUnitFields from '@/app/modules/items/units/ItemUnitFields';
import RecordDialog from '@/app/shared/RecordDialog';
import FinancialRegistryFields, { type natureLabels, type resultLabels } from '@/app/modules/items/classifications/FinancialRegistryFields';

export type RegistryEntry = {
  id: number; name: string; analytical?: boolean; abbreviation?: string;
  protected_root?: boolean; code?: string; level?: number; active?: boolean; nature?: keyof typeof natureLabels | null;
  result_classification?: keyof typeof resultLabels | null; transitory?: boolean; pass_through?: boolean;
  parent_id?: number | null; parent_name?: string | null; parent_code?: string | null; parent_nature?: keyof typeof natureLabels | null;
  parent_result_classification?: keyof typeof resultLabels | null;
};
export type RegistryEdit = {
  base: string; kind?: 'plan' | 'center'; entry?: RegistryEntry; parent?: RegistryEntry; remove?: boolean;
  canChangeStatus?: boolean;
};

export default function ItemRegistryEditor({ edit, unit, inline, onClose, onSave }: {
  edit: RegistryEdit; unit?: boolean; inline?: boolean; onClose: () => void; onSave?: () => void;
}) {
  const [codeBlocked, setCodeBlocked] = useState(false);
  const record = useContext(RecordFormContext);
  const method = edit.remove ? 'delete' : edit.entry ? 'patch' : 'post';
  const action = edit.entry ? edit.base + '/' + edit.entry.id : edit.base;

  return <RecordDialog open inline={inline} manageFocus onClose={onClose}
    title={edit.remove ? 'Excluir cadastro' : edit.entry ? `Editar ${edit.entry.name}` : 'Novo cadastro'}>
    <MainForm action={action} method={method} onSuccess={onSave}>
      {({ errors, processing }) => <>
        {edit.remove
          ? <p>Confirme a exclusão de <strong>{edit.entry?.name}</strong>.</p>
          : <MainFormSection title="Dados do cadastro" tourTarget={unit ? undefined : "financial-registry-form"}>
            {unit ? <ItemUnitFields errors={errors} initial={edit.entry} />
              : <FinancialRegistryFields edit={edit} errors={errors} onCodeBlocked={setCodeBlocked} />}
          </MainFormSection>}
        <MainFormActions inline={!record} processing={processing} submitDisabled={codeBlocked} onCancel={onClose}
          tone={edit.remove ? 'danger' : 'success'} submit={edit.remove ? 'Excluir' : 'Salvar'} />
      </>}
    </MainForm>
  </RecordDialog>;
}
