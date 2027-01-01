import { useContext, useRef, useState } from 'react';
import MainForm, { MainFormActions, MainFormFooter, MainFormSection } from '@/components/MainForm/MainForm';
import { Field, MoneyField, Select } from '@/components/MainForm/FormFields';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import { RecordFormContext } from '@/components/PageTabs/RecordTabsContext';
import { RecordTabTitle } from '@/components/PageTabs/RecordTabs';
import ItemFinancialFields from './ItemFinancialFields';
import ItemUnitDialog from '@/app/modules/items/units/ItemUnitDialog';
import type { EditorData, Reference, UnitOption } from './ItemCatalog.types';

export default function ItemEditor({
  item, units, references, read_only: readOnly = false, can_activate: canActivate, can_deactivate: canDeactivate,
  can_create_unit: canCreateUnit = false,
  can_create_financial_reference: canCreateFinancialReference = false,
  accounting_requirements: accountingRequirements,
  optionsState,
}: EditorData & { optionsState?: 'loading' | 'unavailable' }) {
  const record = useContext(RecordFormContext);
  const [inactive, setInactive] = useState(item?.active === false);
  const title = readOnly ? 'Visualizar item' : item ? 'Editar item' : 'Cadastrar item';
  const [selectedUnit, setUnit] = useState<string>();
  const unit = selectedUnit ?? item?.unit ?? '';
  const [addedReferences, setAddedReferences] = useState<Reference[]>([]);
  const [addedUnits, setAddedUnits] = useState<UnitOption[]>([]);
  const [creatingUnit, setCreatingUnit] = useState(false);
  const unitTrigger = useRef<HTMLElement>(null);
  const unitOptions = [...units, ...addedUnits];
  const optionsLoading = optionsState === 'loading';
  const unitPlaceholder = optionsState === 'unavailable' ? 'Opções indisponíveis' : 'Selecione';
  const financialOptions = [...references, ...addedReferences];

  function addReference(reference: Reference) {
    setAddedReferences((current) => [...current, reference]);
  }

  const action = item ? '@/itens/' + item.id : '@/itens';

  function openUnitDialog() {
    unitTrigger.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    setCreatingUnit(true);
  }

  function closeUnitDialog() {
    setCreatingUnit(false);
    requestAnimationFrame(() => unitTrigger.current?.focus({ preventScroll: true }));
  }

  function addUnit(option: UnitOption) {
    setAddedUnits((current) => [...current, option]);
    setUnit(option.value);
    closeUnitDialog();
  }

  return <section className="record-tabs__editor">
    <RecordTabTitle>{title}</RecordTabTitle>
    <CardBox>
      <MainForm className="items-editor" action={action} method={item ? 'patch' : 'post'} data-tour="items-editor">
        {({ errors, processing }) => <>
          <MainFormSection title="Dados gerais">
            <Field label="Descrição" name="description" defaultValue={item?.description} readOnly={readOnly}
              required maxLength={180} error={errors.description} />
            {readOnly
              ? <Field label="Unidade de medida" value={unitOptions.find((option) => option.value === unit)?.label ?? unit} readOnly />
              : <Select label="Unidade de medida" name="unit" value={unit} onChange={setUnit} required error={errors.unit}
                disabled={optionsState === 'unavailable'}
                loadingMenu={optionsLoading}
                options={[{ value: '', label: unitPlaceholder }, ...unitOptions]}
                menuAction={canCreateUnit ? { label: 'Cadastrar unidade de medida', onSelect: openUnitDialog } : undefined} />}
            <Field label="Código interno" name="code" defaultValue={item?.code ?? ''} readOnly={readOnly}
              maxLength={60} error={errors.code} />
            <MoneyField label="Preço de venda" name="sale_price" defaultValue={item?.sale_price ?? '0.00'}
              readOnly={readOnly} error={errors.sale_price} />
            <MoneyField label="Custo de referência" name="reference_cost"
              defaultValue={item?.reference_cost ?? '0.00'} readOnly={readOnly} error={errors.reference_cost} />
            <div className="business-form__control-start items-status" data-tour="items-inactive">
              <input name="active" type="hidden" value={inactive ? '0' : '1'} />
              <ChoiceControl type="checkbox" tone="primary" id="item-inactive" label="Inativo" checked={inactive}
                disabled={readOnly || (item?.active === false ? !canActivate : !canDeactivate)} onChange={setInactive} />
            </div>
          </MainFormSection>

          <ItemFinancialFields kind="revenue" checked={Boolean(item?.revenue)} plan={item?.revenue_plan_id}
            planRequired={accountingRequirements?.plan_required} costCenterRequired={accountingRequirements?.cost_center_required}
            allocation={item?.revenue_allocation} linked={item?.linked_references} references={financialOptions} onReferenceCreated={canCreateFinancialReference ? addReference : undefined}
            optionsPending={Boolean(optionsState)} optionsLoading={optionsLoading}
            readOnly={readOnly} errors={errors} />
          <ItemFinancialFields kind="expense" checked={Boolean(item?.expense)} plan={item?.expense_plan_id}
            planRequired={accountingRequirements?.plan_required} costCenterRequired={accountingRequirements?.cost_center_required}
            allocation={item?.expense_allocation} linked={item?.linked_references} references={financialOptions} onReferenceCreated={canCreateFinancialReference ? addReference : undefined}
            optionsPending={Boolean(optionsState)} optionsLoading={optionsLoading}
            readOnly={readOnly} errors={errors} />

          {readOnly
            ? <MainFormFooter>
              <Button tone="white" onClick={record?.cancel}>Voltar</Button>
            </MainFormFooter>
            : <MainFormActions processing={processing} submitDisabled={unitOptions.length === 0}
              submitLoading={optionsLoading || processing} />}
          {/* Dentro da ficha, para a unidade nova contar como alteração dela. */}
          {creatingUnit && <ItemUnitDialog onClose={closeUnitDialog} onSave={addUnit} />}
        </>}
      </MainForm>
    </CardBox>
  </section>;
}
