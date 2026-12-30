import { useRef, useState, type ComponentType, type ReactNode } from 'react';
import RemoteRecordForm from './RemoteRecordForm';

export function useRecordDetails() {
  const [selection, setSelection] = useState<{ render: (close: () => void) => ReactNode }>();
  const trigger = useRef<HTMLElement>(null);
  const position = useRef(0);

  function close(restorePosition = true) {
    setSelection(undefined);
    if (!restorePosition) return;
    requestAnimationFrame(() => {
      window.scrollTo(0, position.current);
      if (trigger.current?.isConnected) trigger.current.focus({ preventScroll: true });
    });
  }

  function open(control: HTMLElement, render: (close: () => void) => ReactNode) {
    trigger.current = control;
    position.current = window.scrollY;
    setSelection({ render });
  }

  function remote<Props extends object>(
    control: HTMLElement,
    Form: ComponentType<Props>,
    href: string,
    { preserveOrigin = false } = {},
  ) {
    const render = (cancel: () => void) => <RemoteRecordForm key={href} href={href} form={Form} onCancel={cancel} />;
    if (preserveOrigin) {
      setSelection({ render });
      window.scrollTo({ top: 0, behavior: 'instant' });
    } else {
      open(control, render);
    }
  }

  return { details: selection?.render(close), close, open, remote };
}
