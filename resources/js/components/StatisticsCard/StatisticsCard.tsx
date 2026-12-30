import Link from '@/components/AppLink/AppLink';
import './StatisticsCard.css';

interface StatisticsCardProps {
  iconClass: string;
  title: string;
  value: string;
  href?: string;
}

export default function StatisticsCard({
  iconClass,
  title,
  value,
  href,
}: StatisticsCardProps): JSX.Element {
  const content = (
    <>
      <div className="dashboardTwoStatCard__content">
        <div className="dashboardTwoStatCard__value">{value}</div>
        <div className="dashboardTwoStatCard__title">{title}</div>
      </div>
      <span className="dashboardTwoStatCard__icon" aria-hidden="true">
        <i className={iconClass} />
      </span>
    </>
  );

  return href
    ? <Link className="dashboardTwoStatCard" href={href}>{content}</Link>
    : <div className="dashboardTwoStatCard">{content}</div>;
}
