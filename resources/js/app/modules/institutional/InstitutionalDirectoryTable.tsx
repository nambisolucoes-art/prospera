import { useState, type FormEvent } from 'react';
import Button from '@/components/Button/Button';
import { MainFormActions } from '@/components/MainForm/MainForm';
import { Field, Select } from '@/components/MainForm/FormFields';
import RecordDialog from '@/app/shared/RecordDialog';
import Table from '@/components/Table/Table';
import { useFormChanges } from '@/components/UnsavedChanges/useFormChanges';
import { useApiForm } from '@/hooks/useApiForm';
import { formatMasked } from '@/app/platform/accounts/ClientFormFields';
import { ownerBase, type ProfileNetwork, type ProfileOwner, type ProfileSection } from './InstitutionalProfile.types';

type Row = { type: string; name: string; value: string };
const contactTypes = [
  { value: 'phones', label: 'Telefone' }, { value: 'whatsapps', label: 'WhatsApp' }, { value: 'emails', label: 'E-mail' },
];

function readRows(section: ProfileSection): Row[] {
  const value = section.draft.value ?? {};
  if (section.key === 'social_links') {
    const items = (value.items ?? []) as { network: string; name?: string; url: string }[];
    return items.map(item => ({ type: item.network, name: item.name ?? '', value: item.url }));
  }

  const sectors = value.sectors as Record<string, Record<number, string>> | undefined;
  return contactTypes.flatMap(({ value: type }) =>
    ((value[type] ?? []) as string[]).map((contact, index) => ({ type, name: sectors?.[type]?.[index] ?? '', value: contact })));
}

