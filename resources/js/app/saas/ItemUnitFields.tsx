import { Field, type Errors } from '@/components/BusinessForm/BusinessFormFields';

export default function ItemUnitFields({ errors, initial }: {
  errors: Errors;
  initial?: { name: string; abbreviation?: string };
}) {
  return <>
    <Field label="Descrição" name="name" required maxLength={120} defaultValue={initial?.name} error={errors.name} />
    <Field label="Abreviatura" name="abbreviation" required maxLength={12}
      defaultValue={initial?.abbreviation} error={errors.abbreviation} />
  </>;
}
