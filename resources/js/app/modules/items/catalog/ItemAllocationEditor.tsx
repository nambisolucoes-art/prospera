import { useId, useState, type FormEvent } from 'react';
import { Field, Select } from '@/components/MainForm/FormFields';
import Button from '@/components/Button/Button';
import Modal from '@/components/Modal/Modal';
import NotificationToast from '@/components/NotificationToast/NotificationToast';
import ItemFinancialReferenceDialog from '@/app/modules/items/classifications/ItemFinancialReferenceDialog';
import type { Rate, Reference } from './ItemCatalog.types';

export default function ItemAllocationEditor({
  initial,
  centers,
  otherPoints,
  onSave,
  onClose,
  onReferenceCreated,
}: {
  initial?: Rate;
  centers: Reference[];
  otherPoints: number;
  onReferenceCreated?: (reference: Reference) => void;
  onSave: (rate: Rate) => void;
  onClose: () => void;
}) {
  const formId = useId();
  const [center, setCenter] = useState(initial?.center_id ?? '');
  const [percent, setPercent] = useState(initial?.percent.replace('.', ',') ?? '');
  const [creatingCenter, setCreatingCenter] = useState(false);
  const [warning, setWarning] = useState(0);
  const [errors, setErrors] = useState<{ center?: string; percent?: string }>({});

  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    const value = percent.trim().replace(',', '.');
    const nextErrors = {
      center: centers.some(({ id }) => String(id) === center) ? undefined : 'Selecione um centro de custos.',
      percent: /^\d{1,3}(\.\d{1,2})?$/.test(value) && Number(value) > 0
        ? undefined : 'Informe um percentual maior que zero, com até duas casas decimais.',
    };
    setErrors(nextErrors);
    if (nextErrors.center || nextErrors.percent) return;

    if (otherPoints + Math.round(Number(value) * 100) > 10000) {
      setWarning((current) => current + 1);
      return;
    }

    onSave({ center_id: center, percent: value });
  }

  if (creatingCenter && onReferenceCreated) {
    return (
      <ItemFinancialReferenceDialog
        kind="center"
        onClose={() => setCreatingCenter(false)}
        onSave={(reference) => {
          onReferenceCreated(reference);
          setCenter(String(reference.id));
          setCreatingCenter(false);
        }}
      />
    );
  }

  return <Modal open bootstrap manageFocus title={initial ? 'Editar rateio' : 'Adicionar centro de custos'}
    onClose={onClose} footer={(close) => <>
      <Button tone="white" onClick={() => void close()}>Cancelar</Button>
      <Button tone="success" type="submit" form={formId}>Salvar</Button>
    </>}>
    {warning > 0 && <div className="items-allocation-warning">
      <NotificationToast key={warning} notification={{
        id: warning,
        title: 'Atenção',
        text: 'A soma dos percentuais dos centros de custos deve ser de até 100%.',
        tone: 'warning',
        position: 'top-right',
        autoHideDelay: 6000,
        clickToHide: false,
      }} onClose={() => setWarning(0)} />
    </div>}
    <form id={formId} className="business-form" noValidate onSubmit={save}>
      <Select label="Centro de custos" required searchable value={center} onChange={setCenter}
        menuAction={onReferenceCreated ? {
          label: 'Cadastrar centro de custos', onSelect: () => setCreatingCenter(true),
        } : undefined}
        error={errors.center} options={[{ value: '', label: 'Selecione' }, ...centers
          .map(({ id, name, code }) => ({ value: String(id), label: code + ' ' + name }))]} />
      <Field label="Percentual (%)" required inputMode="decimal" value={percent}
        error={errors.percent} onChange={(event) => setPercent(event.target.value)} />
    </form>
  </Modal>;
}
