import Form from '@/components/JsonForm/JsonForm';
import Head from '@/components/PageTitle/PageTitle';
import { useId, type ComponentProps, type ReactNode } from 'react';
import AuthCard from '@/components/AuthCard/AuthCard';
import StandaloneLayout from '@/components/StandaloneLayout/StandaloneLayout';
import MainForm, { MainFormActions } from '@/components/MainForm/MainForm';
import { Field as MainField } from '@/components/MainForm/FormFields';
import Button, { type ButtonTone } from '@/components/Button/Button';
import FormField from '@/components/FormField/FormField';
import TextInput from '@/components/TextInput/TextInput';
import './IdentityForm.css';

export type Field = {
  name: string;
  label: string;
  info?: string;
  type?: string;
  autoComplete?: string;
  value?: string;
  placeholder?: string;
  required?: boolean;
};

type FormProps = {
  action: string;
  method?: ComponentProps<typeof Form>['method'];
  fields?: Field[];
  submit?: string;
  submitTone?: ButtonTone;
  children?: ReactNode;
  afterSubmit?: ReactNode;
  compact?: boolean;
  standard?: boolean;
};

export function IdentityForm({ action, method = 'post', fields = [], submit, submitTone, children, afterSubmit, compact = false, standard = false }: FormProps) {
  const formId = useId();
  const submitLabel = submit ?? (method === 'delete' ? 'Excluir' : 'Salvar');
  const defaultTone = method === 'delete' ? 'danger' : standard ? 'success' : 'primary';
  const FormComponent = standard ? MainForm : Form;
  const formClass = [
    'prospera-account-form',
    compact && 'prospera-account-form--compact',
  ].filter(Boolean).join(' ');

  return (
    <FormComponent noValidate action={action} method={method} className={formClass} resetOnSuccess={fields.filter(({ type }) => type === 'password').map(({ name }) => name)}>
      {({ errors, processing, recentlySuccessful }) => (
        <>
          {fields.map(({ name, label, info, type = 'text', autoComplete, value, placeholder, required = true }) => standard ? (
            <MainField key={name} name={name} label={label} info={info} type={type} autoComplete={autoComplete}
              defaultValue={value} placeholder={placeholder} required={required} error={errors[name]} />
          ) : (
            <FormField key={name} id={`${formId}-${name}`} label={label} info={info} error={errors[name]} passiveLabel>
              <TextInput
                id={`${formId}-${name}`}
                name={name}
                type={type}
                autoComplete={autoComplete}
                defaultValue={value}
                placeholder={placeholder}
                invalid={Boolean(errors[name])}
                aria-describedby={errors[name] ? `${formId}-${name}-error` : undefined}
                aria-labelledby={`${formId}-${name}-label`}
                required={required}
              />
            </FormField>
          ))}
          {children}
          {Object.entries(errors).filter(([name]) => name !== '_form' && !fields.some((field) => field.name === name))
            .map(([name, message]) => <p key={name} className="prospera-form-error" role="alert">{message}</p>)}
          {recentlySuccessful && <p role="status">Alterações enviadas.</p>}
          {standard ? <MainFormActions submit={submitLabel} processing={processing} tone={submitTone ?? defaultTone} />
            : <div><Button type="submit" tone={submitTone ?? defaultTone} className="prospera-account-form__submit" disabled={processing}>{submitLabel}</Button></div>}
          {afterSubmit}
        </>
      )}
    </FormComponent>
  );
}

export function AuthScreen({ title, children, footer }: { title: string; children: ReactNode; footer?: ReactNode }) {
  return (
    <StandaloneLayout>
      <Head title={title} />
      <AuthCard title={title} brand={<img className="prospera-account-logo" src="/assets/brand/prospera.svg" alt="Prospera" width="2172" height="724" />}>{children}</AuthCard>
      {footer && <nav className="prospera-account-links" aria-label="Conta">{footer}</nav>}
    </StandaloneLayout>
  );
}
