import { useId, useState } from 'react';
import CardBox from '@/components/CardBox/CardBox';
import FormField from '@/components/FormField/FormField';
import MainForm, { MainFormActions, MainFormSection } from '@/components/MainForm/MainForm';
import YesNoControl from '@/components/YesNoControl/YesNoControl';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { useApiPage } from '@/hooks/useApiPage';

type Requirement = {
  module: string;
  label: string;
  // Conta financeira, maquineta e cartão de crédito classificam um saldo, que não tem centro de custos.
  has_cost_center: boolean;
  plan_required: boolean;
  cost_center_required: boolean;
};

const fields = [
  { name: 'plan_required', label: 'Plano de contas obrigatório' },
  { name: 'cost_center_required', label: 'Centro de custos obrigatório' },
] as const;

function ModuleRequirements({ requirement, writable }: { requirement: Requirement; writable: boolean }) {
  const id = useId();
  const [pending, setPending] = useState<Requirement>();
  const draft = pending ?? requirement;
  const shown = fields.filter(({ name }) => name === 'plan_required' || requirement.has_cost_center);
  const path = '@/configuracoes/contabil/' + requirement.module;

  return <MainForm action={path} method="patch" onSuccess={() => setPending(undefined)}>
    {({ errors, processing }) => <>
      <MainFormSection title={requirement.label} tourTarget="accounting-requirements">
        {!requirement.has_cost_center && <input type="hidden" name="cost_center_required" value="0" />}
        {shown.map(({ name, label }) => {
          const fieldId = id + name;
          return <FormField key={name} id={fieldId} label={label} layout="horizontal" error={errors[name]} passiveLabel>
            <YesNoControl name={name} value={draft[name]} labelledBy={fieldId + '-label'}
              describedBy={errors[name] ? fieldId + '-error' : undefined} disabled={!writable || processing}
              onChange={(value) => setPending({ ...draft, [name]: value })} />
          </FormField>;
        })}
      </MainFormSection>
      {writable && <MainFormActions processing={processing} onCancel={() => setPending(undefined)}
        submitDisabled={fields.every(({ name }) => draft[name] === requirement[name])} />}
    </>}
  </MainForm>;
}

export default function AccountingRequirements({ requirements, can_update: canUpdate }: {
  requirements: Requirement[];
  can_update: boolean;
}) {
  const { props } = useApiPage();
  const writable = canUpdate && props.auth.inspection_mode !== 'read-only';

  return <ModuleLayout tenant title="Contábil" breadcrumb={[{ label: 'Configurações' }, { label: 'Contábil' }]}>
    {requirements.map((requirement) => <CardBox key={requirement.module}>
      <ModuleRequirements requirement={requirement} writable={writable} />
    </CardBox>)}
  </ModuleLayout>;
}
