import { useState } from 'react';
import MainForm, { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import { Field, Select } from '@/components/MainForm/FormFields';
import TaxDocumentField from '@/components/MainForm/TaxDocumentField';
import AccountOrganizationFields from './AccountOrganizationFields';
import { formatTaxDocument } from '@/utils/formatTaxDocument';
import { AddressFields, LookupButton } from './ClientFormFields';
import type { ClientData } from './ClientForm.types';
import ContactTable from '@/app/modules/people/ContactTable';
import UserFields from '@/app/modules/users/UserFields';
import { useCnpjLookup } from '@/app/modules/people/useCnpjLookup';

export default function ClientForm({
  client,
  tenant = false,
  organizationBack,
}: {
  client?: ClientData;
  tenant?: boolean;
  organizationBack?: string;
}) {
  const [type, setType] = useState(client?.person_type ?? 'company');
  const [document, setDocument] = useState(client?.document ?? '');
  const [name, setName] = useState(client?.name ?? '');
  const [tradeName, setTradeName] = useState(client?.details?.trade_name ?? '');
  const cnpjLookup = useCnpjLookup(setName, setTradeName);
  const company = (tenant ? client?.person_type : type) === 'company';
  const required = !tenant && (!client || Boolean(client.document));
  const tenantAction = organizationBack ? '@?origem=organizacao' : '@';
  const action = tenant ? tenantAction : client ? `/saas/contas/${client.id}` : '/saas/contas';

  function updateDocument(value: string) {
    setDocument(value);
    cnpjLookup.reset();
  }

  return (
    <MainForm action={action}
      method={client ? 'patch' : 'post'}>
      {({ errors, processing }) => (
        <>
          <MainFormSection title={tenant ? 'Dados do contratante' : 'Informações da conta'} note={<><span className="formField__required" aria-hidden="true">*</span>Campos obrigatórios</>}>
            {!tenant && <Select label="Tipo de pessoa" name="person_type" value={type}
              options={[{ value: 'company', label: 'Pessoa jurídica' }, { value: 'individual', label: 'Pessoa física' }]} onChange={(value) => {
              const nextType = value === 'individual' ? 'individual' : 'company';
              setType(nextType);
              updateDocument(nextType === client?.person_type ? client.document ?? '' : '');
            }} error={errors.person_type} />}
            <Field label={company ? 'Razão social' : 'Nome'} name="name" value={name} onChange={(event) => setName(event.target.value)} error={errors.name} required />
            {!tenant && <TaxDocumentField personType={company ? 'company' : 'individual'} name="document"
              info={company ? "Informe um CNPJ válido. Buscar CNPJ exige um CNPJ numérico completo e preenche os nomes que ainda estiverem vazios." : "Informe um CPF válido para identificar o contratante."}
              value={document} onChange={(event) => updateDocument(event.target.value)}
              action={company && <LookupButton label="Buscar CNPJ" loading={cnpjLookup.loading} onClick={() => void cnpjLookup.lookup(document)} />}
              error={cnpjLookup.error} errors={errors} required={required} />}
            {company && <Field label="Nome fantasia" name="details[trade_name]" value={tradeName}
              onChange={(event) => setTradeName(event.target.value)} error={errors['details.trade_name']} />}
            {!tenant && <Field label="Plano" name="plan" defaultValue={client?.plan ?? ''} error={errors.plan} />}
            {tenant && client?.document && (
              <Field label={client.person_type === 'company' ? 'CNPJ' : 'CPF'} readOnly compact
                value={formatTaxDocument(client.document, client.person_type ?? 'company')}
                title="O documento do contratante é mantido pela plataforma." />
            )}
            {!tenant && client && <Select label="Status" name="active" defaultValue={client.active ? '1' : '0'} error={errors.active}
              options={[{ value: '1', label: 'Ativa' }, { value: '0', label: 'Inativa' }]} />}
          </MainFormSection>
          <AddressFields initial={client?.details?.address} errors={errors} />
          <MainFormSection title="Informações de contato" tourTarget="account-contact">
            <ContactTable initial={client?.details?.contacts} errors={errors} required={required}
              namePrefix="details" errorPrefix="details" />
          </MainFormSection>
          {!client && <AccountOrganizationFields errors={errors} contractorIsCompany={company} />}
          {!client && (
            <MainFormSection title="Administrador da conta">
              <UserFields errors={errors} prefix="administrator" />
            </MainFormSection>
          )}
          <MainFormActions
            processing={processing} cancelHref={tenant ? (organizationBack ?? '@') : '/dashboard'} />
        </>
      )}
    </MainForm>
  );
}
