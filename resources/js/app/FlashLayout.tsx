import { useApiPage as usePage } from '@/hooks/useApiPage';
import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import type { NotificationToastItem, NotificationToastTone } from '@/components/NotificationToast/NotificationToast';
import NotificationToastLayer from '@/components/NotificationToast/NotificationToastLayer';
import { takeWaitingWarning } from '@/utils/toast';

const titles = {
  success: 'Sucesso',
  error: 'Não foi possível concluir',
  warning: 'Atenção',
  info: 'Informação',
} satisfies Partial<Record<NotificationToastTone, string>>;

export default function FlashLayout({ children }: { children: ReactNode }) {
  const toast = usePage().props.toast;
  const [notifications, setNotifications] = useState<NotificationToastItem[]>([]);
  const displayed = useRef<unknown>(undefined);
  const sequence = useRef(0);

  const show = useCallback((toast: unknown) => {
    if (!toast || toast === displayed.current || typeof toast !== 'object') return;
    if (!('type' in toast) || typeof toast.type !== 'string' || !Object.prototype.hasOwnProperty.call(titles, toast.type)) return;
    if (!('message' in toast) || typeof toast.message !== 'string' || !toast.message.trim()) return;

    displayed.current = toast;
    const tone = toast.type as keyof typeof titles;
    const notification: NotificationToastItem = {
      id: ++sequence.current,
      title: titles[tone],
      text: toast.message,
      tone,
      position: 'top-right',
      autoHideDelay: 5000,
      clickToHide: false,
    };
    // Uma confirmação nova toma o lugar da anterior, e o mesmo aviso não se repete, para não cobrir a tela.
    setNotifications((items) => [...items.filter((item) => item.tone !== 'success' && item.text !== notification.text), notification]);
  }, []);

  useEffect(() => show(toast), [show, toast]);

  useEffect(() => {
    const receive = (event: Event) => {
      event.preventDefault();
      show((event as CustomEvent<unknown>).detail);
    };
    show(takeWaitingWarning());
    window.addEventListener('prospera:toast', receive);
    return () => window.removeEventListener('prospera:toast', receive);
  }, [show]);

  const close = useCallback((id: number) => {
    setNotifications((items) => items.filter((item) => item.id !== id));
  }, []);

  return (
    <>
      {children}
      <NotificationToastLayer notifications={notifications} onClose={close} />
    </>
  );
}
