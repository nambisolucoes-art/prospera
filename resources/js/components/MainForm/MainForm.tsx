import { useApiPage } from '@/hooks/useApiPage';
import Form from '@/components/JsonForm/JsonForm';
import Link from '@/components/AppLink/AppLink';
import { useContext, type ComponentProps, type ReactNode } from 'react';
import Button, { type ButtonTone } from '@/components/Button/Button';
import { navigateAfterWave } from '@/utils/initWaves';
import { RecordFormContext } from '@/components/PageTabs/RecordTabsContext';
import { useFormChanges } from '@/components/UnsavedChanges/useFormChanges';
import './MainForm.css';

export default function MainForm({
  className,
  options,
  keepRecordOpen = false,
  ...props
}: ComponentProps<typeof Form> & { keepRecordOpen?: boolean }) {
  const record = useContext(RecordFormContext);
  const changes = useFormChanges();

  const afterSave = keepRecordOpen ? record?.refresh ?? record?.saved : record?.saved;

  return (
    <Form
      data-tour="business-form"
      data-guarded
      {...changes.watch}
      {...props}
      options={{
        ...options,
        // Gravado: daqui em diante sair não pergunta mais.
        beforeNavigate: async () => {
          changes.saved();
          await options?.beforeNavigate?.();
        },
        ...(afterSave ? { afterSave: options?.afterSave ?? afterSave } : {}),
      }}
      noValidate
      className={className ? `business-form ${className}` : 'business-form'}
    />
  );
}

export function MainFormSection({
  title,
  note,
  children,
  as = 'fieldset',
  tourTarget,
}: {
  title: ReactNode;
  note?: ReactNode;
  children: ReactNode;
  as?: 'fieldset' | 'section';
  tourTarget?: string;
}) {
  const Section = as;
  const Heading = as === 'section' ? 'h2' : 'legend';
  return (
    <Section className="business-form__section" data-tour={tourTarget}>
      <Heading className="business-form__section-heading">{title}</Heading>
      {note && <p className="business-form__section-note">{note}</p>}
      <div className="business-form__section-body">{children}</div>
    </Section>
  );
}

export function MainFormRow({ children }: { children: ReactNode }) {
  return <div className="business-form__row">{children}</div>;
}

// Rodapé de fichas em página ou aba. Use as ações inline em modais e blocos internos.
export function MainFormFooter({ children, tourTarget = 'form-actions' }: { children: ReactNode; tourTarget?: string }) {
  return <footer className="business-form__actions" data-tour={tourTarget}>{children}</footer>;
}

export function MainFormActions({
  submit = 'Salvar',
  processing,
  submitDisabled = false,
  submitLoading = false,
  cancelHref,
  onCancel,
  tone = 'success',
  inline = false,
  tourTarget,
  children,
}: {
  submit?: string;
  processing: boolean;
  submitDisabled?: boolean;
  submitLoading?: boolean;
  cancelHref?: string;
  onCancel?: () => void;
  tone?: ButtonTone;
  inline?: boolean;
  tourTarget?: string;
  children?: ReactNode;
}) {
  const { navigate } = useApiPage();
  const record = useContext(RecordFormContext);
  const actions = (
    <>
      {cancelHref && !record && (
        <Link
          href={cancelHref}
          className="button button--white waves-effect"
          onClick={(event) =>
            navigateAfterWave(event, () => void navigate(cancelHref))
          }
        >
          Cancelar
        </Link>
      )}
      {(record || (!cancelHref && onCancel)) && (
        <Button tone="white" disabled={processing} onClick={onCancel ?? record?.cancel}>
          Cancelar
        </Button>
      )}
      <Button type="submit" tone={tone} disabled={processing || submitDisabled} loading={submitLoading}>
        {submit}
      </Button>
      {children}
    </>
  );
  return inline
    ? <div data-tour={tourTarget ?? 'form-actions'} className="business-form__actions-inline business-form__control-start">{actions}</div>
    : <MainFormFooter tourTarget={tourTarget}>{actions}</MainFormFooter>;
}
