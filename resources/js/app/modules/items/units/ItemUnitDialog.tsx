import SelectCreateDialog from '@/components/SelectControl/SelectCreateDialog';
import ItemUnitFields from './ItemUnitFields';
import type { UnitOption } from '@/app/modules/items/catalog/ItemCatalog.types';

export default function ItemUnitDialog({ onClose, onSave }: {
  onClose: () => void;
  onSave: (unit: UnitOption) => void;
}) {
  return <SelectCreateDialog<{ unit: UnitOption }> title="Cadastrar unidade de medida" action="@/unidades-de-medida"
    onClose={onClose} onSave={({ unit }) => onSave(unit)}>
    {(errors) => <ItemUnitFields errors={errors} />}
  </SelectCreateDialog>;
}
