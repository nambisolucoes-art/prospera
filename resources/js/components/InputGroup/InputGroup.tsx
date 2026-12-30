import type { ReactNode } from 'react';
import './InputGroup.css';

type InputGroupProps = {
  children: ReactNode;
  leadingIcon?: string;
  leadingText?: string;
  trailingIcon?: string;
  action?: ReactNode;
  compact?: boolean;
};

export default function InputGroup({ children, leadingIcon, leadingText, trailingIcon, action, compact }: InputGroupProps) {
  return (
    <div className={compact ? 'inputGroup inputGroup--compact' : 'inputGroup'}>
      {(leadingIcon || leadingText) && <span className="inputGroup__addon" aria-hidden="true">
        {leadingIcon ? <i className={leadingIcon} /> : leadingText}
      </span>}
      {children}
      {trailingIcon && <span className="inputGroup__addon" aria-hidden="true"><i className={trailingIcon} /></span>}
      {action}
    </div>
  );
}
