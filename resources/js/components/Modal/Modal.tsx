import { createContext, useContext, useEffect, useLayoutEffect, useRef, useState, type MouseEvent, type ReactNode } from 'react';
import { createPortal, flushSync } from 'react-dom';
import { useFormChanges } from '@/components/UnsavedChanges/useFormChanges';
import { getCustomboxCloseDelay, getCustomboxPagePlaneName, isCustomboxPagePlaneEffect } from './Modal.runtime';
import './Modal.css';

type ModalClose = () => Promise<void>;
type ModalContent = ReactNode | ((close: ModalClose) => ReactNode);

const ModalCloseContext = createContext<ModalClose | null>(null);

export function useModalClose(): ModalClose | null {
  return useContext(ModalCloseContext);
}

export type ModalSize = 'default' | 'large' | 'small' | 'full' | 'custom';
export type ModalEffect =
  | 'fadein' | 'slide' | 'newspaper' | 'fall' | 'sidefall' | 'blur' | 'flip' | 'sign'
  | 'superscaled' | 'slit' | 'rotate' | 'letmein' | 'makeway' | 'slip' | 'corner'
  | 'slidetogether' | 'scale' | 'door' | 'push' | 'contentscale' | 'swell' | 'rotatedown' | 'flash';

interface ModalProps {
  open: boolean;
  title?: ReactNode;
  children: ModalContent;
  footer?: ModalContent;
  size?: ModalSize;
  customWidth?: string;
  effect?: ModalEffect;
  onClose: () => void;
  className?: string;
  layerClassName?: string;
  contentClassName?: string;
  bodyClassName?: string;
  bootstrap?: boolean;
  closeOnBackdrop?: boolean;
  manageFocus?: boolean;
  // Janela de preenchimento: começa no primeiro campo vazio, e clicar fora ou Esc não descartam o digitado.
  form?: boolean;
}

function accessibleName(element: HTMLElement): string {
  return element.getAttribute('aria-label') ?? element.textContent?.trim() ?? '';
}

// O próprio controle, os da mesma linha, os seguintes e, por fim, os anteriores da mesma seção.
function namesAround(target: HTMLElement): string[] {
  const within = (area: Element | null) => Array.from(area?.querySelectorAll<HTMLElement>('button, a[href]') ?? []);
  const section = within(target.closest('section, .business-list'));
  const position = section.indexOf(target);
  return [target, ...within(target.closest('tr')), ...section.slice(position + 1), ...section.slice(0, Math.max(0, position)).reverse()]
    .map(accessibleName).filter((name, index, names) => name !== '' && names.indexOf(name) === index);
}

function findByName(names: string[]): HTMLElement | undefined {
  if (!names.length) return undefined;
  const controls = Array.from(document.querySelectorAll<HTMLElement>('main :is(button:not(:disabled), a[href])'));
  for (const name of names) {
    const found = controls.find((control) => accessibleName(control) === name && control.getClientRects().length > 0);
    if (found) return found;
  }
  return undefined;
}

// O calendário abre com o foco. Aqui o foco é nosso, e ele cobriria a janela ou a mensagem de erro.
export function quietFocus(element?: HTMLElement) {
  if (!element) return;
  element.dataset.quietFocus = '1';
  element.focus({ preventScroll: true });
  delete element.dataset.quietFocus;
}

