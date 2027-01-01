import { MainFormSection } from '@/components/MainForm/MainForm';
import { Field, type Errors } from '@/components/MainForm/FormFields';
import ContactTable from './ContactTable';
import type { PersonRow } from './Directory.types';

export default function PersonContactFields({ person, errors, readOnly = false }: {
  person: PersonRow | null;
  errors: Errors;
  readOnly?: boolean;
}) {
  return <MainFormSection title="Informações de contato" tourTarget="person-contact">
    <Field label="Pessoa de contato" name="contact_name" defaultValue={person?.contact_name ?? ''} error={errors.contact_name} />
    <Field label="Site" name="website" type="url" placeholder="https://" defaultValue={person?.website ?? ''} error={errors.website} />
    <ContactTable initial={person?.contacts} errors={errors} readOnly={readOnly} />
  </MainFormSection>;
}
