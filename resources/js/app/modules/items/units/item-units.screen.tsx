import { useState } from 'react';
import MainTable, { type PageSummary } from '@/components/MainTable/MainTable';
import Button from '@/components/Button/Button';
import { useApiPage } from '@/hooks/useApiPage';
import ItemRegistryEditor, { type RegistryEdit, type RegistryEntry } from '@/app/modules/items/ItemRegistryEditor';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import { useRecordDetails } from '@/app/shared/useRecordDetails';

export default function ItemUnits({ units, abilities }: {
  units: PageSummary & { data: RegistryEntry[] };
  abilities: Record<'create' | 'update' | 'delete', boolean>;
}) {
  const { url, props: { auth } } = useApiPage();
  const record = useRecordDetails();
  const [edit, setEdit] = useState<RegistryEdit>();
  const base = new URL(url, window.location.origin).pathname;
  const writable = auth.inspection_mode !== 'read-only';

  return <ModuleLayout tenant title="Unidades de medida" records recordDetails={record.details} onCloseRecord={record.close}
    registration={writable && abilities.create ? { render: (close) =>
      <ItemRegistryEditor unit edit={{ base }} onClose={close} />,
    } : undefined}>
    <MainTable label="Unidades de medida" preferenceKey="item-units" page={units} rows={units.data}
      empty="Nenhuma unidade de medida cadastrada." rowKey={(entry) => entry.id} columns={[
        { id: 'name', label: 'Descrição', width: 250, compact: true, render: (entry) => entry.name },
        { id: 'abbreviation', label: 'Abreviatura', width: 140, compact: true, render: (entry) => entry.abbreviation },
        ...((writable && (abilities.update || abilities.delete)) ? [{
          id: 'actions', label: 'Ações', width: 100, locked: true, render: (entry: RegistryEntry) =>
            <div className="business-list__actions">
              {abilities.update && <Button tone="primary" iconOnly rowEdit leftIconClass="fa fa-pencil"
                aria-label={'Editar ' + entry.name} onClick={(event) => record.open(event.currentTarget, (close) =>
                  <ItemRegistryEditor unit edit={{ base, entry }} onClose={close} />,
                )} />}
              {abilities.delete && <Button tone="danger" iconOnly leftIconClass="fa fa-eraser"
                aria-label={'Excluir ' + entry.name} onClick={() => setEdit({ base, entry, remove: true })} />}
            </div>,
        }] : []),
      ]} />
    {edit && <ItemRegistryEditor unit edit={edit} onClose={() => setEdit(undefined)} onSave={() => setEdit(undefined)} />}
  </ModuleLayout>;
}
