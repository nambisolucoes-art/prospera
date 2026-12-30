import Button from '@/components/Button/Button';
import { useContext } from 'react';
import { SettingsSidebarContext } from './SettingsLayout';
import { MainFormSection } from '@/components/MainForm/MainForm';

export default function Appearance() {
  const sidebar = useContext(SettingsSidebarContext);
  if (!sidebar) return null;
  const pressed = sidebar.mobile ? sidebar.mobileOpen : sidebar.collapsed;

  return (
    <MainFormSection as="section" title="Menu lateral" tourTarget="appearance-sidebar">
      <Button tone="primary" type="button" onClick={sidebar.toggle} aria-pressed={pressed}>
        {sidebar.mobile ? 'Alternar menu lateral' : 'Recolher menu lateral'}
      </Button>
    </MainFormSection>
  );
}
