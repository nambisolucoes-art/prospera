import { useEffect, useRef, useState } from 'react';

const duration = 1200;

// Contagem dos indicadores: parte do valor que estava na tela e termina exatamente no novo.
export function useCountUp(target: number): number {
  const [value, setValue] = useState(0);
  const current = useRef(0);

  useEffect(() => {
    const from = current.current;
    const show = (next: number) => { current.current = next; setValue(next); };
    if (from === target) return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      show(target);
      return;
    }

    let frame = 0;
    const start = performance.now();
    frame = requestAnimationFrame(function step(now) {
      const progress = Math.min(1, Math.max(0, now - start) / duration);
      show(progress === 1 ? target : Math.round(from + (target - from) * (1 - (1 - progress) ** 3)));
      if (progress < 1) frame = requestAnimationFrame(step);
    });
    return () => cancelAnimationFrame(frame);
  }, [target]);

  return value;
}
