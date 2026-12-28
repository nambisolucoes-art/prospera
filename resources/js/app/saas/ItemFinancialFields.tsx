import { BusinessFormSection } from '@/components/BusinessForm/BusinessForm';
import { Field, Select } from '@/components/BusinessForm/BusinessFormFields';
import CompactButton from '@/components/CompactButton/CompactButton';
import Table from '@/components/Table/Table';
import type { ApiErrors } from '@/utils/apiRequest';
import type { ContextKind, Rate, Reference } from './ItemCatalog.types';

const percentage = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 });
const sectionTitles = { revenue: 'Receita', expense: 'Despesa' };

export default function ItemFinancialFields({ kind, plan, rates, references, disabled, errors, onPlan, onRates }: {
  kind: ContextKind;
  plan: string;
  rates: Rate[];
  references: Reference[];
  disabled: boolean;
  errors: ApiErrors;
  onPlan: (value: string) => void;
  onRates: (rates: Rate[]) => void;
}) {
  const title = sectionTitles[kind];
  const name = kind + '_allocation';
  const centers = references.filter(({ kind }) => kind === 'center');
  const points = rates.reduce((total, row) => {
    const amount = Number(row.percent.replace(',', '.'));
    return total + (Number.isFinite(amount) ? Math.round(amount * 100) : 0);
  }, 0);
  const options = [{ value: '', label: 'Sem plano padrão' }, ...references
    .filter((reference) => reference.kind === 'plan')
    .map(({ id, name }) => ({ value: String(id), label: name }))];

  function changeRow(index: number, changes: Partial<Rate>) {
    onRates(rates.map((row, position) => position === index ? { ...row, ...changes } : row));
  }

  return (
    <BusinessFormSection title={title} tourTarget={'items-' + kind}>
      {disabled
        ? <Field label={'Plano de contas de ' + title.toLowerCase()} readOnly
          value={options.find((option) => option.value === plan)?.label ?? ''} />
        : <Select name={kind + '_plan_id'} label={'Plano de contas de ' + title.toLowerCase()}
        value={plan} options={options} onChange={onPlan} error={errors[kind + '_plan_id']} />}
      <div className="business-form__control-start items-allocation">
        {!disabled && <CompactButton icon="fa-plus" disabled={!centers.length || rates.length >= centers.length}
          onClick={() => onRates([...rates, { center_id: '', percent: '' }])}>Adicionar centro de custo</CompactButton>}
        {rates.length > 0 && <>
          <div className="items-allocation__table">
            <Table condensed aria-label={'Rateio de ' + title.toLowerCase()}>
              <thead><tr><th scope="col">Centro de custo</th><th scope="col">Percentual</th>{!disabled && <th scope="col">Ações</th>}</tr></thead>
              <tbody>{rates.map((row, index) => (
                <tr key={index}>
                  <td>{disabled ? centers.find(({ id }) => String(id) === row.center_id)?.name
                    : <Select name={name + '[' + index + '][center_id]'} label={'Centro de custo ' + (index + 1)}
                    layout="stacked" value={row.center_id} onChange={(value) => changeRow(index, { center_id: value })}
                    options={[{ value: '', label: 'Selecione' }, ...centers.map(({ id, name }) => ({
                      value: String(id), label: name, disabled: rates.some((other, position) =>
                        position !== index && other.center_id === String(id)),
                    }))]} error={errors[name + '.' + index + '.center_id']} />}</td>
                  <td><Field label={'Percentual ' + (index + 1)} inputMode="decimal" value={row.percent}
                    readOnly={disabled} onChange={(event) => changeRow(index, { percent: event.target.value })}
                    error={errors[name + '.' + index + '.percent']} />
                    <input type="hidden" name={name + '[' + index + '][percent]'} value={row.percent.replace(',', '.')} /></td>
                  {!disabled && <td><CompactButton icon="fa-times" aria-label={'Remover centro de custo ' + (index + 1)}
                    onClick={() => onRates(rates.filter((_, position) => position !== index))}>Remover</CompactButton></td>}
                </tr>
              ))}</tbody>
            </Table>
          </div>
          <p role="status">Total {percentage.format(points / 100)}%.
            {' '}{points > 10000 ? 'Excedente' : 'Restante'} {percentage.format(Math.abs(10000 - points) / 100)}%.</p>
        </>}
        {rates.length === 0 && <p>Sem rateio configurado.</p>}
        {errors[name] && <p role="alert" className="formField__error">{errors[name]}</p>}
      </div>
    </BusinessFormSection>
  );
}
