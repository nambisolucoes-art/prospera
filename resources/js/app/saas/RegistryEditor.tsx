import { useState } from 'react';
import BusinessForm, { BusinessFormActions, BusinessFormSection } from '@/components/BusinessForm/BusinessForm';
import { Field } from '@/components/BusinessForm/BusinessFormFields';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import Modal from '@/components/Modal/Modal';
import { usePendingFormNavigation } from '@/hooks/usePendingFormNavigation';

export type RegistryEntry = { id: number; name: string; analytical?: boolean; abbreviation?: string };
export type RegistryEdit = { base: string; entry?: RegistryEntry; parent?: RegistryEntry; remove?: boolean };

export default function RegistryEditor({ edit, unit, onClose, onSave }: {
  edit: RegistryEdit; unit?: boolean; onClose: () => void; onSave: () => void;
}) {
  const form = usePendingFormNavigation();
  const [analytical, setAnalytical] = useState(edit.entry?.analytical ?? true);
  const method = edit.remove ? 'delete' : edit.entry ? 'patch' : 'post';
  const action = edit.entry ? edit.base + '/' + edit.entry.id : edit.base;
  const close = () => { if (form.confirmDiscard()) onClose(); };

  return <Modal open manageFocus onClose={close}
    title={edit.remove ? 'Excluir cadastro' : edit.entry ? 'Editar cadastro' : 'Novo cadastro'}>
    <BusinessForm action={action} method={method} options={{ beforeNavigate: form.markSaved }}
      onChange={form.markDirty} onSuccess={onSave}>
      {({ errors, processing }) => <>
        {edit.remove
          ? <p>Confirme a exclusão de <strong>{edit.entry?.name}</strong>.</p>
          : <BusinessFormSection title="Dados do cadastro">
            {edit.parent && <Field label="Grupo superior" value={edit.parent.name} readOnly />}
            {edit.parent && <input name="parent_id" type="hidden" value={edit.parent.id} />}
            <Field label="Descrição" name="name" required maxLength={120} defaultValue={edit.entry?.name} error={errors.name} />
            {unit ? <Field label="Abreviatura" name="abbreviation" required maxLength={12}
              defaultValue={edit.entry?.abbreviation} error={errors.abbreviation} />
              : <div className="business-form__control-start items-choices" role="group" aria-label="Tipo de classificação">
                <input type="hidden" name="analytical" value={analytical ? '1' : '0'} />
                <ChoiceControl type="radio" name="classification" tone="primary" id="registry-analytical" label="Analítico"
                  checked={analytical} onChange={() => setAnalytical(true)} />
                <ChoiceControl type="radio" name="classification" tone="primary" id="registry-synthetic" label="Sintético"
                  checked={!analytical} onChange={() => setAnalytical(false)} />
                {errors.analytical && <p role="alert" className="formField__error">{errors.analytical}</p>}
                {errors.parent_id && <p role="alert" className="formField__error">{errors.parent_id}</p>}
              </div>}
          </BusinessFormSection>}
        <BusinessFormActions inline processing={processing} onCancel={close}
          tone={edit.remove ? 'danger' : 'success'} submit={edit.remove ? 'Excluir' : 'Salvar'} />
      </>}
    </BusinessForm>
  </Modal>;
}
