import { tagModules } from './tagModules';
import BusinessForm, {
  BusinessFormActions,
  BusinessFormSection,
} from '@/components/BusinessForm/BusinessForm';
import { Field, Select } from '@/components/BusinessForm/BusinessFormFields';
import ColorPicker from '@/components/ColorPicker/ColorPicker';
import Button from '@/components/Button/Button';
import RecordDialog from './RecordDialog';
import { useApiPage } from '@/hooks/useApiPage';
import type { SessionProps } from '@/types/Session.types';
import type { TagRow } from './Directory.types';
import './TagEditor.css';
export default function TagEditor({
  tag,
  onClose,
  onSave,
}: {
  tag: TagRow | null;
  onClose: () => void;
  onSave?: () => void;
}) {
  const { auth } = useApiPage<SessionProps>().props;
  const readOnly =
    auth.inspection_mode === 'read-only' || Boolean(tag?.system_key);
  const title = tag ? `Editar etiqueta: ${tag.name}` : 'Cadastrar etiqueta';
  return (
    <RecordDialog inline
      open
      bootstrap
      manageFocus
      size="large"
      contentClassName="tag-editor"
      title={title}
      onClose={onClose}
    >
      <div data-tour="tag-editor">
        <BusinessForm
          className="business-form--wide-labels"
          action={tag ? `@/etiquetas/${tag.id}` : '@/etiquetas'}
          method={tag ? 'patch' : 'post'}
          options={{ preserveScroll: true }}
          onSuccess={onSave}
        >
          {({ errors, processing }) => (
            <>
              <fieldset disabled={readOnly} className="tag-editor__fields">
                <BusinessFormSection
                  title="Dados da etiqueta"
                  tourTarget="tag-fields"
                >
                  <Field
                    label="Nome"
                    name="name"
                    defaultValue={tag?.name}
                    error={errors.name}
                    required
                  />
                  <Select
                    label="Módulo"
                    info="Define em qual cadastro a etiqueta pode ser utilizada."
                    name="module"
                    defaultValue={tag?.module ?? 'customers'}
                    options={tag?.module === 'people'
                      ? [{ value: 'people', label: 'Cadastro anterior' }]
                      : tagModules}
                    error={errors.module}
                  />
                  <Select
                    label="Situação"
                    info="Etiquetas inativas mantêm os vínculos existentes, mas não podem ser selecionadas em novos vínculos."
                    name="active"
                    required
                    defaultValue={tag?.active === false ? '0' : '1'}
                    options={[
                      ...((tag?.active !== false || auth.permissions.includes('account.tags.activate')) ? [{ value: '1', label: 'Ativa' }] : []),
                      ...((tag?.active === false || auth.permissions.includes('account.tags.deactivate')) ? [{ value: '0', label: 'Inativa' }] : []),
                    ]}
                    error={errors.active}
                  />
                  <ColorPicker
                    defaultValue={tag?.color ?? '#3563e9'}
                    error={errors.color}
                  />
                </BusinessFormSection>
              </fieldset>
              <div data-tour="tag-modal-actions">
                {readOnly ? (
                  <Button tone="white" onClick={onClose}>
                    Fechar
                  </Button>
                ) : (
                  <BusinessFormActions
                    inline
                    processing={processing}
                    onCancel={onClose}
                  />
                )}
              </div>
            </>
          )}
        </BusinessForm>
      </div>
    </RecordDialog>
  );
}
