import { useContext, useId } from 'react';
import MainForm, { MainFormActions, MainFormFooter, MainFormSection } from '@/components/MainForm/MainForm';
import { Field, Select } from '@/components/MainForm/FormFields';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import FormField from '@/components/FormField/FormField';
import RecordDialog from '@/app/shared/RecordDialog';
import { RecordFormContext } from '@/components/PageTabs/RecordTabsContext';
import { useApiPage } from '@/hooks/useApiPage';
import type { SessionProps } from '@/types/Session.types';
import { article, type CatalogConfig, type CatalogRow, type CompanyOption } from './CompanyCatalog.types';

export default function CatalogEditor({ config, row, creatable = [] }: {
  config: CatalogConfig;
  row: CatalogRow | null;
  creatable?: CompanyOption[];
}) {
  const { auth } = useApiPage<SessionProps>().props;
  const companiesId = useId();
  const record = useContext(RecordFormContext);
  if (!record) return null;

  const onClose = record.cancel;
  const can = (action: string) => auth.permissions.includes(`account.${config.module}.${action}`);
  const readOnly = auth.inspection_mode === 'read-only';
  const active = config.masculine ? 'Ativo' : 'Ativa';
  const inactive = config.masculine ? 'Inativo' : 'Inativa';
  // A situação só oferece o que a pessoa pode aplicar; a situação atual sempre aparece.
  const situation = [
    ...(row?.active === true || can('activate') || (!row && can('create')) ? [{ value: '1', label: active }] : []),
    ...(row?.active === false || can('deactivate') ? [{ value: '0', label: inactive }] : []),
  ];

  return (
    <RecordDialog inline
      open
      bootstrap
      manageFocus
      size="large"
      title={row ? `Editar ${config.noun}: ${row.name}` : `Cadastrar ${config.noun}`}
      onClose={onClose}
    >
      <div data-tour={`${config.tour}-editor`}>
        <MainForm
          action={row ? `@/${config.segment}/${row.id}` : `@/${config.segment}`}
          method={row ? 'patch' : 'post'}
          options={{ preserveScroll: true }}
        >
          {({ errors, processing }) => (
            <>
              <fieldset disabled={readOnly} style={{ border: 0, padding: 0, margin: 0, minWidth: 0 }}>
                <MainFormSection title={`Dados d${article(config)} ${config.noun}`} tourTarget={`${config.tour}-fields`}>
                  {row ? (
                    <Field label="Empresa" value={row.company} readOnly
                      info="A empresa de um registro não muda. Para usar o mesmo nome em outra empresa, cadastre novamente." />
                  ) : creatable.length > 1 && (
                    <FormField id={companiesId} label="Empresas" requiredIndicator passiveLabel layout="horizontal" error={errors.companies}
                      info={`Escolha em quais empresas ${config.masculine ? 'o' : 'a'} ${config.noun} vale. O cadastro cria um registro em cada empresa escolhida.`}>
                      <div data-tour={`${config.tour}-companies`}>
                        {creatable.map((company) => (
                          <ChoiceControl key={company.code} type="checkbox" tone="primary" id={`${config.tour}-company-${company.code}`}
                            name="companies[]" value={company.code} label={company.name} />
                        ))}
                      </div>
                    </FormField>
                  )}
                  <Field label="Nome" name="name" defaultValue={row?.name} error={errors.name} maxLength={100} required />
                  <Select
                    label="Situação"
                    info={`${config.masculine ? 'Departamentos inativos' : 'Funções inativas'} permanecem no histórico, mas não podem ser escolhid${config.masculine ? 'o' : 'a'}s em novos cadastros.`}
                    name="active"
                    required
                    defaultValue={row?.active === false ? '0' : '1'}
                    options={situation}
                    error={errors.active}
                  />
                </MainFormSection>
              </fieldset>
              {readOnly ? (
                <MainFormFooter tourTarget={`${config.tour}-modal-actions`}>
                  <Button tone="white" onClick={onClose}>Fechar</Button>
                </MainFormFooter>
              ) : (
                <MainFormActions processing={processing} onCancel={onClose} tourTarget={`${config.tour}-modal-actions`} />
              )}
            </>
          )}
        </MainForm>
      </div>
    </RecordDialog>
  );
}
