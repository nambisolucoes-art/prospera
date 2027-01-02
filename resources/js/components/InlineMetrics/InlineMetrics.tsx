import type { ReactNode } from 'react';
import CardBox from '@/components/CardBox/CardBox';
import './InlineMetrics.css';

export type InlineMetric = {
  key: string; label: string; value: ReactNode; iconClass: string; tone: 'primary' | 'custom' | 'pink' | 'purple' | 'warning';
  // Sem nada a mostrar, some no celular.
  empty?: boolean;
};

// Indicadores do tema em um card só, separados por linhas.
export default function InlineMetrics({ metrics, tourTarget }: { metrics: readonly InlineMetric[]; tourTarget?: string }) {
  return <CardBox className="inline-metrics">
    <dl data-tour={tourTarget}>
      {metrics.map(({ key, label, value, iconClass, tone, empty }) => <div key={key} data-tone={tone} data-empty={empty}>
        <dt>{label}</dt>
        <dd><i className={iconClass} aria-hidden="true" /> {value}</dd>
      </div>)}
    </dl>
  </CardBox>;
}
