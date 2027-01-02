import type { ReactNode } from 'react';
import CollapsePanel from '@/components/CollapsePanel/CollapsePanel';
import StatisticsCard, { type StatisticsProgress, type StatisticsTone } from '@/components/StatisticsCard/StatisticsCard';
import { formatCents } from '@/utils/money';
import './Overview.css';

export type OverviewCard = { title: string; cents?: number; value?: string; iconClass: string; tone: StatisticsTone; progress?: StatisticsProgress };

// Parte do todo, de 0 a 100. Sem total, não há proporção a mostrar.
export function percentOf(cents: number, total: number): number {
  return total > 0 ? Math.min(100, Math.max(0, cents / total * 100)) : 0;
}

// Visão geral de uma listagem: os totais do filtro inteiro, acima da tabela. Aberta ou recolhida, a escolha fica no navegador.
export default function Overview({ preferenceKey, cards, details = [], children }: {
  preferenceKey: string;
  cards: OverviewCard[];
  // Valores de apoio, numa linha discreta abaixo dos indicadores.
  details?: { label: string; value: ReactNode }[];
  // Complemento abaixo dos indicadores, como a composição de um total.
  children?: ReactNode;
}) {
  return <CollapsePanel title="Visão geral" defaultOpen preferenceKey={`prospera.overview.${preferenceKey}`} tourTarget="business-overview"
    summary={cards.slice(0, 2).map(({ title, cents, value }) => <small key={title}>{title} <b>{cents === undefined ? value : formatCents(cents)}</b></small>)}>
    <div className="overview">
      <div className="overview__cards" data-count={cards.length}>{cards.map((card) => <StatisticsCard key={card.title} {...card} />)}</div>
      {details.length > 0 && <dl className="overview__details">
        {details.map((item) => <div key={item.label}><dt>{item.label}</dt><dd>{item.value}</dd></div>)}
      </dl>}
      {children}
    </div>
  </CollapsePanel>;
}