export default function InstitutionalDirectoryTable({ section, owner, networks, writable }: {
  section: ProfileSection; owner: ProfileOwner; networks: ProfileNetwork[]; writable: boolean;
}) {
  const contacts = section.key === 'contacts';
  const options = contacts ? contactTypes : [...networks.map(n => ({ value: n.key, label: n.label })), { value: 'other', label: 'Outra' }];
  const rows = readRows(section);
  const form = useApiForm({});
  const changes = useFormChanges();
  const [dialog, setDialog] = useState<{ index: number; deleting: boolean; row: Row }>();
  const base = `${ownerBase(owner)}/secoes/${section.key}`;
  const noun = contacts ? 'contato' : 'rede social';
  const open = (index: number, deleting = false) => {
    form.clearErrors();
    setDialog({ index, deleting, row: rows[index] ?? { type: options[0].value, name: '', value: '' } });
  };
  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!dialog) return;
    const next = [...rows];
    next.splice(dialog.index, 1, ...(dialog.deleting ? [] : [dialog.row]));
    const body = new FormData();
    body.set('mode', 'override');
    const collection = contacts ? 'entries' : 'items';
    if (!next.length) body.set(`value[${collection}]`, '');
    next.forEach((row, index) => {
      const prefix = `value[${collection}][${index}]`;
      body.set(`${prefix}[${contacts ? 'type' : 'network'}]`, row.type);
      body.set(`${prefix}[${contacts ? 'value' : 'url'}]`, row.value);
      if (contacts || row.type === 'other') body.set(`${prefix}[${contacts ? 'sector' : 'name'}]`, row.name);
    });
    void form.submit('patch', base, { preserveScroll: true, onSuccess: () => setDialog(undefined) }, body);
  };
  const changeMode = (mode: string) => {
    const data = new FormData();
    data.set('mode', mode);
    void form.submit('patch', base, { preserveScroll: true }, data);
  };
  const update = (change: Partial<Row>) => setDialog(current => current && ({ ...current, row: { ...current.row, ...change } }));
  return <>
    <div className="institutional__table-scroll">
      <Table condensed striped aria-label={section.label}>
        <thead><tr><th>{contacts ? 'Tipo' : 'Rede social'}</th>{contacts && <th>Setor</th>}
          <th>{contacts ? 'Contato' : 'Link'}</th>{writable && <th>Ações</th>}</tr></thead>
        <tbody>{rows.map((row, index) => <tr key={index}>
          <td>{row.type === 'other' ? row.name : options.find(option => option.value === row.type)?.label}</td>
          {contacts && <td>{row.name || 'Não informado'}</td>}<td>{row.value}</td>
          {writable && <td><div className="institutional__row-actions">
            <Button size="xs" tone="primary" className="institutional__edit" rowEdit labelIconClass="fa fa-pencil"
              aria-haspopup="dialog" onClick={() => open(index)}>Editar</Button>
            <Button size="xs" tone="danger" iconOnly leftIconClass="fa fa-eraser" aria-label={`Excluir ${noun} ${row.value}`}
              onClick={() => open(index, true)} />
          </div></td>}
        </tr>)}
        {!rows.length && <tr><td colSpan={(contacts ? 3 : 2) + Number(writable)}>
          {contacts ? 'Nenhum contato público cadastrado.' : 'Nenhuma rede social cadastrada.'}
        </td></tr>}</tbody>
      </Table>
    </div>
    {writable && <div className="institutional__row-actions">
      <Button size="sm" tone="white" leftIconClass="fa fa-plus" disabled={rows.length >= (contacts ? 15 : 20)}
        onClick={() => open(rows.length)}>Adicionar {noun}</Button>
      {owner.type === 'establishment' && section.draft.mode !== 'inherit' &&
        <Button size="sm" tone="white" disabled={form.processing} onClick={() => changeMode('inherit')}>Voltar a herdar</Button>}
      {owner.type === 'establishment' && section.can_disable && section.draft.mode !== 'disabled' &&
        <Button size="sm" tone="white" disabled={form.processing} onClick={() => changeMode('disabled')}>Desativar</Button>}
    </div>}
    {dialog && <RecordDialog inline={!dialog.deleting} open bootstrap manageFocus title={`${dialog.deleting ? 'Excluir' : dialog.index === rows.length ? 'Adicionar' : 'Editar'} ${noun}`}
      onClose={() => { if (!form.processing) setDialog(undefined); }}>
      <form className="business-form" {...changes.watch} onSubmit={submit}>
        {dialog.deleting ? <p>Excluir {dialog.row.value}?</p> : <>
          <Select label={contacts ? 'Tipo de contato' : 'Rede social'} value={dialog.row.type} options={options}
            onChange={type => update({ type })} />
          {(contacts || dialog.row.type === 'other') && <Field label={contacts ? 'Setor' : 'Nome da rede'}
            value={dialog.row.name} maxLength={80} required={!contacts} onChange={e => update({ name: e.target.value })} />}
          <Field label={contacts ? options.find(option => option.value === dialog.row.type)!.label : 'Link'}
            required value={dialog.row.value} type={!contacts ? 'url' : dialog.row.type === 'emails' ? 'email' : 'tel'}
            leadingIcon={contacts ? (dialog.row.type === 'emails' ? 'fa fa-envelope-o' : dialog.row.type === 'phones' ? 'fa fa-phone' : 'fa fa-whatsapp') : 'fa fa-link'}
            onChange={e => {
              const value = e.target.value;
              const localPhone = contacts && dialog.row.type !== 'emails' && !value.startsWith('+') && value.replace(/\D/g, '').length <= 11;
              update({ value: localPhone ? formatMasked(value, 'phone') : value });
            }} />
        </>}
        {Object.entries(form.errors).map(([key, error]) => <p key={key} role="alert" className="formField__error">{error}</p>)}
        <MainFormActions inline={dialog.deleting} processing={form.processing} onCancel={() => setDialog(undefined)}
          submit={dialog.deleting ? 'Excluir' : 'Salvar'} tone={dialog.deleting ? 'danger' : 'success'} />
      </form>
    </RecordDialog>}
    {!dialog && Object.entries(form.errors).map(([key, error]) => <p role="alert" key={key}>{error}</p>)}
  </>;
}
