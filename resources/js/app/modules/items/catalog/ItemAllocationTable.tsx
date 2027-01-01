import { useState } from 'react';
import EditableTable from '@/components/FormTable/EditableTable';
import { allocateCents, formatCents } from '@/utils/money';
import type { ApiErrors } from '@/utils/apiRequest';
import ItemAllocationEditor from './ItemAllocationEditor';
import type { LinkedReference, Rate, Reference } from './ItemCatalog.types';
import './ItemCatalog.css';

const percentage = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 });
type Dialog = { rate?: Rate };

export default function ItemAllocationTable({
  rates,
  centers,
  linked,
  disabled,
  loading,
  required,
  readOnly,
  label,
  name,
  errors,
  error,
  amount,
  onChange,
  onReferenceCreated,
}: {
  rates: Rate[];
  centers: Reference[];
  linked: LinkedReference[];
  disabled: boolean;
  loading: boolean;
  required: boolean;
  readOnly: boolean;
  label: string;
  name: string;
  errors: ApiErrors;
  error?: string;
  // Valor em centavos a distribuir: acrescenta a coluna em reais.
  amount?: number;
  onChange: (rates: Rate[]) => void;
  onReferenceCreated?: (reference: Reference) => void;
}) {
  const [dialog, setDialog] = useState<Dialog>();
  const initial = dialog?.rate;
  const points = rates.reduce((total, row) => total + Math.round(Number(row.percent) * 100), 0);
  const shares = points === 10000 && amount !== undefined
    ? allocateCents(amount, rates.map(({ percent }) => Math.round(Number(percent) * 100))) : [];
  const names = new Map([...linked, ...centers].map(({ id, code, name, active }) => [
    String(id), code + ' ' + name + (active ? '' : ' (inativo)'),
  ]));
  const nameOf = (rate: Rate) => names.get(rate.center_id) ?? 'Centro de custos inacessível';
  const failure = (index: number, field: string) => errors[`${name}.${index}.${field}`]
    && <span role="alert" className="formField__error">{errors[`${name}.${index}.${field}`]}</span>;

  function save(rate: Rate) {
    onChange(initial ? rates.map((current) => current.center_id === initial.center_id ? rate : current) : [...rates, rate]);
    setDialog(undefined);
  }

  return <div className="items-allocation" data-tour={name} data-invalid={Boolean(error) || undefined}>
    <EditableTable label={required ? label + ', obrigatório' : label}
      title={<>{required && <span className="formField__required" aria-hidden="true">*</span>}Centros de custos</>}
      rows={rates} rowKey={({ center_id }) => center_id} rowName={nameOf} empty="Nenhum centro de custos informado."
      disabled={disabled} readOnly={readOnly} loading={loading} addLabel="Adicionar centro de custos" editLabel="Editar rateio"
      addDisabled={rates.length >= 100 || (!onReferenceCreated && !centers.some(({ id }) => !rates.some(({ center_id }) => center_id === String(id))))}
      onAdd={() => setDialog({})} onEdit={readOnly ? undefined : (rate) => setDialog({ rate })}
      onRemove={(keys) => onChange(rates.filter(({ center_id }) => !keys.includes(center_id)))}
      columns={[
        { label: 'Centro de custos', render: (rate, index) => <>{nameOf(rate)}{failure(index, 'center_id')}</> },
        { label: 'Percentual', className: 'items-allocation__percent', render: (rate, index) => <>{percentage.format(Number(rate.percent))}%{failure(index, 'percent')}</> },
        ...(amount === undefined ? [] : [{
          label: 'Valor', className: 'items-allocation__percent form-table__wide', render: (_: Rate, index: number) => shares[index] === undefined ? '' : formatCents(shares[index]),
        }]),
      ]}
      totals={rates.length ? [
        { label: 'Porcentagem', value: `${percentage.format(points / 100)}%` },
        ...(points < 10000 ? [{ label: 'Faltam', value: `${percentage.format((10000 - points) / 100)}%`, tone: 'danger' as const }] : []),
        ...(amount === undefined || points !== 10000 ? [] : [{ label: 'Total', value: formatCents(amount) }]),
      ] : []} />
    {error && <p role="alert" className="formField__error">{error}</p>}
    {dialog && <ItemAllocationEditor initial={initial} onClose={() => setDialog(undefined)} onSave={save}
      otherPoints={points - Math.round(Number(initial?.percent ?? 0) * 100)} onReferenceCreated={onReferenceCreated}
      centers={centers.filter(({ id }) => String(id) === initial?.center_id
        || !rates.some(({ center_id }) => center_id === String(id)))} />}
  </div>;
}
