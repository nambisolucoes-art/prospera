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
} | null>(null);
