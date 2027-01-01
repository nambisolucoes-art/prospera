import { useId } from 'react';
import { SelectMenu, SelectTrigger } from '@/components/SelectControl/SelectDropdown';
import { useDropdownMenu } from '@/hooks/useDropdownMenu';
import '@/components/SelectControl/SelectControl.css';
import './ActionMenu.css';

export type MenuAction = {
  label: string; onSelect: (control: HTMLElement) => void;
};

// Ações dos registros marcados na listagem, no mesmo visual do seletor de colunas.
// As opções ficam sempre liberadas. Quando a seleção não serve, quem usa o menu avisa.
export default function ActionMenu({ actions, label = 'Ações', tourTarget }: { actions: MenuAction[]; label?: string; tourTarget?: string }) {
  const { host, open, toggle, close, onKeyDown } = useDropdownMenu();
  const id = useId();

  return <div ref={host} className="selectControl action-menu" data-tour={tourTarget} onKeyDown={(event) => {
    // Enter e espaço acionam a opção em foco. As setas ficam com o menu.
    if (event.key !== ' ') onKeyDown(event);
  }} onBlur={(event) => { if (event.relatedTarget && !event.currentTarget.contains(event.relatedTarget)) close(); }}>
    <SelectTrigger aria-label={label} aria-haspopup="menu" aria-expanded={open} aria-controls={open ? id : undefined} onClick={toggle}>{label}</SelectTrigger>
    <SelectMenu open={open} id={id} role="menu" aria-label={label}>
      {actions.map(({ label: text, onSelect }) => <button key={text} type="button" role="menuitem" className="action-menu__item" onClick={(event) => {
          // O menu some ao fechar: a janela que abrir devolve o foco ao botão.
          const trigger = event.currentTarget.closest('.action-menu')?.querySelector<HTMLElement>('[aria-haspopup="menu"]') ?? event.currentTarget;
          trigger.focus({ preventScroll: true });
          close();
          onSelect(trigger);
        }}>{text}</button>)}
    </SelectMenu>
  </div>;
}
