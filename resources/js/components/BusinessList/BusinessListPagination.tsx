import { useId } from 'react';
import Link from '@/components/ApiLink/ApiLink';
import SelectControl from '@/components/SelectControl/SelectControl';
import './BusinessList.css';

const pageSizeOptions = ['10', '25', '50', '100'].map((size) => ({ value: size, label: size }));
type Destination = string | (() => void);

export default function BusinessListPagination({
  total, from, to, currentPage, lastPage, pageSize, onPageSizeChange, label = 'Paginação', tour = true,
  first, previous, next, last, toPage,
}: {
  total: number;
  from: number | null;
  to: number | null;
  currentPage: number;
  lastPage: number;
  pageSize: number;
  onPageSizeChange: (size: string) => void;
  label?: string;
  tour?: boolean;
  first?: Destination;
  previous?: Destination;
  next?: Destination;
  last?: Destination;
  toPage: (page: number) => Destination;
}) {
  const pageSizeId = useId();
  const firstShortcut = Math.max(1, Math.min(currentPage - 2, lastPage - 4));
  const shortcuts = Array.from({ length: Math.min(5, lastPage) }, (_, index) => firstShortcut + index);

  return <footer className="business-list__footer">
    <span>{from !== null ? `${from} a ${to} de ${total}` : '0 registros'}</span>
    <div className="business-list__navigation">
      <nav className="business-list__pages" data-tour={tour ? 'business-pagination' : undefined} aria-label={label}>
        <PageControl destination={first} label="Primeira página" icon="fa-angle-double-left" />
        <PageControl destination={previous} label="Página anterior" icon="fa-angle-left" />
        {shortcuts.map((page) => page === currentPage
          ? <span key={page} aria-current="page" aria-label={`Página ${currentPage} de ${lastPage}`}>{page}</span>
          : <PageControl key={page} destination={toPage(page)} label={`Página ${page}`} page={page} />)}
        <PageControl destination={next} label="Próxima página" icon="fa-angle-right" />
        <PageControl destination={last} label="Última página" icon="fa-angle-double-right" />
      </nav>
      <div className="business-list__page-size" data-tour={tour ? 'business-page-size' : undefined}>
        <SelectControl menuTourTarget={tour ? 'business-page-size-options' : undefined} id={pageSizeId} label="Registros por página"
          value={String(pageSize)} options={pageSizeOptions} onChange={onPageSizeChange} />
      </div>
    </div>
  </footer>;
}

function PageControl({ destination, label, icon, page }: {
  destination?: Destination;
  label: string;
  icon?: string;
  page?: number;
}) {
  const content = icon ? <i className={`fa ${icon}`} aria-hidden="true" /> : page;

  if (typeof destination === 'function') {
    return <button type="button" aria-label={label} onClick={destination}>{content}</button>;
  }
  if (destination) {
    return <Link href={destination} aria-label={label}>{content}</Link>;
  }
  return <span aria-disabled="true" aria-label={label}>{content}</span>;
}