export default function Modal({ open, title, children, footer, size = 'default', customWidth, effect, onClose, className, layerClassName, contentClassName, bodyClassName, bootstrap = false, closeOnBackdrop = true, manageFocus = false, form = false }: ModalProps): JSX.Element | null {
  const isCustombox = !bootstrap && effect !== undefined;
  const customboxPagePlaneName = getCustomboxPagePlaneName(effect);
  const closeDelay = isCustombox ? getCustomboxCloseDelay(effect) : 300;
  const [isMounted, setIsMounted] = useState<boolean>(open);
  const [isClosing, setIsClosing] = useState<boolean>(false);
  const [isBackdropVisible, setIsBackdropVisible] = useState(false);
  const [isDialogShown, setIsDialogShown] = useState(false);
  const [isDialogVisible, setIsDialogVisible] = useState(false);
  const timersRef = useRef<number[]>([]);
  const framesRef = useRef<number[]>([]);
  const closeTransition = useRef<{ promise: Promise<void>; resolve: () => void } | null>(null);
  const onCloseRef = useRef<() => void>(onClose);
  const backdropRef = useRef<HTMLDivElement | null>(null);
  const dialogRef = useRef<HTMLDivElement | null>(null);
  const dialogMouseDownRef = useRef<boolean>(false);
  const ignoreBackdropClickRef = useRef<boolean>(false);
  const editedRef = useRef(false);
  const returnFocusRef = useRef<HTMLElement | null>(null);
  // Voltar, menu e fechamento da página perguntam antes de perder o que foi digitado na janela.
  const { watch } = useFormChanges();

  useEffect(() => {
    if (!open || !manageFocus) return;
    returnFocusRef.current = document.activeElement as HTMLElement | null;
    editedRef.current = false;
    const nearby = returnFocusRef.current ? namesAround(returnFocusRef.current) : [];
    return () => {
      const target = returnFocusRef.current;
      if (!target) return;
      const start = performance.now();
      // Depois de gravar, a tela é refeita: espera pelo botão de mesmo nome e, se ele deixou de existir, vai ao mais próximo.
      requestAnimationFrame(function restore() {
        if (document.activeElement !== document.body) return;
        const waited = performance.now() - start;
        const again = target.isConnected ? target : findByName(nearby.slice(0, 1)) ?? (waited > 800 ? findByName(nearby.slice(1)) : undefined);
        if (again) again.focus({ preventScroll: true });
        // Aberta sozinha, sem nenhum controle em foco, não há a quem devolver.
        if (document.activeElement === document.body && target !== document.body && waited < 2500) requestAnimationFrame(restore);
        // Sem nenhum controle próximo, o teclado continua do começo do conteúdo, e não do menu.
        else if (document.activeElement === document.body) document.querySelector<HTMLElement>('main')?.focus({ preventScroll: true });
      });
    };
  }, [open, manageFocus]);

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!manageFocus || !isDialogVisible || !dialog) return;

    const elements = () => Array.from(dialog.querySelectorAll<HTMLElement>(
      'button:not(:disabled), a[href], input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex="0"]'
    )).filter((element) => element.getClientRects().length > 0);
    if (!document.querySelector('.guided-tour')) {
      const fields = form ? elements().filter((element) => element.closest('.modalLayer__body')
        && element.matches('input, textarea, .selectControl__trigger')) : [];
      const empty = fields.find((element) => element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement
        ? element.type !== 'checkbox' && !element.value : element.textContent?.startsWith('Selecione'));
      quietFocus(fields.find((element) => element.closest('[data-initial-focus]')) ?? empty ?? fields[0]
        ?? (form ? elements().find((element) => element.closest('.modalLayer__body')) : undefined) ?? elements().find((element) => element.closest('[data-initial-focus]')) ?? elements()[0]);
    }

    // Ao enviar, o botão é desabilitado e o foco cai na página. Com a resposta, ele volta ao campo recusado ou ao botão.
    // Se foi só um controle que saiu da tela, o foco fica na janela: no botão de envio, um Enter gravaria sem querer.
    let sent = false;
    const markSent = () => { sent = true; };
    dialog.addEventListener('submit', markSent);
    const restore = new MutationObserver(() => {
      const layers = document.querySelectorAll('.modalLayer');
      const submit = dialog.querySelector<HTMLElement>('button[type="submit"]');
      if (document.activeElement !== document.body || !submit || submit.matches(':disabled')
        || layers[layers.length - 1] !== dialog.parentElement) return;
      quietFocus(sent ? dialog.querySelector<HTMLElement>('[aria-invalid="true"]') ?? submit : dialog);
      sent = false;
    });
    restore.observe(dialog, { subtree: true, childList: true, attributes: true, attributeFilter: ['disabled'] });

    function trapTab(event: KeyboardEvent) {
      if (document.querySelector('.guided-tour') || event.key !== 'Tab') return;
      const items = elements();
      const first = items[0];
      const last = items[items.length - 1];
      if (!first) return;
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    }

    dialog.addEventListener('keydown', trapTab);
    return () => {
      restore.disconnect();
      dialog.removeEventListener('submit', markSent);
      dialog.removeEventListener('keydown', trapTab);
    };
  }, [isDialogVisible, manageFocus, form]);

  const clearTimers = (): void => {
    timersRef.current.forEach((timer) => window.clearTimeout(timer));
    timersRef.current = [];
    framesRef.current.forEach((frame) => window.cancelAnimationFrame(frame));
    framesRef.current = [];
  };

  const schedule = (callback: () => void, delay: number): void => {
    const timer = window.setTimeout(callback, delay);
    timersRef.current.push(timer);
  };

  const scheduleFrame = (callback: () => void): void => {
    const frame = window.requestAnimationFrame(callback);
    framesRef.current.push(frame);
  };

  function settleClose() {
    const transition = closeTransition.current;
    closeTransition.current = null;
    transition?.resolve();
  }

  function playClose(notify: boolean): Promise<void> {
    if (closeTransition.current) return closeTransition.current.promise;

    clearTimers();
    let resolve!: () => void;
    const promise = new Promise<void>((complete) => { resolve = complete; });
    closeTransition.current = { promise, resolve };

    setIsClosing(true);
    setIsDialogVisible(false);
    if (bootstrap) {
      schedule(() => {
        setIsDialogShown(false);
        setIsBackdropVisible(false);
      }, 150);
    }

    schedule(() => {
      setIsMounted(false);
      setIsClosing(false);
      try {
        if (notify) onCloseRef.current();
      } finally {
        settleClose();
      }
    }, closeDelay);

    return promise;
  }

  useEffect(() => {
    onCloseRef.current = onClose;
  }, [onClose]);

  useEffect(() => {
    if (open) {
      clearTimers();
      settleClose();
      setIsMounted(true);
      setIsClosing(false);
      setIsBackdropVisible(false);
      setIsDialogShown(!bootstrap);
      setIsDialogVisible(false);

      if (bootstrap) {
        scheduleFrame(() => {
          backdropRef.current?.offsetWidth;
          setIsBackdropVisible(true);
        });
        schedule(() => {
          flushSync(() => setIsDialogShown(true));
          dialogRef.current?.offsetWidth;
          setIsDialogVisible(true);
        }, 150);
      } else if (effect === 'contentscale') {
        scheduleFrame(() => {
          const appPage = document.querySelector<HTMLElement>('.app-page');
          backdropRef.current?.offsetWidth;
          dialogRef.current?.offsetWidth;
          appPage?.offsetWidth;
          flushSync(() => {
            setIsBackdropVisible(true);
            setIsDialogShown(true);
            setIsDialogVisible(true);
          });
          appPage?.classList.add('app-page--customboxContentScaleOpen');
        });
      } else {
        schedule(() => {
          setIsBackdropVisible(true);
          setIsDialogShown(true);
          setIsDialogVisible(true);
        }, 0);
      }

      return undefined;
    }

    if (isMounted) void playClose(false);

    return undefined;
  }, [open, bootstrap, closeDelay, effect]);

  useEffect(() => {
    return () => {
      clearTimers();
      settleClose();
    };
  }, []);

  const requestClose = () => playClose(true);

  useEffect(() => {
    if (!isMounted || isClosing) return undefined;

    const handleKeyDown = (event: KeyboardEvent): void => {
      const layers = document.querySelectorAll('.modalLayer');
      const inner = layers.length > 1 && layers[layers.length - 1] !== dialogRef.current?.parentElement;
      if (event.key === 'Escape' && !inner && !document.querySelector('.guided-tour') && !(form && editedRef.current)) requestClose();
    };
    document.addEventListener('keydown', handleKeyDown);

    return () => {
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [isMounted, isClosing, form]);

  useLayoutEffect(() => {
    if (!isMounted || bootstrap || !effect || !isCustomboxPagePlaneEffect(effect) || customboxPagePlaneName === null) return undefined;

    const appPage = document.querySelector<HTMLElement>('.app-page');
    const sidebarInner = document.querySelector<HTMLElement>('.sidebarPrimary__inner');
    const root = document.getElementById('root');
    const appPageParent = appPage?.parentElement;
    if (!appPage || !root || !appPageParent) return undefined;

    const scrollingElement = document.scrollingElement ?? document.documentElement;
    const currentScroll = window.scrollY || scrollingElement.scrollTop || document.body.scrollTop || 0;
    const currentSidebarScroll = sidebarInner?.scrollTop ?? 0;
    const appHeight = Math.max(appPage.scrollHeight, document.documentElement.scrollHeight, window.innerHeight);
    const spacer = document.createElement('div');
    const appPageEffectClass = `app-page--custombox${customboxPagePlaneName}`;
    const appPageOpenClass = `${appPageEffectClass}Open`;
    const appPageClosingClass = `${appPageEffectClass}Closing`;
    const rootEffectClass = `root--custombox${customboxPagePlaneName}`;
    let openingFrame: number | undefined;
    let pageAnimation: Animation | undefined;

    spacer.className = `modalLayer__customboxPageSpacer modalLayer__${effect}Spacer`;
    spacer.style.height = `${appHeight}px`;
    spacer.setAttribute('aria-hidden', 'true');

    appPageParent.insertBefore(spacer, appPage);
    root.classList.add('root--customboxPagePlane', rootEffectClass);
    root.style.setProperty('--modal-custombox-page-scroll-y', `${currentScroll}px`);
    appPage.style.setProperty('--modal-custombox-page-scroll-y', `${currentScroll}px`);
    appPage.classList.add('app-page--customboxPagePlane');
    appPage.classList.add(appPageEffectClass);
    if (effect === 'push') {
      void appPage.offsetWidth;
      openingFrame = window.requestAnimationFrame(() => {
        pageAnimation = appPage.animate(
          [{ transform: 'translateX(0)' }, { transform: 'translateX(calc(100% - 15px))' }],
          { duration: 500, easing: 'ease', fill: 'forwards' },
        );
      });
    }
    if (effect === 'contentscale') document.body.classList.add('custombox-open-contentscale');

    return () => {
      if (openingFrame !== undefined) window.cancelAnimationFrame(openingFrame);
      pageAnimation?.cancel();
      appPage.classList.remove('app-page--customboxPagePlane', appPageEffectClass, appPageOpenClass, appPageClosingClass);
      appPage.style.removeProperty('--modal-custombox-page-scroll-y');
      root.classList.remove('root--customboxPagePlane', rootEffectClass);
      root.style.removeProperty('--modal-custombox-page-scroll-y');
      document.body.classList.remove('custombox-open-contentscale');
      spacer.remove();
      // Restore after the spacer and fixed page have left the layout. Restoring
      // in the same layout pass can make the browser clamp the scroll position.
      window.requestAnimationFrame(() => {
        window.scrollTo({ left: 0, top: currentScroll, behavior: 'auto' });
        scrollingElement.scrollTop = currentScroll;
        document.body.scrollTop = currentScroll;
        if (sidebarInner) sidebarInner.scrollTop = currentSidebarScroll;
        window.requestAnimationFrame(() => {
          window.scrollTo({ left: 0, top: currentScroll, behavior: 'auto' });
          scrollingElement.scrollTop = currentScroll;
          if (sidebarInner) sidebarInner.scrollTop = currentSidebarScroll;
        });
      });
    };
  }, [isMounted, bootstrap, effect, customboxPagePlaneName]);

  useLayoutEffect(() => {
    if (!isMounted || bootstrap || !effect || !isCustomboxPagePlaneEffect(effect) || customboxPagePlaneName === null || !isClosing) return undefined;

    const appPage = document.querySelector<HTMLElement>('.app-page');
    if (!appPage) return undefined;

    const appPageClosingClass = `app-page--custombox${customboxPagePlaneName}Closing`;
    if (effect === 'push') {
      const currentLeft = appPage.getBoundingClientRect().left;
      appPage.getAnimations().forEach((animation: Animation) => animation.cancel());
      appPage.animate(
        [{ transform: `translateX(${currentLeft}px)` }, { transform: 'translateX(0)' }],
        { duration: 500, easing: 'ease', fill: 'forwards' },
      );
    } else if (effect === 'contentscale') {
      const appPageOpenClass = `app-page--custombox${customboxPagePlaneName}Open`;
      appPage.classList.remove(appPageOpenClass);
    } else {
      appPage.classList.add(appPageClosingClass);
    }

    return () => {
      appPage.classList.remove(appPageClosingClass);
    };
  }, [isMounted, bootstrap, effect, customboxPagePlaneName, isClosing]);

  if (!isMounted) return null;

  const handleLayerMouseUp = (event: MouseEvent<HTMLDivElement>): void => {
    const isOutsideTarget = event.target === event.currentTarget || event.target === backdropRef.current;

    if (isOutsideTarget && dialogMouseDownRef.current) {
      ignoreBackdropClickRef.current = true;
    }
    dialogMouseDownRef.current = false;
  };

  const handleLayerClick = (event: MouseEvent<HTMLDivElement>): void => {
    const isOutsideTarget = event.target === event.currentTarget || event.target === backdropRef.current;

    if (!isOutsideTarget || !closeOnBackdrop || form) return;

    if (ignoreBackdropClickRef.current) {
      ignoreBackdropClickRef.current = false;
      return;
    }

    requestClose();
  };

  const modalElement = (
    <ModalCloseContext.Provider value={requestClose}>
      <div
        className={`modalLayer ${layerClassName ?? ''} ${bootstrap ? 'modalLayer--bootstrap' : ''} ${!bootstrap && effect ? 'modalLayer--custombox' : ''} ${effect ? `modalLayer--${effect}` : ''} ${isClosing ? 'modalLayer--closing' : ''} ${isBackdropVisible ? 'modalLayer--backdrop-visible' : ''} ${isDialogShown ? 'modalLayer--dialog-shown' : ''} ${isDialogVisible ? 'modalLayer--dialog-visible' : ''}`}
        role="presentation"
        onMouseUp={handleLayerMouseUp}
        onClick={handleLayerClick}
      >
      <div className="modalLayer__backdrop" ref={backdropRef} />
      <div
        className={`modalLayer__dialog modalLayer__dialog--${size} ${className ?? ''}`}
        ref={dialogRef}
        tabIndex={-1}
        {...watch}
        style={customWidth ? { width: customWidth } : undefined}
        role="dialog"
        aria-modal="true"
        aria-labelledby={title ? 'modal-title' : undefined}
        onMouseDown={() => {
          dialogMouseDownRef.current = true;
        }}
        onClick={(event) => {
          event.stopPropagation();
          if ((event.target as HTMLElement).closest('[role="option"]')) editedRef.current = true;
        }}
        onInput={() => { editedRef.current = true; }}
      >
        <div className={`modalLayer__content ${contentClassName ?? ''}`}>
          {title ? <div className="modalLayer__header"><button type="button" className="modalLayer__close" aria-label="Fechar" onClick={requestClose}>×</button><h4 id="modal-title">{title}</h4></div> : null}
          <div className={`modalLayer__body ${bodyClassName ?? ''}`}>{typeof children === 'function' ? children(requestClose) : children}</div>
          {footer ? <div className="modalLayer__footer">{typeof footer === 'function' ? footer(requestClose) : footer}</div> : null}
        </div>
      </div>
      </div>
    </ModalCloseContext.Provider>
  );

  return createPortal(modalElement, document.body);
}
