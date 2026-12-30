import { useContext, useRef, useState } from 'react';
import BusinessForm, { BusinessFormActions, BusinessFormSection } from '@/components/BusinessForm/BusinessForm';
import { Field, MoneyField, Select } from '@/components/BusinessForm/BusinessFormFields';
import Button from '@/components/Button/Button';
import CardBox from '@/components/CardBox/CardBox';
import ChoiceControl from '@/components/ChoiceControl/ChoiceControl';
import { RecordFormContext } from '@/components/PageTabs/RecordTabsContext';
import { RecordTabTitle } from '@/components/PageTabs/RecordTabs';
import ItemFinancialFields from './ItemFinancialFields';
import ItemUnitDialog from './ItemUnitDialog';
import type { EditorData, Reference, UnitOption } from './ItemCatalog.types';

export default function ItemEditor({
  item, units, references, read_only: readOnly = false, can_activate: canActivate, can_deactivate: canDeactivate,
  can_create_unit: canCreateUnit = false,
  can_create_financial_reference: canCreateFinancialReference = false,
  onEdit,
}: EditorData & { onEdit?: () => void }) {
  const record = useContext(RecordFormContext);
  const [inactive, setInactive] = useState(item?.active === false);
  const title = readOnly ? 'Visualizar item' : item ? 'Editar item' : 'Cadastrar item';
  const [unit, setUnit] = useState(item?.unit ?? units.find((option) => option.value === 'UN')?.value ?? units[0]?.value ?? '');
  const [addedReferences, setAddedReferences] = useState<Reference[]>([]);
  const [addedUnits, setAddedUnits] = useState<UnitOption[]>([]);
  const [creatingUnit, setCreatingUnit] = useState(false);
  const unitTrigger = useRef<HTMLElement>(null);
  const unitOptions = [...units, ...addedUnits];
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
      <BusinessForm className="items-editor" action={action} method={item ? 'patch' : 'post'} data-tour="items-editor">
        {({ errors, processing }) => <>
          <BusinessFormSection title="Dados gerais">
            <Field label="Descrição" name="description" defaultValue={item?.description} readOnly={readOnly}
              required maxLength={180} error={errors.description} />
            {readOnly
              ? <Field label="Unidade de medida" value={unitOptions.find((option) => option.value === unit)?.label ?? unit} readOnly />
              : <Select label="Unidade de medida" name="unit" value={unit} onChange={setUnit} required error={errors.unit}
                options={[{ value: '', label: unitOptions.length ? 'Selecione' : 'Nenhuma unidade cadastrada' }, ...unitOptions]}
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
          </BusinessFormSection>

          <ItemFinancialFields kind="revenue" checked={Boolean(item?.revenue)} plan={item?.revenue_plan_id}
            allocation={item?.revenue_allocation} references={financialOptions} onReferenceCreated={canCreateFinancialReference ? addReference : undefined}
            readOnly={readOnly} errors={errors} />
          <ItemFinancialFields kind="expense" checked={Boolean(item?.expense)} plan={item?.expense_plan_id}
            allocation={item?.expense_allocation} references={financialOptions} onReferenceCreated={canCreateFinancialReference ? addReference : undefined}
            readOnly={readOnly} errors={errors} />
          {errors.financial && <p role="alert" className="formField__error">{errors.financial}</p>}

          {readOnly
            ? <footer className="business-form__actions">
              <Button tone="white" onClick={record?.cancel}>Voltar</Button>
              {onEdit && <span data-tour="items-edit-from-preview">
                <Button tone="primary" leftIconClass="fa fa-pencil" onClick={onEdit}>Editar</Button>
              </span>}
            </footer>
            : <BusinessFormActions processing={processing} submitDisabled={unitOptions.length === 0} />}
        </>}
      </BusinessForm>
      {creatingUnit && <ItemUnitDialog onClose={closeUnitDialog} onSave={addUnit} />}
    </CardBox>
  </section>;
}
