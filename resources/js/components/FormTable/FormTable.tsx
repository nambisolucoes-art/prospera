import type { ReactNode, Ref } from 'react';
import Table from '@/components/Table/Table';
import './FormTable.css';

// Tabela compacta para editar ou consultar linhas dentro de uma ficha.
export default function FormTable({
  label,
  title,
  actions,
  aside,
  header,
  children,
  footer,
  columnCount,
  striped = false,
  invalid = false,
  tableRef,
}: {
  label: string;
  title: ReactNode;
  actions?: ReactNode;
  // À direita do título, como o atalho para a tela de origem dos dados.
  aside?: ReactNode;
  header: ReactNode;
  children: ReactNode;
  footer?: ReactNode;
  columnCount: number;
  striped?: boolean;
  // Contorno vermelho, como nos campos com erro.
  invalid?: boolean;
  tableRef?: Ref<HTMLTableElement>;
}) {
  return (
    <Table ref={tableRef} className="form-table" data-invalid={invalid || undefined} aria-label={label} condensed bordered striped={striped}>
      <caption>
        <div className="form-table__toolbar">
          {actions && <div className="form-table__actions business-list__actions">{actions}</div>}
          <span>{title}</span>
          {aside && <div className="form-table__aside">{aside}</div>}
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
