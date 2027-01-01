import type { Contact } from '@/app/modules/people/contacts';

export type Address = Partial<Record<'postal_code' | 'street' | 'number' | 'complement' | 'neighborhood' | 'city' | 'state', string | null>>;

export type ClientData = {
  id: number;
  name: string;
  person_type: 'company' | 'individual' | null;
  document: string | null;
  active: boolean;
  plan: string | null;
  details: {
    trade_name?: string | null;
    address?: Address;
    contacts?: Contact[];
  } | null;
};
