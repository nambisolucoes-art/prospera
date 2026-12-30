import type { AccountPageKind } from '@/reference/pages/AccountPages/AccountPages.types';
import type { ErrorCode } from '@/components/ErrorState/ErrorState.types';
export type PageDefinition =
  | { key: string; kind: 'account'; account: AccountPageKind; standalone: true }
  | { key: string; kind: 'error'; code: ErrorCode; standalone: boolean }
  | { key: string; kind: 'starter'; standalone: false };
