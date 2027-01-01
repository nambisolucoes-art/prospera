import { useId, useState } from 'react';
import FormField from '@/components/FormField/FormField';
import { Field, Select, type Errors } from '@/components/MainForm/FormFields';
import YesNoControl from '@/components/YesNoControl/YesNoControl';
import FinancialCatalog, { type CatalogPage, type CatalogRow } from './FinancialCatalog';

type AccountType = CatalogRow & {
  nature: string; requires_branch: boolean; requires_number: boolean; technical_key: string | null;
};
type Option = { value: string; label: string };

function AccountTypeFields({ errors, entry, natures }: { errors: Errors; entry?: AccountType; natures: Option[] }) {
  const id = useId();
  const [nature, setNature] = useState(entry?.nature ?? 'institution');
  const [branch, setBranch] = useState(entry?.requires_branch ?? true);
  const [number, setNumber] = useState(entry?.requires_number ?? true);
  return <>
    <Field label="Nome" name="name" required maxLength={80} defaultValue={entry?.name} error={errors.name} />
    <Select label="Natureza" name="nature" required value={nature} onChange={setNature} options={natures} error={errors.nature}
      info="Define em que total a conta entra e quais dados ela pede." />
    {nature === 'institution' && <>
      <FormField id={id + 'branch'} label="Exige agência" layout="horizontal" passiveLabel>
        <YesNoControl name="requires_branch" value={branch} onChange={setBranch} labelledBy={id + 'branch-label'} />
      </FormField>
      <FormField id={id + 'number'} label="Exige número da conta" layout="horizontal" passiveLabel>
        <YesNoControl name="requires_number" value={number} onChange={setNumber} labelledBy={id + 'number-label'} />
      </FormField>
    </>}
  </>;
}

export default function AccountTypes({ natures, suggestions, ...page }: CatalogPage<AccountType> & {
  natures: Option[];
  suggestions: string[];
}) {
  return <FinancialCatalog page={page} title="Tipos de conta" singular="tipo de conta" tour="financial-account-types"
    path="@/financeiro/tipos-de-conta" suggestions={suggestions} locked={(row) => row.technical_key !== null} columns={[
      { id: 'name', label: 'Nome', width: 240, compact: true, render: (row) => row.name },
      { id: 'nature', label: 'Natureza', width: 200, render: (row) =>
        natures.find(({ value }) => value === row.nature)?.label ?? 'Do sistema' },
      { id: 'required', label: 'Exige', width: 200, render: (row) =>
        [row.requires_branch && 'Agência', row.requires_number && 'Conta'].filter(Boolean).join(' e ') || 'Somente o nome' },
    ]} fields={(errors, entry) => <AccountTypeFields errors={errors} entry={entry} natures={natures} />} />;
}
