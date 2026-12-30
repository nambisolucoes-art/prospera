import AccountPages from '@/reference/pages/AccountPages/AccountPages';
import StandaloneLayout from '@/components/StandaloneLayout/StandaloneLayout';
import ErrorState from '@/components/ErrorState/ErrorState';
import PageBreadcrumb from '@/components/PageBreadcrumb/PageBreadcrumb';
import { starterCopy as copy } from './Pages.data';
import type { PageDefinition } from './Pages.types';
import './Pages.css';

export default function Pages({ page }: { page: PageDefinition }): JSX.Element {
  if (page.kind === 'account') return <AccountPages kind={page.account} />;
  if (page.kind === 'error') {
    const error = <ErrorState code={page.code} />;
    return page.standalone ? <StandaloneLayout>{error}</StandaloneLayout>
      : <div className="pages__errorContainer"><div className="pages__errorWrapper">{error}</div></div>;
  }
  return <section className="pagesStarter" aria-label={copy.title}>
    <h4>{copy.title}</h4>
    <PageBreadcrumb items={[{ label: copy.brand, href: '#' }, { label: copy.section, href: '#' }, { label: copy.title }]} />
  </section>;
}
