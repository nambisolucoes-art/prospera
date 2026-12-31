import './YesNoControl.css';

export default function YesNoControl({
  name, value, onChange, labelledBy, describedBy, disabled, yesValue = '1', noValue = '0',
}: {
  name: string;
  value: boolean;
  onChange: (value: boolean) => void;
  labelledBy: string;
  describedBy?: string;
  disabled?: boolean;
  yesValue?: string;
  noValue?: string;
}) {
  return (
    <div className="yesNoControl" role="radiogroup" aria-labelledby={labelledBy} aria-describedby={describedBy}>
      {[true, false].map((option) => (
        <label key={String(option)} className="waves-effect">
          <input
            type="radio"
            name={name}
            value={option ? yesValue : noValue}
            checked={value === option}
            disabled={disabled}
            onChange={() => onChange(option)}
          />
          <span>{option ? 'Sim' : 'Não'}</span>
        </label>
      ))}
    </div>
  );
}
