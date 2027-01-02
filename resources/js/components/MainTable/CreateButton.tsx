import { useContext } from 'react';
import Button, { type ButtonTone } from '@/components/Button/Button';
import { RecordListContext } from '@/components/PageTabs/RecordTabsContext';

// Abre a aba Cadastro. Sem cadastro na tela, ou sem permissão, não aparece.
export default function CreateButton({ label = 'Cadastrar', iconClass = 'fa fa-plus', tone = 'primary' }: {
  label?: string; iconClass?: string; tone?: ButtonTone;
}) {
  const create = useContext(RecordListContext);
  if (!create) return null;

  return <div data-tour="business-create">
    <Button className="business-list__create" tone={tone} labelIconClass={iconClass} disabled={create.disabled}
      onClick={(event) => create.open(event.currentTarget)}>{label}</Button>
  </div>;
}
