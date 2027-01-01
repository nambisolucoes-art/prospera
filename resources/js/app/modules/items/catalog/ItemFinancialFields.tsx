import { useRef, useState } from 'react';
import ToggleSection from '@/components/ToggleSection/ToggleSection';
import { Select } from '@/components/MainForm/FormFields';
import ItemAllocationTable from './ItemAllocationTable';
import ItemFinancialReferenceDialog from '@/app/modules/items/classifications/ItemFinancialReferenceDialog';
import type { ApiErrors } from '@/utils/apiRequest';
import type { ContextKind, LinkedReference, Rate, Reference } from './ItemCatalog.types';

const sectionTitles = { revenue: 'Receita', expense: 'Despesa' };

// O lado de despesa também aceita contas de Custo.
function accepts(kind: ContextKind, classification: Reference['result_classification']) {
  return classification === kind || (kind === 'expense' && classification === 'cost');
}

export default function ItemFinancialFields({
  kind,
  checked,
  plan: initialPlan,
  allocation,
  references,
  linked = [],
  onReferenceCreated,
  optionsPending,
  optionsLoading,
  planRequired = false,
  costCenterRequired = false,
  readOnly,
  errors,
}: {
  kind: ContextKind;
  checked: boolean;
  plan?: number | null;
  allocation?: { center_id: number; percent: string }[];
  references: Reference[];
  linked?: LinkedReference[];
  onReferenceCreated?: (reference: Reference) => void;
  optionsPending: boolean;
  optionsLoading: boolean;
  planRequired?: boolean;
  costCenterRequired?: boolean;
  readOnly: boolean;
  errors: ApiErrors;
}) {
  const [enabled, setEnabled] = useState(checked);
  const [plan, setPlan] = useState(String(initialPlan ?? ''));
  const [creatingPlan, setCreatingPlan] = useState(false);
  const planTrigger = useRef<HTMLElement>(null);
  const [rates, setRates] = useState<Rate[]>(() => (allocation ?? []).map((row) => ({
    center_id: String(row.center_id),
    percent: row.percent,
  })));
  const disabled = readOnly || !enabled || optionsPending;
  const visibleRates = enabled ? rates : [];
  const title = sectionTitles[kind];
  const usage = 'Item de ' + title.toLowerCase();
  const name = kind + '_allocation';
  const planError = errors[kind + '_plan_id'];
  const allocationError = errors[name];
  const centers = references.filter(({ kind }) => kind === 'center');
  const eligiblePlans = references.filter((reference) => reference.kind === 'plan'
    && accepts(kind, reference.result_classification));
  const options = [{ value: '', label: enabled && planRequired ? 'Selecione' : 'Sem plano padrão' }, ...eligiblePlans
    .map(({ id, name, code }) => ({ value: String(id), label: code + ' ' + name }))];
  const previousPlan = plan && !eligiblePlans.some(({ id }) => String(id) === plan)
    ? linked.find(({ id }) => String(id) === plan) : undefined;
  const needsReplacement = previousPlan && (previousPlan.kind !== 'plan' || !previousPlan.analytical
    || previousPlan.nature !== 'result' || !accepts(kind, previousPlan.result_classification));
  const previousLabel = previousPlan ? previousPlan.code + ' ' + previousPlan.name : '';

  function openPlan() {
    planTrigger.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    setCreatingPlan(true);
  }

  function closePlan() {
    setCreatingPlan(false);
    requestAnimationFrame(() => planTrigger.current?.focus({ preventScroll: true }));
  }

  return (
    <ToggleSection label={usage} checked={enabled} disabled={readOnly} tourTarget={'items-' + kind} onChange={(active) => {
      setEnabled(active);
      if (!active) {
        setPlan('');
        setRates([]);
      }
    }}>
      <input type="hidden" name={kind} value={enabled ? '1' : '0'} />
      <fieldset className="items-financial__fields" disabled={disabled}>
        <Select name={kind + '_plan_id'} label="Plano de contas"
          value={enabled ? plan : ''} options={options} onChange={setPlan} searchable
          placeholder={previousLabel || 'Selecione'}
          required={enabled && planRequired && !readOnly}
          loading={enabled && optionsLoading}
          menuAction={onReferenceCreated ? { label: 'Cadastrar plano de contas', onSelect: openPlan } : undefined}
          error={enabled ? planError : undefined} />
        {enabled && previousPlan && <p className="business-form__control-start">
          {needsReplacement
            ? 'O vínculo atual precisa de revisão. Selecione uma conta compatível ou limpe o campo se for opcional.'
            : 'A conta inativa pode permanecer neste vínculo.'}
        </p>}
        {visibleRates.map((rate, index) => <div hidden key={rate.center_id}>
          <input type="hidden" name={name + '[' + index + '][center_id]'} value={rate.center_id} />
          <input type="hidden" name={name + '[' + index + '][percent]'} value={rate.percent} />
        </div>)}
      </fieldset>
      <fieldset className="items-financial__fields" disabled={!enabled}>
        <ItemAllocationTable
          key={String(enabled)}
          rates={visibleRates}
          centers={centers}
          linked={linked}
          label={'Rateio de ' + title.toLowerCase()}
          name={name}
          onReferenceCreated={onReferenceCreated}
          disabled={!enabled || optionsPending}
          loading={enabled && optionsLoading}
          required={enabled && costCenterRequired && !readOnly}
          readOnly={readOnly}
          errors={enabled ? errors : {}}
          error={enabled ? allocationError : undefined}
          onChange={setRates}
        />
      </fieldset>
      {creatingPlan && onReferenceCreated && <ItemFinancialReferenceDialog kind="plan" classification={kind} onClose={closePlan}
        onSave={(reference) => {
          onReferenceCreated(reference);
          setPlan(String(reference.id));
          closePlan();
        }} />}
    </ToggleSection>
  );
}
