import type { InlineMetric } from '@/components/InlineMetrics/InlineMetrics';

type Style = Pick<InlineMetric, 'iconClass' | 'tone'>;
const styles: Record<string, Style> = {
  available: { iconClass: 'md md-account-balance-wallet', tone: 'custom' },
  cash: { iconClass: 'md md-account-balance-wallet', tone: 'custom' },
  institution: { iconClass: 'md md-account-balance', tone: 'primary' },
  investment: { iconClass: 'md md-trending-up', tone: 'purple' },
  transit: { iconClass: 'md md-schedule', tone: 'warning' },
  card_receivable: { iconClass: 'md md-credit-card', tone: 'primary' },
  card_payable: { iconClass: 'md md-add-shopping-cart', tone: 'pink' },
  check_receivable: { iconClass: 'md md-receipt', tone: 'custom' },
  check_payable: { iconClass: 'md md-assignment-late', tone: 'warning' },
};

// Ícone e cor de cada natureza, iguais no total e no cartão da conta.
export const natureStyle = (nature: string): Style => styles[nature] ?? styles.cash;
