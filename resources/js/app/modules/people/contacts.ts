import { formatMasked } from '@/app/platform/accounts/ClientFormFields';

// Mesmos tipos de App\Support\Contacts\ContactType.
export const contactTypes = [
  { value: 'cell_phone', label: 'Celular', icon: 'fa fa-mobile' },
  { value: 'phone', label: 'Telefone', icon: 'fa fa-phone' },
  { value: 'billing_phone', label: 'Telefone de cobrança', icon: 'fa fa-phone' },
  { value: 'whatsapp', label: 'WhatsApp', icon: 'fa fa-whatsapp' },
  { value: 'billing_whatsapp', label: 'WhatsApp de cobrança', icon: 'fa fa-whatsapp' },
  { value: 'email', label: 'E-mail', icon: 'fa fa-envelope-o' },
  { value: 'billing_email', label: 'E-mail de cobrança', icon: 'fa fa-envelope-o' },
] as const;

export type Contact = { type: string; name: string; value: string; active: boolean };

export const isEmailContact = (type: string) => type === 'email' || type === 'billing_email';

export const contactLabel = (type: string) => contactTypes.find(({ value }) => value === type)?.label ?? 'Contato';

// Só números com DDD recebem a máscara; valores antigos fora desse formato aparecem inteiros.
export const contactValue = ({ type, value }: Pick<Contact, 'type' | 'value'>) =>
  !isEmailContact(type) && /^\d{10,11}$/.test(value) ? formatMasked(value, 'phone') : value;

// Lê de volta a lista que a tabela de contatos envia no formulário.
export function readContacts(values: FormData, prefix: string): Contact[] {
  const contacts: Contact[] = [];
  const field = (key: string) => String(values.get(`${prefix}[contacts][${contacts.length}][${key}]`) ?? '');
  while (values.has(`${prefix}[contacts][${contacts.length}][type]`)) {
    contacts.push({ type: field('type'), name: field('name'), value: field('value'), active: field('active') === '1' });
  }
  return contacts;
}
