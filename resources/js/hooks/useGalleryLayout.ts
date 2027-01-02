import { useCallback, useLayoutEffect, useRef, type RefObject } from 'react';

const timing = { duration: 400, easing: 'ease' } as const;
const gone = { transform: 'scale(0.001)', opacity: 0 };

// Transição do filtro em galeria do tema: quem fica anda até o novo lugar, quem entra cresce e quem sai encolhe.
// Os itens são os filhos diretos da grade e usam hidden para sair. Chame capture antes de trocar o filtro.
export function useGalleryLayout(filter: string): { grid: RefObject<HTMLDivElement | null>; capture: () => void } {
  const grid = useRef<HTMLDivElement>(null);
  const before = useRef<{ places: Map<Element, DOMRect>; height: number } | null>(null);
  const running = useRef<Animation[]>([]);

  const capture = useCallback(() => {
    if (!grid.current || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const places = new Map<Element, DOMRect>();
    for (const item of grid.current.children) {
      if (!item.hasAttribute('data-leaving') && !(item as HTMLElement).hidden) places.set(item, item.getBoundingClientRect());
    }
    before.current = { places, height: grid.current.offsetHeight };
  }, []);

  useLayoutEffect(() => {
    const host = grid.current;
    const previous = before.current;
    before.current = null;
    if (!host || !previous) return;
    running.current.forEach((animation) => animation.cancel());
    const items = [...host.children] as HTMLElement[];
    const origin = host.getBoundingClientRect();
    const height = host.offsetHeight;
    const places = new Map(items.filter((item) => !item.hidden).map((item) => [item, item.getBoundingClientRect()]));
    const animations = [host.animate([{ height: `${previous.height}px` }, { height: `${height}px` }], timing)];
    for (const item of items) {
      const from = previous.places.get(item);
      const to = places.get(item);
      if (from && to) {
        animations.push(item.animate([
          { transform: `translate(${from.left - to.left}px, ${from.top - to.top}px)` }, { transform: 'none' },
        ], timing));
      } else if (to) {
        animations.push(item.animate([gone, { transform: 'none', opacity: 1 }], timing));
      } else if (from) {
        Object.assign(item.style, {
          position: 'absolute', left: `${from.left - origin.left}px`, top: `${from.top - origin.top}px`, width: `${from.width}px`,
        });
        item.dataset.leaving = '';
        const leave = item.animate([{ transform: 'none', opacity: 1 }, gone], timing);
        const clear = () => { item.removeAttribute('style'); delete item.dataset.leaving; };
        leave.onfinish = clear;
        leave.oncancel = clear;
        animations.push(leave);
      }
    }
    running.current = animations;
  }, [filter]);

  useLayoutEffect(() => () => running.current.forEach((animation) => animation.cancel()), []);

  return { grid, capture };
}
