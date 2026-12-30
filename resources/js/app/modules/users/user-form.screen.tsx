import { useState } from 'react';
import { Select } from '@/components/MainForm/FormFields';
import UserPersonPicker, { type PersonCandidate } from './UserPersonPicker';
import MainForm, { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import TagSelect from '@/components/TagSelect/TagSelect';
import CardBox from '@/components/CardBox/CardBox';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import UserFields from './UserFields';
import AssignmentFields, { type AssignmentOption } from '@/app/modules/access/AssignmentFields';

export default function UserForm({ tenant, assignmentOptions = [], canReusePerson = false }: {
  tenant: boolean;
  canReusePerson?: boolean;
  assignmentOptions?: AssignmentOption[];
}) {
  const [mode, setMode] = useState('new');
  const [person, setPerson] = useState<PersonCandidate>();
  const existing = tenant && mode === 'existing';
  const action = tenant ? '@/usuarios' : '/saas/usuarios';
  return (
    <ModuleLayout title={tenant ? 'Cadastrar usuário da conta' : 'Cadastrar administrador da plataforma'} tenant={tenant} userPage
      breadcrumb={[{ label: 'Usuários', href: action }, { label: 'Cadastrar' }]}>
      <CardBox>
        <MainForm action={action} method="post">
          {({ errors, processing }) => (
            <>
              <MainFormSection title="Dados do usuário" tourTarget="user-registration">
                {tenant && canReusePerson && (
                  <Select label="Tipo de cadastro" name="person_registration" value={mode}
                    options={[
                      { value: 'new', label: 'Pessoa ainda não cadastrada' },
                      { value: 'existing', label: 'Pessoa já cadastrada' },
                    ]}
                    onChange={(value) => { setMode(value); setPerson(undefined); }} />
                )}
                {existing && <UserPersonPicker value={person} onChange={setPerson} error={errors.person_id} />}
                {(!existing || person) && (
                  <UserFields key={person?.id ?? mode} errors={errors} accountRoles={tenant} person={person} />
                )}
              </MainFormSection>
              {tenant && (
                <MainFormSection title="Primeira atribuição" tourTarget="user-assignment">
                  <AssignmentFields options={assignmentOptions} errors={errors} required />
                </MainFormSection>
              )}
              {tenant && (
                <MainFormSection title="Etiquetas" tourTarget="user-tags">
                  <TagSelect
                    options={[{ id: 0, name: 'Usuário', color: '#3563e9', locked: true, displayOnly: true }]}
                    selected={[0]}
                    onChange={() => undefined}
                    disabled
                  />
                </MainFormSection>
              )}
              <MainFormActions processing={processing || (existing && !person)} cancelHref={action} />
            </>
          )}
        </MainForm>
      </CardBox>
    </ModuleLayout>
  );
}
