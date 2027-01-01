import { useApiForm } from '@/hooks/useApiForm';
import { useApiPage as usePage } from '@/hooks/useApiPage';
import { forwardRef } from 'react';
import type { SessionProps } from '@/types/Session.types';
import { askToLeave } from '@/utils/leaveGuard';
import { joinClassNames } from '@/utils/joinClassNames';
import ProfileAvatar from '@/components/ProfileAvatar/ProfileAvatar';

interface TopBarProfileDropdownProps {
  isOpen: boolean;
  onToggle: (event: React.MouseEvent<HTMLAnchorElement>) => void;
}

const TopBarProfileDropdown = forwardRef<HTMLLIElement, TopBarProfileDropdownProps>(function TopBarProfileDropdown(
  { isOpen, onToggle },
  ref
): JSX.Element {
  const logout = useApiForm({});
  const { auth, account_context: account } = usePage<SessionProps>().props;
  // Trocar de conta (E09) é diferente de trocar de empresa ou de estabelecimento na área de trabalho.
  const links = auth.user
    ? [
      { href: '/settings/profile', icon: 'ti-user', label: 'Perfil' },
      ...((auth.accounts ?? 0) > 1 ? [{ href: '/contas', icon: 'ti-exchange-vertical', label: 'Trocar de conta' }] : []),
    ]
    : [
      { href: '/login', icon: 'ti-user', label: 'Entrar' },
    ];

  return (
    <li ref={ref} className={joinClassNames('topbar__navItem', 'topbar__navItem--dropdown', 'dropdown', isOpen && 'is-open')}>
      <a
        href={auth.user ? '/settings/profile' : '/login'}
        className="topbar__navLink topbar__profile dropdown-toggle profile waves-effect"
        onClick={onToggle}
        aria-label={auth.user ? `Menu de ${auth.user.name}` : 'Menu da conta'}
        aria-expanded={isOpen}
      >
        <ProfileAvatar name={auth.user?.name ?? ''} photoUrl={auth.user?.photo_url} small />
      </a>

      <ul className="topbarDropdown topbarDropdown--profile dropdown-menu">
        {account && (auth.accounts ?? 0) > 1 && (
          <li className="topbarDropdown__account" data-tour="current-account">
            <span className="topbarDropdown__accountLabel">Conta atual</span>
            <strong className="topbarDropdown__accountName">{account.name}</strong>
          </li>
        )}
        {links.map(({ href, icon, label }) => (
          <li key={href}>
            <a href={href} className="topbarDropdown__profileLink">
              <i className={`${icon} topbarDropdown__profileIcon m-r-5`} aria-hidden="true" />
              {label}
            </a>
          </li>
        ))}
        {auth.user && (
          <li>
            <button type="button" onClick={() => { if (!askToLeave(() => logout.post('/logout'))) logout.post('/logout'); }} disabled={logout.processing} className="topbarDropdown__profileLink">
              <i className="ti-power-off topbarDropdown__profileIcon m-r-5" aria-hidden="true" />
              Sair
            </button>
          </li>
        )}
      </ul>
    </li>
  );
});

export default TopBarProfileDropdown;
