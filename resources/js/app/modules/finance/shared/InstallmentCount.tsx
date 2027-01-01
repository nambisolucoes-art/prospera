import { Field } from '@/components/MainForm/FormFields';

export const validCount = (count: number, min: number, max: number) => count >= min && count <= max;

// Em quantas vezes, digitado. O número fora do limite continua à vista, com o erro, e quem usa não deixa gravar.
export default function InstallmentCount({ label, value, min, max, error, onChange }: {
  label: string; value: number; min: number; max: number; error?: string; onChange: (count: number) => void;
}) {
  return <Field label={label} layout="stacked" required inputMode="numeric" maxLength={2} autoComplete="off" value={value ? String(value) : ''}
    error={validCount(value, min, max) ? error : `Informe de ${min} a ${max} parcelas.`}
    onFocus={(event) => event.target.select()} onChange={(event) => onChange(Number(event.target.value.replace(/\D/g, '')))} />;
}
