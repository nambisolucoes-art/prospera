import FormField from '@/components/FormField/FormField';
import FormPage from '@/reference/components/FormPage/FormPage';
import FormSection, { FormDemoDescription } from '@/reference/components/FormSection/FormSection';
import MaskedInput from '@/reference/components/MaskedInput/MaskedInput';
import NumericInput from '@/reference/components/NumericInput/NumericInput';
import { maskColumns, numericColumns } from './FormMasks.data';
import './FormMasks.css';

export default function FormMasks(): JSX.Element {
  return <FormPage title="Máscaras de formulário">
    <FormSection title="Máscaras de entrada" description={<FormDemoDescription />}>
      <div className="formMasks__columns">{maskColumns.map((column, index) => <div key={index} className="formMasks__column"><form className="formMasks__examples" onSubmit={(event) => event.preventDefault()}>
        {column.map((field) => <FormField key={field.id} {...field}><MaskedInput id={field.id} name={field.id} mask={field.mask} aria-describedby={`${field.id}-hint`} /></FormField>)}
      </form></div>)}</div>
    </FormSection>
    <FormSection title="Formatação numérica automática" description={<FormDemoDescription />}>
      <div className="formMasks__columns">{numericColumns.map((column, index) => <div key={index} className="formMasks__column"><form className="formMasks__examples" onSubmit={(event) => event.preventDefault()}>
        {column.map((field) => <FormField key={field.id} {...field}><NumericInput id={field.id} name={field.id} format={field.format} aria-describedby={`${field.id}-hint`} /></FormField>)}
      </form></div>)}</div>
    </FormSection>
  </FormPage>;
}
