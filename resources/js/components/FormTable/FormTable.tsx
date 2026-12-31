import type { ReactNode, Ref } from 'react';
import Table from '@/components/Table/Table';
import './FormTable.css';

// Tabela compacta para editar ou consultar linhas dentro de uma ficha.
export default function FormTable({
  label,
  title,
  actions,
  header,
  children,
  footer,
  columnCount,
  striped = false,
  tableRef,
}: {
  label: string;
  title: ReactNode;
  actions?: ReactNode;
  header: ReactNode;
  children: ReactNode;
  footer?: ReactNode;
  columnCount: number;
  striped?: boolean;
  tableRef?: Ref<HTMLTableElement>;
}) {
  return (
    <Table ref={tableRef} className="form-table" aria-label={label} condensed bordered striped={striped}>
      <caption>
        <div className="form-table__toolbar">
          {actions && <div className="form-table__actions business-list__actions">{actions}</div>}
          <span>{title}</span>
        </div>
      </caption>
      <thead>
        <tr>{header}</tr>
      </thead>
      <tbody>{children}</tbody>
      {footer && (
        <tfoot>
          <tr>
            <td colSpan={columnCount}>{footer}</td>
          </tr>
        </tfoot>
      )}
    </Table>
  );
}
