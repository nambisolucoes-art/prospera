import { useId, useRef, useState, type FormEvent, type ReactNode } from 'react';
import Button from '@/components/Button/Button';
import Modal, { quietFocus, type ModalSize } from './Modal';

// Janela de uma linha de tabela dentro de uma ficha. `onSave` confere, guarda e diz se pode fechar.
export default function RowDialog({ title, size, again = false, saveLabel = 'Salvar e fechar', disabled, onSave, onClose, children }: {
  title: string; size?: ModalSize;
  // Oferece guardar e já começar outra. Quem usa troca a `key` do conteúdo.
  again?: boolean;
  saveLabel?: string; disabled?: boolean;
  onSave: (again: boolean) => boolean; onClose: () => void; children: ReactNode;
}) {
  const id = useId();
  const form = useRef<HTMLFormElement>(null);
  const [saved, setSaved] = useState(0);

  function save(next: boolean) {
    if (!onSave(next)) {
      requestAnimationFrame(() => quietFocus(form.current?.querySelector<HTMLElement>('[aria-invalid="true"]')
        ?? (document.activeElement === document.body ? document.querySelector<HTMLElement>(`[form="${id}"]`) : null) ?? undefined));
      return false;
    }
    if (next) {
      setSaved(saved + 1);
      requestAnimationFrame(() => quietFocus(form.current?.querySelector<HTMLElement>('input:not([type="hidden"]):enabled, .selectControl__trigger:enabled') ?? undefined));
    }
    return true;
  }

  return <Modal open bootstrap manageFocus form size={size} title={title} onClose={onClose} footer={(close) => <>
    {saved > 0 && <span role="status" className="modalLayer__status">{saved} {saved === 1 ? 'adicionado' : 'adicionados'}</span>}
    <Button tone="white" onClick={() => void close()}>{saved ? 'Fechar' : 'Cancelar'}</Button>
    {again && <Button tone="primary" disabled={disabled} onClick={() => save(true)}>Salvar e adicionar</Button>}
    <Button tone="success" type="submit" form={id} disabled={disabled}>{saveLabel}</Button>
  </>}>{(close) => <form ref={form} id={id} className="business-form" noValidate onSubmit={(event: FormEvent) => {
    event.preventDefault();
    event.stopPropagation();
    if (!disabled && save(false)) void close();
  }}>{children}</form>}</Modal>;
}
