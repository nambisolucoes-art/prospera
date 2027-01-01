import { useId, useState, type FormEvent } from 'react';
import Button from '@/components/Button/Button';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import { Field, Select } from '@/components/MainForm/FormFields';
import Modal from '@/components/Modal/Modal';
import { formatMasked } from '@/app/platform/accounts/ClientFormFields';
import { contactTypes, contactValue, isEmailContact, type Contact } from './contacts';

type ContactErrors = { type?: string; name?: string; value?: string };

export default function ContactEditor({ initial, errors: initialErrors = {}, onSave, onClose }: {
  initial?: Contact;
  errors?: ContactErrors;
  onSave: (contact: Contact) => void;
  onClose: () => void;
}) {
  const formId = useId();
  const [type, setType] = useState(initial?.type ?? '');
  const [name, setName] = useState(initial?.name ?? '');
  const [value, setValue] = useState(initial ? contactValue(initial) : '');
  const [inactive, setInactive] = useState(initial ? !initial.active : false);
  const [errors, setErrors] = useState<ContactErrors>(initialErrors);
  const email = isEmailContact(type);

  function changeType(next: string) {
    // Um número não serve como e-mail, nem o contrário.
    if (type && isEmailContact(next) !== email) setValue('');
    setType(next);
  }

  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    const clean = email ? value.trim().toLowerCase() : value.replace(/\D/g, '');
    const next: ContactErrors = {};
    if (!type) next.type = 'O tipo é obrigatório.';
    if (!name.trim()) next.name = 'O nome é obrigatório.';
    if (!clean) next.value = 'A descrição é obrigatória.';
    else if (type && email && !/^[^\s@]+@[^\s@]+$/.test(clean)) next.value = 'Informe um e-mail válido.';
    else if (type && !email && !/^\d{10,11}$/.test(clean)) next.value = 'Informe o número com DDD e 10 ou 11 dígitos.';
    setErrors(next);
    if (Object.keys(next).length) return;

    onSave({ type, name: name.trim(), value: clean, active: !inactive });
  }

  return <Modal open bootstrap manageFocus title={initial ? 'Editar contato' : 'Adicionar contato'}
    onClose={onClose} footer={(close) => <>
      <Button tone="white" onClick={() => void close()}>Cancelar</Button>
      <Button tone="success" type="submit" form={formId}>Salvar</Button>
    </>}>
    <form id={formId} className="business-form" noValidate onSubmit={save}>
      <Select label="Tipo" required value={type} onChange={changeType} error={errors.type}
        options={[{ value: '', label: 'Selecione' }, ...contactTypes.map(({ value, label }) => ({ value, label }))]} />
      <Field label="Nome" required maxLength={150} value={name} error={errors.name}
        placeholder="Ex.: Financeiro, recepção ou Maria" onChange={(event) => setName(event.target.value)} />
      <Field label="Descrição" required value={value} error={errors.value} disabled={!type}
        type={email ? 'email' : 'tel'} inputMode={email ? 'email' : 'numeric'}
        leadingIcon={contactTypes.find((option) => option.value === type)?.icon}
        placeholder={!type ? 'Selecione o tipo primeiro' : email ? 'nome@empresa.com.br' : '(00) 00000-0000'}
        onChange={(event) => setValue(email ? event.target.value : formatMasked(event.target.value, 'phone'))} />
      <div className="business-form__control-start">
        <ChoiceControl type="checkbox" tone="primary" id={formId + '-inactive'} checked={inactive}
          label="Inativo" onChange={setInactive} />
      </div>
    </form>
  </Modal>;
}
