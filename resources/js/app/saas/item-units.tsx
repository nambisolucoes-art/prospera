import { useState } from 'react';
import BusinessList, { type PageSummary } from '@/components/BusinessList/BusinessList';
import Button from '@/components/Button/Button';
import { useApiPage } from '@/hooks/useApiPage';
import RegistryEditor, { type RegistryEdit, type RegistryEntry } from './RegistryEditor';
import SaasLayout from './SaasLayout';

export default function ItemUnits({ units, abilities }: {
  units: PageSummary & { data: RegistryEntry[] };
  abilities: Record<'create' | 'update' | 'delete', boolean>;
}) {
  const { url, props: { auth } } = useApiPage();
  const [edit, setEdit] = useState<RegistryEdit>();
  const base = new URL(url, window.location.origin).pathname;
  const writable = auth.inspection_mode !== 'read-only';

  return <SaasLayout tenant title="Unidades de medida" breadcrumb={[
    { label: 'Cadastros' }, { label: 'Unidades de medida' },
  ]} actions={writable && abilities.create && <Button tone="primary" labelIconClass="fa fa-plus"
    onClick={() => setEdit({ base })}>Cadastrar</Button>}>
    <BusinessList label="Unidades de medida" preferenceKey="item-units" page={units} rows={units.data}
      empty="Nenhuma unidade de medida cadastrada." rowKey={(entry) => entry.id} columns={[
        { id: 'name', label: 'Descrição', width: 250, compact: true, render: (entry) => entry.name },
        { id: 'abbreviation', label: 'Abreviatura', width: 140, compact: true, render: (entry) => entry.abbreviation },
        ...((writable && (abilities.update || abilities.delete)) ? [{
          id: 'actions', label: 'Ações', width: 100, locked: true, render: (entry: RegistryEntry) =>
            <div className="business-list__actions">
              {abilities.update && <Button tone="primary" iconOnly leftIconClass="fa fa-pencil"
                aria-label={'Editar ' + entry.name} onClick={() => setEdit({ base, entry })} />}
              {abilities.delete && <Button tone="danger" iconOnly leftIconClass="fa fa-trash"
                aria-label={'Excluir ' + entry.name} onClick={() => setEdit({ base, entry, remove: true })} />}
            </div>,
        }] : []),
      ]} />
    {edit && <RegistryEditor unit edit={edit} onClose={() => setEdit(undefined)} onSave={() => setEdit(undefined)} />}
  </SaasLayout>;
}
