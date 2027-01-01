import type { MouseEvent, ReactNode } from 'react';
import './CompactButton.css';

/** Ação secundária compacta, com o ícone num bloco à esquerda: adicionar, editar, copiar, voltar a herdar. */
export default function CompactButton({ icon, tone, children, ...props }: {
  icon: string;
  // Azul do lápis das listagens, para a ação de ajustar.
  tone?: 'edit';
  children: ReactNode; disabled?: boolean; title?: string; onClick?: (event: MouseEvent<HTMLButtonElement>) => void;
  'aria-label'?: string; 'aria-haspopup'?: 'dialog'; 'aria-pressed'?: boolean;
}) {
  return (
    <button type="button" className="compact-button waves-effect waves-light" data-tone={tone} {...props}>
      <span aria-hidden="true"><i className={`fa ${icon}`} /></span>{children}
    </button>
  );
}
