import { Fragment } from 'react';
import { contactLabel, contactValue, type Contact } from './contacts';

// Linhas de contato para uma PreviewSection.
export default function ContactPreview({ contacts }: { contacts?: Contact[] }) {
  if (!contacts?.length) return <><dt>Contatos</dt><dd>Não informado</dd></>;

  return <>{contacts.map((contact, index) => {
    const label = contactLabel(contact.type);
    return <Fragment key={index}>
      <dt>{label}</dt>
      <dd>
        {contactValue(contact)}{contact.name !== label && ` (${contact.name})`}{!contact.active && ', inativo'}
      </dd>
    </Fragment>;
  })}</>;
}
