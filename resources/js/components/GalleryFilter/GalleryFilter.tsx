import Button from '@/components/Button/Button';
import './GalleryFilter.css';

// Filtro em grupo de botões do tema: uma opção por vez, aplicada na hora.
export default function GalleryFilter({ label, options, value, onChange }: {
  label: string; options: readonly { value: string; label: string }[]; value: string; onChange: (value: string) => void;
}) {
  return <div className="galleryFilter" role="group" aria-label={label}>
    {options.map((option) => <Button key={option.value} tone="inverse" wavesLight={false} aria-pressed={option.value === value}
      onClick={() => onChange(option.value)}>{option.label}</Button>)}
  </div>;
}
