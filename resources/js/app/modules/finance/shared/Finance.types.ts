export type Option = { value: string; label: string };
export type AccountOption = Option & { nature: string; allows_negative: boolean; opened: boolean; first_on: string | null };
