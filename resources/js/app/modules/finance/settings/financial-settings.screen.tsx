import { useId, useRef, useState } from 'react';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import FormTable from '@/components/FormTable/FormTable';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import Modal from '@/components/Modal/Modal';
import SelectControl from '@/components/SelectControl/SelectControl';
import ModuleLayout from '@/app/navigation/ModuleLayout';
import ItemAllocationTable from '@/app/modules/items/catalog/ItemAllocationTable';
import type { Rate, Reference } from '@/app/modules/items/catalog/ItemCatalog.types';
import { useApiPage } from '@/hooks/useApiPage';
import PeriodLock, { type PeriodLockRow } from './PeriodLock';
import './FinancialSettings.css';

type Parameter = {
  key: string; label: string; group: 'receivable' | 'payable' | 'charges'; classifications: string[];
  own_allocation: boolean; plan_id: number | null; allocation_mode: 'inherit' | 'own';
  allocation: { center_id: number; percent: string }[];
};
type Draft = { plan: string; own: boolean; rates: Rate[] };

const groups = [
  { key: 'receivable', title: 'Contas a receber' },
  { key: 'payable', title: 'Contas a pagar' },
  { key: 'charges', title: 'Outros valores da despesa' },
] as const;
const sameAs: Record<string, string> = {
  'financial-discount-granted': 'commercial-discount-granted',
  'financial-discount-obtained': 'commercial-discount-obtained',
};

function draftsFrom(parameters: Parameter[]): Record<string, Draft> {
  return Object.fromEntries(parameters.map((parameter) => [parameter.key, {
    plan: String(parameter.plan_id ?? ''),
    own: parameter.allocation_mode === 'own',
    rates: parameter.allocation.map(({ center_id, percent }) => ({ center_id: String(center_id), percent })),
  }]));
}

