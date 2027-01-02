import { useEffect, useRef, useState, type ReactNode } from 'react';
import './CardSlider.css';

// Fileira de cards que passa para os lados por página, com setas e marcadores.
export default function CardSlider({ label, start = 0, children }: {
  label: string;
  // Card que aparece primeiro ao abrir.
  start?: number;
  children: ReactNode[];
}) {
  const track = useRef<HTMLDivElement>(null);
  const [view, setView] = useState({ page: 0, pages: 1, last: true });

  function measure() {
    const row = track.current;
    if (!row) return;
    const end = row.scrollWidth - row.clientWidth;
    const pages = Math.max(1, Math.ceil(row.scrollWidth / row.clientWidth - 0.05));
    const last = row.scrollLeft >= end - 2;
    setView({ pages, last, page: last ? pages - 1 : Math.min(pages - 1, Math.round(row.scrollLeft / row.clientWidth)) });
  }

  useEffect(() => {
    const row = track.current;
    if (!row) return;
    const first = row.children[start] as HTMLElement | undefined;
    if (first) row.scrollLeft = first.offsetLeft - row.offsetLeft;
    const watcher = new ResizeObserver(measure);
    watcher.observe(row);
    return () => watcher.disconnect();
  }, [start, children.length]);

  const show = (page: number) => track.current?.scrollTo({
    left: page * track.current.clientWidth, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
  });

  return <div className="card-slider" role="group" aria-label={label} data-single={view.pages === 1}>
    <button type="button" className="card-slider__arrow" aria-label="Anteriores" disabled={view.page === 0} onClick={() => show(view.page - 1)}>
      <i className="fa fa-angle-left" aria-hidden="true" /></button>
    <div ref={track} className="card-slider__track" onScroll={measure}>{children}</div>
    <button type="button" className="card-slider__arrow" aria-label="Próximos" disabled={view.last} onClick={() => show(view.page + 1)}>
      <i className="fa fa-angle-right" aria-hidden="true" /></button>
    {view.pages > 1 && <div className="card-slider__dots">{Array.from({ length: view.pages }, (_, page) => <button key={page} type="button"
      aria-label={`Página ${page + 1} de ${view.pages}`} aria-current={page === view.page || undefined} onClick={() => show(page)} />)}</div>}
  </div>;
}
