import { useEffect, useRef, useState } from 'react';
import Button from '@/components/Button/Button';
import Modal, { quietFocus } from '@/components/Modal/Modal';
import { useApiPage } from '@/hooks/useApiPage';
import { askToLeave, discardUnsavedChanges, hasUnsavedChanges, onLeaveRequest } from '@/utils/leaveGuard';

// Única pergunta de alterações não salvas. Fica na raiz e atende links, menu, abas, Voltar e fechamento da página.
export default function UnsavedChanges() {
  const { navigate } = useApiPage();
  const [leaving, setLeaving] = useState<{ proceed: () => void }>();
  // Último campo usado: quem continua editando volta a ele, e não ao menu em que clicou.
  const field = useRef<HTMLElement>(undefined);

  useEffect(() => {
    const release = onLeaveRequest((proceed) => setLeaving({ proceed }));
    const unload = (event: BeforeUnloadEvent) => { if (hasUnsavedChanges()) event.preventDefault(); };
    // Links comuns recarregariam a página. Os da aplicação já foram tratados e passam por `navigate`.
    const follow = (event: MouseEvent) => {
      const link = (event.target as Element | null)?.closest?.('a[href]');
      if (event.defaultPrevented || event.button !== 0 || !(link instanceof HTMLAnchorElement) || link.target || link.hasAttribute('download')
        || link.getAttribute('href')?.startsWith('#') || link.origin !== window.location.origin || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      if (askToLeave(() => void navigate(link.href))) event.preventDefault();
    };
    const remember = (event: FocusEvent) => {
      const target = event.target;
      if (target instanceof HTMLElement && target.closest('form') && target.matches('input:not([type="search"]), textarea, .selectControl__trigger, [contenteditable="true"]')) field.current = target;
    };
    window.addEventListener('beforeunload', unload);
    window.addEventListener('click', follow);
    window.addEventListener('focusin', remember);
    return () => {
      release();
      window.removeEventListener('beforeunload', unload);
      window.removeEventListener('click', follow);
      window.removeEventListener('focusin', remember);
    };
  }, [navigate]);

  if (!leaving) return null;
  const close = () => setLeaving(undefined);
  const stay = () => {
    close();
    if (!field.current?.isConnected) return;
    quietFocus(field.current);
    field.current.scrollIntoView({ block: 'nearest' });
  };

  return <Modal open bootstrap manageFocus size="small" title="Alterações não salvas" onClose={stay} footer={(dismiss) => <>
    <Button tone="white" onClick={() => void dismiss()}>Continuar editando</Button>
    <Button tone="danger" onClick={() => {
      close();
      discardUnsavedChanges();
      leaving.proceed();
    }}>Descartar</Button>
  </>}>
    <p>O que você digitou ainda não foi salvo.</p>
  </Modal>;
}