export default function FinancialSettings({
  parameters, references, locks, can_update: canUpdate, can_close: canClose, can_reopen: canReopen,
}: {
  parameters: Parameter[];
  references: Reference[];
  locks: PeriodLockRow[] | null;
  can_update: boolean;
  can_close: boolean;
  can_reopen: boolean;
}) {
  const id = useId();
  const { props } = useApiPage();
  const writable = canUpdate && props.auth.inspection_mode !== 'read-only';
  const [drafts, setDrafts] = useState(() => draftsFrom(parameters));
  const [editing, setEditing] = useState<{ key: string; rates: Rate[] }>();
  const trigger = useRef<HTMLElement | null>(null);
  const centers = references.filter(({ kind }) => kind === 'center');
  const changed = JSON.stringify(drafts) !== JSON.stringify(draftsFrom(parameters));
  const change = (key: string, next: Partial<Draft>) =>
    setDrafts((current) => ({ ...current, [key]: { ...current[key], ...next } }));
  const total = editing?.rates.reduce((sum, { percent }) => sum + Math.round(Number(percent) * 100), 0);

  function closeRates() {
    setEditing(undefined);
    requestAnimationFrame(() => trigger.current?.focus({ preventScroll: true }));
  }

  return <ModuleLayout tenant title="Financeiro" breadcrumb={[{ label: 'Configurações' }, { label: 'Financeiro' }]}>
    <CardBox>
      <MainForm action="@/configuracoes/financeiro" method="patch" options={{ preserveScroll: true }} data-tour="financial-settings">
        {({ errors, processing }) => <>
          <p className="financial-settings__note">
            Escolha onde classificar os valores que não vêm dos itens do lançamento. Um parâmetro vazio só é cobrado quando o valor for usado.
          </p>
          {groups.map((group) => <FormTable key={group.key} label={group.title} title={group.title} columnCount={3} striped
            header={<>
              <th scope="col" className="financial-settings__name">Valor</th>
              <th scope="col">Plano de contas</th>
              <th scope="col" className="financial-settings__centers">Centro de custos</th>
            </>}>
            {parameters.filter((parameter) => parameter.group === group.key).map((parameter) => {
              const draft = drafts[parameter.key];
              const field = `parameters.${parameter.key}`;
              const name = `parameters[${parameter.key}]`;
              const error = errors[field + '.plan_id'] ?? errors[field + '.allocation'];
              const source = sameAs[parameter.key] ? drafts[sameAs[parameter.key]] : undefined;
              return <tr key={parameter.key}>
                <th scope="row" id={id + parameter.key}>{parameter.label}</th>
                <td>
                  <SelectControl id={id + parameter.key + '-plan'} label={`Plano de contas de ${parameter.label}`} searchable
                    name={name + '[plan_id]'} value={draft.plan} onChange={(plan) => change(parameter.key, { plan })}
                    disabled={!writable || processing} invalid={Boolean(error)} options={[{ value: '', label: 'Não definido' },
                      ...references.filter((reference) => reference.kind === 'plan'
                        && parameter.classifications.includes(reference.result_classification ?? ''))
                        .map((reference) => ({ value: String(reference.id), label: `${reference.code} ${reference.name}` }))]} />
                  {writable && source?.plan && source.plan !== draft.plan && <button type="button" className="financial-settings__copy"
                    onClick={() => change(parameter.key, { plan: source.plan })}>Usar a mesma conta do desconto comercial</button>}
                  {error && <span role="alert" id={id + parameter.key + '-plan-error'} className="formField__error">{error}</span>}
                </td>
                <td>
                  <input type="hidden" name={name + '[allocation_mode]'} value={draft.own && draft.plan ? 'own' : 'inherit'} />
                  {draft.own && draft.plan && draft.rates.map((rate, index) => <span hidden key={rate.center_id}>
                    <input type="hidden" name={`${name}[allocation][${index}][center_id]`} value={rate.center_id} />
                    <input type="hidden" name={`${name}[allocation][${index}][percent]`} value={rate.percent} />
                  </span>)}
                  <span className="financial-settings__rates">
                    {!parameter.own_allocation ? 'Igual ao do item' : draft.own && draft.plan
                      ? `Próprio, em ${draft.rates.length} ${draft.rates.length === 1 ? 'centro' : 'centros'}` : 'Igual ao do lançamento'}
                    {writable && parameter.own_allocation && draft.plan && <Button tone="primary" iconOnly leftIconClass="fa fa-pencil"
                      aria-haspopup="dialog" title="Definir rateio" aria-label={`Definir rateio de ${parameter.label}`}
                      disabled={processing} onClick={(event) => {
                        trigger.current = event.currentTarget;
                        setEditing({ key: parameter.key, rates: draft.own ? draft.rates : [] });
                      }} />}
                  </span>
                </td>
              </tr>;
            })}
          </FormTable>)}
          {writable && <MainFormActions processing={processing} submitDisabled={!changed}
            onCancel={() => setDrafts(draftsFrom(parameters))} />}
        </>}
      </MainForm>
    </CardBox>
    {locks && <PeriodLock locks={locks} canClose={canClose && props.auth.inspection_mode !== 'read-only'}
      canReopen={canReopen && props.auth.inspection_mode !== 'read-only'} />}
    {editing && <Modal open bootstrap manageFocus title="Rateio por centro de custos" onClose={closeRates} footer={() => <>
      <Button tone="white" onClick={closeRates}>Cancelar</Button>
      <Button tone="success" disabled={total !== 0 && total !== 10000} onClick={() => {
        change(editing.key, { own: editing.rates.length > 0, rates: editing.rates });
        closeRates();
      }}>Salvar</Button>
    </>}>
      <p>Sem linhas, o valor segue o rateio do lançamento.</p>
      <ItemAllocationTable rates={editing.rates} centers={centers} linked={[]} disabled={false} loading={false} required={false}
        readOnly={false} label="Rateio" name="allocation" errors={{}} onChange={(rates) => setEditing({ ...editing, rates })} />
    </Modal>}
  </ModuleLayout>;
}
