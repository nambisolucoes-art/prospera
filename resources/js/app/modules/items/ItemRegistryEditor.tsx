import { useContext, useId, useState } from 'react';
import MainForm, { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import { Field } from '@/components/MainForm/FormFields';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import FormField from '@/components/FormField/FormField';
import { RecordFormContext } from '@/components/PageTabs/RecordTabsContext';
import ItemUnitFields from '@/app/modules/items/units/ItemUnitFields';
import RecordDialog from '@/app/shared/RecordDialog';

export type RegistryEntry = { id: number; name: string; analytical?: boolean; abbreviation?: string };
export type RegistryEdit = { base: string; entry?: RegistryEntry; parent?: RegistryEntry; remove?: boolean };

export default function ItemRegistryEditor({ edit, unit, onClose, onSave }: {
  edit: RegistryEdit; unit?: boolean; onClose: () => void; onSave?: () => void;
}) {
  const [analytical, setAnalytical] = useState(edit.entry?.analytical ?? true);
  const typeId = useId();
  const record = useContext(RecordFormContext);
  const method = edit.remove ? 'delete' : edit.entry ? 'patch' : 'post';
  const action = edit.entry ? edit.base + '/' + edit.entry.id : edit.base;

  return <RecordDialog open manageFocus onClose={onClose}
    title={edit.remove ? 'Excluir cadastro' : edit.entry ? `Editar ${edit.entry.name}` : 'Novo cadastro'}>
    <MainForm action={action} method={method} onSuccess={onSave}>
      {({ errors, processing }) => <>
        {edit.remove
          ? <p>Confirme a exclusão de <strong>{edit.entry?.name}</strong>.</p>
          : <MainFormSection title="Dados do cadastro">
            {edit.parent && <Field label="Grupo superior" value={edit.parent.name} readOnly />}
            {edit.parent && <input name="parent_id" type="hidden" value={edit.parent.id} />}
            {unit ? <ItemUnitFields errors={errors} initial={edit.entry} /> : <>
              <Field label="Descrição" name="name" required maxLength={120} defaultValue={edit.entry?.name} error={errors.name} />
              <FormField id={typeId} label="Tipo de classificação" passiveLabel layout="horizontal"
                error={errors.analytical ?? errors.parent_id}>
                <div className="business-form__choices" role="radiogroup" aria-labelledby={typeId + '-label'}
                  aria-describedby={errors.analytical || errors.parent_id ? typeId + '-error' : undefined}>
                  <input type="hidden" name="analytical" value={analytical ? '1' : '0'} />
                  <ChoiceControl type="radio" name="classification" tone="primary" id={typeId + '-analytical'}
                    label="Analítico" checked={analytical} onChange={() => setAnalytical(true)} />
                  <ChoiceControl type="radio" name="classification" tone="primary" id={typeId + '-synthetic'}
                    label="Sintético" checked={!analytical} onChange={() => setAnalytical(false)} />
                </div>
              </FormField>
            </>}
          </MainFormSection>}
        <MainFormActions inline={!record} processing={processing} onCancel={onClose}
          tone={edit.remove ? 'danger' : 'success'} submit={edit.remove ? 'Excluir' : 'Salvar'} />
      </>}
    </MainForm>
  </RecordDialog>;
}
