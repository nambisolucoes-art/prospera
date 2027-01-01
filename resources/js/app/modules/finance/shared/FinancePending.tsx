import Link from '@/components/AppLink/AppLink';
import CardBox from '@/components/CardBox/CardBox';
import { useApiPage } from '@/hooks/useApiPage';
import { contextualUrl } from '@/utils/organizationContext';
import ModuleLayout from '@/app/navigation/ModuleLayout';

// O financeiro não abre sem empresa principal. Quem pode definir recebe o caminho.
export default function FinancePending({ title }: { title: string }) {
  const { url, props: { auth } } = useApiPage();
  return <ModuleLayout tenant title={title}>
    <CardBox>
      <p>O financeiro precisa de uma empresa principal, que responde pelos registros da conta.</p>
      {auth.permissions.includes('account.companies.promote')
        ? <p><Link href={contextualUrl('@/empresas', url)}>Definir em Empresas</Link></p>
        : <p>Peça a quem administra a conta para definir em Empresas.</p>}
    </CardBox>
  </ModuleLayout>;
}
