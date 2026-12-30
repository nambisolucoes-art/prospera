import { useLayoutEffect, useRef } from 'react';
import Link from '@/components/AppLink/AppLink';
import '@/components/Tabs/Tabs.css';

// A navegação desmonta a ficha. A próxima ficha retoma a posição de partida do indicador.
let movement: { target: string; from: string } | undefined;

export default function OrganizationProfileNav({ active, record, profile, photos }: {
  active: 'record' | 'profile' | 'photos'; record?: string; profile?: string; photos?: string;
}) {
  const tabs = [
    { id: 'record', label: 'Cadastro', href: record },
    { id: 'profile', label: 'Perfil institucional', href: profile },
    { id: 'photos', label: 'Fotos', href: photos },
  ].filter(tab => tab.href);
  const indicator = useRef<HTMLLIElement>(null);
  const position = tabs.findIndex(tab => tab.id === active);
  const count = tabs.length;

  useLayoutEffect(() => {
    const line = indicator.current;
    const previous = movement;
    movement = undefined;
    if (!line || previous?.target !== location.href || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const from = tabs.findIndex(tab => tab.id === previous.from);
    if (from < 0 || from === position) return;
    line.style.transition = 'none';
    line.style.left = `${100 * from / count}%`;
    line.style.right = `${100 * (count - from - 1) / count}%`;
    line.getBoundingClientRect();
    line.style.transition = '';
    line.style.left = `${100 * position / count}%`;
    line.style.right = `${100 * (count - position - 1) / count}%`;
  }, [active, position, count]);

  return <nav aria-label="Cadastro da organização">
    <ul className="tabs__nav tabs__nav--links tabs__nav--animated">
      {tabs.map(tab => <li key={tab.id} className={active === tab.id ? 'tabs__item--active' : undefined}>
        {tab.id === active ? <span aria-current="page" className="tabs__button">{tab.label}</span>
          : <Link href={tab.href!} className="tabs__button"
          onClick={event => {
            if (event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
              movement = { target: event.currentTarget.href, from: active };
            }
          }}>
          {tab.label}
        </Link>}
      </li>)}
      <li ref={indicator} aria-hidden="true" className="tabs__indicator"
        style={{ left: `${100 * position / count}%`, right: `${100 * (count - position - 1) / count}%` }} />
    </ul>
  </nav>;
}
