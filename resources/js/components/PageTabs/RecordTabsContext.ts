import { createContext, type ReactNode } from 'react';

export type RecordRegistration = {
  disabled?: boolean;
  render: (close: () => void) => ReactNode;
};

export const RecordListContext = createContext<{ open: (trigger: HTMLElement) => void; disabled?: boolean } | null>(null);

export const RecordFormContext = createContext<{
  cancel: () => void;
  saved: () => Promise<void>;
  refresh?: () => Promise<void>;
  // A ficha avisa que há alterações não salvas, e sair pede confirmação.
  setDirty?: (dirty: boolean) => void;
} | null>(null);
