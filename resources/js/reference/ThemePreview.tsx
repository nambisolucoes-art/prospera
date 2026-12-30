import AppShell from '@/app/AppShell';
import { sidebarEntries } from './SidebarPrimary.data';
import SidebarUser from '@/reference/components/SidebarUser/SidebarUser';
import { sidebarUser } from '@/reference/components/SidebarUser/SidebarUser.data';
import { usePathname } from '@/hooks/usePathname';
import { extras } from '@/reference/pages/Extras/Extras.data';
import { layouts } from '@/reference/pages/Layouts/Layouts.data';
import { useLayoutSidebar } from '@/reference/pages/Layouts/useLayoutSidebar';
import { pages } from '@/reference/pages/Pages/Pages.data';
import RouteContent from './RouteContent';
import { getCurrentPageKey } from './routes';

export default function ThemePreview() {
  const pathname = usePathname();
  const filename = pathname.split('/').pop() ?? '';
  const layout = layouts[filename];
  const sidebar = useLayoutSidebar(layout);
  const currentKey = getCurrentPageKey(pathname);

  return (
    <AppShell
      navigation={{ entries: sidebarEntries, currentKey }}
      standalone={Boolean(extras[filename]?.standalone || pages[filename]?.standalone)}
      layout={layout && {
        key: layout.key,
        collapsed: sidebar.collapsed,
        toggle: sidebar.toggle,
        smallMenu: layout.sidebar === 'small',
        sidebarHeader: layout.sidebar === 'user' ? <SidebarUser user={sidebarUser} /> : undefined,
      }}
    >
      <RouteContent pathname={pathname} pageKey={currentKey} />
    </AppShell>
  );
}
