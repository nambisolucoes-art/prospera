import { useLayoutEffect, useRef, useState } from 'react';

export function useTabIndicator(activeKey: string, selector: string) {
  const listRef = useRef<HTMLUListElement>(null);
  const [indicator, setIndicator] = useState<{ left: number; right: number }>();

  useLayoutEffect(() => {
    const list = listRef.current;
    const active = list?.querySelector<HTMLElement>(selector);
    if (!list || !active) return;

    const measure = () => {
      const left = active.offsetLeft;
      setIndicator({ left, right: list.clientWidth - left - active.offsetWidth });
    };

    measure();
    const observer = new ResizeObserver(measure);
    observer.observe(list);
    list.querySelectorAll('a, button').forEach((control) => observer.observe(control));
    return () => observer.disconnect();
  }, [activeKey, selector]);

  return { listRef, indicator };
}
