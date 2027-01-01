import { useId, useRef, useState, type FormEvent, type ReactNode } from 'react';
import Button from '@/components/Button/Button';
import Modal from '@/components/Modal/Modal';
import { useContextUrl } from '@/hooks/useContextUrl';
import { announceEdit } from '@/utils/leaveGuard';
import { ApiError, apiRequest, type ApiErrors } from '@/utils/apiRequest';

export default function SelectCreateDialog<Result>({ title, action, onClose, onSave, children }: {
  title: string;
  action: string;
  onClose: () => void;
  onSave: (result: Result) => void;
  // `corrected` tira o aviso de um campo que não é digitado, como um seletor.
  children: (errors: ApiErrors, corrected: (name: string) => void) => ReactNode;
}) {
  const formId = useId();
  const resolve = useContextUrl();
  const pending = useRef(false);
  const [processing, setProcessing] = useState(false);
  const [errors, setErrors] = useState<ApiErrors>({});

  const corrected = (name: string) => setErrors((current) => {
    if (!(name in current)) return current;
    const { [name]: _, ...rest } = current;
    return rest;
  });

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    event.stopPropagation();
    const form = event.currentTarget;
    const dialog = form.parentElement;
    if (pending.current) return;
    pending.current = true;
    setProcessing(true);
    setErrors({});

    try {
      const body = new FormData(form);
      const saved = await apiRequest<Result>(resolve(action), { method: 'POST', body });
      onSave(saved);
      // A opção nova já fica escolhida na ficha de trás.
      announceEdit(dialog);
    } catch (error) {
      setErrors(error instanceof ApiError && Object.keys(error.errors).length > 0
        ? error.errors : { _form: 'Não foi possível concluir o cadastro.' });
    } finally {
      pending.current = false;
      setProcessing(false);
    }
  }

  return <Modal open bootstrap manageFocus form title={title} onClose={onClose}
    closeOnBackdrop={!processing} footer={(close) => <>
      <Button tone="white" disabled={processing} onClick={() => void close()}>Cancelar</Button>
      <Button tone="success" disabled={processing} type="submit" form={formId}>Salvar</Button>
    </>}>
    <form id={formId} className="business-form" noValidate onSubmit={(event) => void submit(event)}
      onInput={(event) => corrected((event.target as HTMLInputElement).name)}>
      {children(errors, corrected)}
      {errors._form && <p role="alert" className="formField__error">{errors._form}</p>}
    </form>
  </Modal>;
}
