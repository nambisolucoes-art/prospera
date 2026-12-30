import { useEffect, type ReactNode } from 'react';
import { initWaves } from '@/utils/initWaves';
import './StandaloneLayout.css';

export default function StandaloneLayout({ children, wide = false }: {
  children: ReactNode;
  wide?: boolean;
}): JSX.Element {
  useEffect(() => { initWaves(); }, []);
  return <main className="accountLayout" aria-label="Páginas">
    <div className="accountLayout__background" aria-hidden="true" />
    <div className={wide ? 'accountLayout__container' : undefined}>
      <div className={wide ? 'accountLayout__row' : undefined}>
        <div className={wide ? 'accountLayout__column' : undefined}>
          <div className={`accountLayout__wrapper${wide ? ' accountLayout__wrapper--wide' : ''}`}>
            {children}
          </div>
        </div>
      </div>
    </div>
  </main>;
}
