import Link from '@/components/ApiLink/ApiLink';
import { useTabIndicator } from './useTabIndicator';
import './PageTabs.css';

type PageTab = { href: string; label: string };

export default function PageTabs({ items, activeHref, label, tourTarget }: {
  items: readonly PageTab[];
  activeHref: string;
  label: string;
  tourTarget?: string;
}) {
  const { listRef, indicator } = useTabIndicator(activeHref, '[aria-current="page"]');

  return (
    <nav className="page-tabs" aria-label={label} data-tour={tourTarget}>
      <ul className="page-tabs__list" ref={listRef}>
        {items.map(({ href, label: tabLabel }) => (
          <li key={href}>
            <Link href={href} className="page-tabs__link" aria-current={href === activeHref ? 'page' : undefined}>
              {tabLabel}
            </Link>
          </li>
        ))}
        {indicator && <li className="page-tabs__indicator" style={indicator} aria-hidden="true" />}
      </ul>
    </nav>
  );
}
