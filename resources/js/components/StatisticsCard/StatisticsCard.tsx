import type { CSSProperties } from 'react';
import Link from '@/components/AppLink/AppLink';
import { useCountUp } from '@/hooks/useCountUp';
import { formatCents } from '@/utils/money';
import './StatisticsCard.css';

export type StatisticsTone = 'primary' | 'info' | 'danger' | 'success' | 'warning' | 'purple' | 'pink';

export interface StatisticsProgress {
  label: string;
  // Texto à direita. Sem ele, aparece a porcentagem do primeiro trecho.
  note?: string;
  // Trechos da barra, de 0 a 100.
  parts: { percent: number; tone: StatisticsTone }[];
}

interface StatisticsCardProps {
  iconClass: string;
  title: string;
  value?: string;
  // Valor em centavos, com contagem animada. Substitui `value`.
  cents?: number;
  tone?: StatisticsTone;
  progress?: StatisticsProgress;
  href?: string;
}

// Uma parte pequena não aparece como zero.
function formatPercent(percent: number): string {
  return percent > 0 && percent < 1 ? '< 1%' : `${Math.round(percent)}%`;
}

function Amount({ cents }: { cents: number }) {
  return <>
    <span aria-hidden="true">{formatCents(useCountUp(cents))}</span>
    <span className="dashboardTwoStatCard__spoken">{formatCents(cents)}</span>
  </>;
}

export default function StatisticsCard({
  iconClass,
  title,
  value,
  cents,
  tone,
  progress,
  href,
}: StatisticsCardProps): JSX.Element {
  // O tamanho do número acompanha o espaço do cartão, para milhões não quebrarem de linha.
  const size = cents === undefined ? undefined : { '--stat-length': formatCents(cents).length } as CSSProperties;
  const className = `dashboardTwoStatCard${tone ? ' dashboardTwoStatCard--amount' : ''}`;
  const content = (
    <>
      <div className="dashboardTwoStatCard__content">
        <div className="dashboardTwoStatCard__value" style={size}>{cents === undefined ? value : <Amount cents={cents} />}</div>
        <div className="dashboardTwoStatCard__title">{title}</div>
      </div>
      <span className="dashboardTwoStatCard__icon" aria-hidden="true">
        <i className={iconClass} />
      </span>
      {progress && <div className="dashboardTwoStatCard__progress">
        <div><span>{progress.label}</span><span>{progress.note ?? formatPercent(progress.parts[0]?.percent ?? 0)}</span></div>
        <div className="dashboardTwoStatCard__bar" aria-hidden="true">
          {progress.parts.map((part, index) => <i key={index} data-tone={part.tone} style={{ width: `${part.percent}%` }} />)}
        </div>
      </div>}
    </>
  );

  return href
    ? <Link className={className} data-tone={tone} href={href}>{content}</Link>
    : <div className={className} data-tone={tone}>{content}</div>;
}
