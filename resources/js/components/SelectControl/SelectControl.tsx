import {
  Fragment,
  useEffect,
  useRef,
  useState,
  type KeyboardEvent,
  type CSSProperties,
  type ReactNode,
} from 'react';
import { SelectMenu, SelectTrigger } from './SelectDropdown';
import LoadingIndicator from '@/components/LoadingIndicator/LoadingIndicator';
import './SelectControl.css';

export type SelectOption = {
  value: string;
  label: string;
  searchText?: string;
  // Opções consecutivas com o mesmo grupo recebem um título, como a empresa de cada estabelecimento.
  group?: string;
};

// Lista em colunas, com cabeçalho. `width` é uma faixa de grid, como `90px` ou `minmax(0, 1fr)`.
export type SelectColumn<Option> = {
  label: string;
  width: string;
  end?: boolean;
  // Some no celular.
  wide?: boolean;
  render: (option: Option) => ReactNode;
};

export type SelectControlProps<Option extends SelectOption = SelectOption> = {
  name?: string;
  menuTourTarget?: string;
  menuAction?: { label: string; onSelect: () => void };
  options: readonly Option[];
  defaultValue?: string;
  value?: string;
  onChange?: (value: string) => void;
  searchable?: boolean;
  required?: boolean;
  disabled?: boolean;
  loading?: boolean;
  loadingMenu?: boolean;
  maxVisible?: number;
  // Busca no servidor: as opções já chegam filtradas, e `current` guarda a escolhida fora da lista.
  onSearch?: (query: string) => void;
  current?: Option;
  emptyText?: string;
  // Chegou ao fim da lista: hora de buscar a próxima página.
  onEndReached?: () => void;
  loadingMore?: boolean;
  columns?: readonly SelectColumn<Option>[];
  renderOption?: (option: Option) => ReactNode;
  renderValue?: (option: Option) => ReactNode;
  placeholder?: string;
};

function searchKey(value: string) {
  return value
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase();
}

export default function SelectControl<Option extends SelectOption>({
  id,
  label,
  labelledBy,
  invalid,
  name,
  menuTourTarget,
  menuAction,
  options,
  defaultValue,
  value,
  onChange,
  searchable,
  required,
  disabled,
  loading,
  loadingMenu,
  renderOption = (option) => option.label,
  renderValue = renderOption,
  placeholder = 'Selecione',
  maxVisible,
  onSearch,
  current: currentOption,
  emptyText = 'Nenhum resultado encontrado.',
  onEndReached,
  loadingMore,
  columns,
}: SelectControlProps<Option> & {
  id: string;
  label: string;
  labelledBy?: string;
  invalid?: boolean;
}) {
  const [internalValue, setInternalValue] = useState(
    defaultValue ?? options[0]?.value ?? '',
  );
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const [active, setActive] = useState(-1);
  const container = useRef<HTMLDivElement>(null);
  const trigger = useRef<HTMLButtonElement>(null);
  const field = useRef<HTMLInputElement>(null);
  const search = useRef<HTMLInputElement>(null);
  const activeOption = useRef<HTMLLIElement>(null);
  const listId = `${id}-options`;
  const current = value ?? internalValue;
  const selected = options.find((option) => option.value === current)
    ?? (currentOption?.value === current ? currentOption : undefined);
  const match = searchKey(query.trim());
  const matches = match && !onSearch
    ? options.filter(({ value, label, searchText, group }) =>
        searchKey(`${value} ${label} ${searchText ?? ''} ${group ?? ''}`).includes(match),
      )
    : options;
  const visible = maxVisible ? matches.slice(0, maxVisible) : matches;
  const tracks = (all: boolean) => columns?.filter(({ wide }) => all || !wide).map(({ width }) => width).join(' ');
  const activeId = open && !loadingMenu && visible[active] ? `${listId}-${active}` : undefined;

  useEffect(() => {
    const node = container.current;
    const change = (event: Event) =>
      setOpen(Boolean((event as CustomEvent<{ open: boolean }>).detail.open));
    node?.addEventListener('prospera:tour-disclosure', change);
    return () => node?.removeEventListener('prospera:tour-disclosure', change);
  }, []);

  useEffect(() => {
    if (open && searchable) search.current?.focus();
  }, [open, searchable]);

  useEffect(() => {
    activeOption.current?.scrollIntoView({ block: 'nearest' });
  }, [activeId]);

  // Só a opção já escolhida abre destacada. Sem escolha, nenhuma linha vem marcada.
  function show(
    initial = current ? options.findIndex((option) => option.value === current) : -1,
  ) {
    setQuery('');
    onSearch?.('');
    setActive(initial < (maxVisible ?? options.length) ? initial : -1);
    setOpen(true);
  }

  function close(restoreFocus = false) {
    setOpen(false);
    if (restoreFocus) trigger.current?.focus();
  }

  function choose(option: SelectOption) {
    setInternalValue(option.value);
    onChange?.(option.value);
    // O formulário sabe da escolha como sabe de um campo digitado, e tira o aviso de erro.
    field.current?.dispatchEvent(new Event('input', { bubbles: true }));
    close(true);
  }

  function onKeyDown(
    event: KeyboardEvent<HTMLButtonElement | HTMLInputElement>,
  ) {
    const fromSearch = event.currentTarget === search.current;
    switch (event.key) {
      case 'ArrowDown':
      case 'ArrowUp': {
        event.preventDefault();
        const down = event.key === 'ArrowDown';
        if (!open)
          show(
            down
              ? 0
              : Math.min(options.length, maxVisible ?? options.length) - 1,
          );
        else if (visible.length)
          setActive(
            (index) =>
              index < 0 ? (down ? 0 : visible.length - 1) : (index + (down ? 1 : -1) + visible.length) % visible.length,
          );
        break;
      }
      case 'Home':
      case 'End':
        if (open && !fromSearch) {
          event.preventDefault();
          setActive(event.key === 'Home' ? 0 : visible.length - 1);
        }
        break;
      case 'Escape':
        if (open) {
          event.preventDefault();
          event.stopPropagation();
          close(true);
        }
        break;
      case 'Enter':
      case ' ':
        if (fromSearch && event.key === ' ') break;
        event.preventDefault();
        if (!open) show();
        else if (!loadingMenu && visible[active]) choose(visible[active]);
        break;
    }
  }

  return (
    <div
      ref={container}
      className={`selectControl${searchable ? ' selectControl--searchable' : ''}${columns ? ' selectControl--columns' : ''}`}
      onBlur={(event) => {
        if (
          !(event.relatedTarget as HTMLElement | null)?.closest(
            '.guided-tour',
          ) &&
          !event.currentTarget.contains(event.relatedTarget)
        )
          close();
      }}
    >
      {name && <input ref={field} type="hidden" name={name} value={current} />}
      <SelectTrigger
        ref={trigger}
        disabled={disabled || loading}
        loading={loading}
        id={id}
        aria-label={labelledBy ? undefined : label}
        aria-labelledby={labelledBy}
        aria-expanded={open}
        aria-controls={open ? listId : undefined}
        aria-activedescendant={searchable ? undefined : activeId}
        aria-required={required || undefined}
        aria-invalid={invalid || undefined}
        aria-describedby={invalid ? `${id}-error` : undefined}
        onClick={() => (open ? close() : show())}
        onKeyDown={onKeyDown}
      >
        {selected ? renderValue(selected) : placeholder}
      </SelectTrigger>

      <SelectMenu open={open} data-tour={menuTourTarget}>
        {searchable && (
          <div className="selectControl__search">
            <input
              ref={search}
              type="text"
              role="combobox"
              aria-label={`Buscar ${label.toLowerCase()}`}
              aria-expanded
              aria-controls={listId}
              aria-activedescendant={activeId}
              aria-autocomplete="list"
              autoComplete="off"
              value={query}
              onKeyDown={onKeyDown}
              onChange={(event) => {
                setQuery(event.target.value);
                onSearch?.(event.target.value);
                setActive(event.target.value.trim() ? 0 : -1);
              }}
            />
            <i className="fa fa-search" aria-hidden="true" />
          </div>
        )}
        <ul
          id={listId}
          role="listbox"
          aria-label={label}
          aria-busy={loadingMenu || undefined}
          className="selectControl__options"
          style={columns && { '--select-tracks': tracks(true), '--select-tracks-narrow': tracks(false) } as CSSProperties}
          onScroll={onEndReached && ((event) => {
            const { scrollHeight, scrollTop, clientHeight } = event.currentTarget;
            if (scrollHeight - scrollTop - clientHeight < 80) onEndReached();
          })}
        >
          {columns && !loadingMenu && visible.length > 0 && <li role="presentation" className="selectControl__columns">
            {columns.map(({ label: heading, end, wide }) => <span key={heading} data-end={end} data-wide={wide}>{heading}</span>)}
          </li>}
          {!loadingMenu && visible.map((option, index) => (
            <Fragment key={option.value}>
              {option.group && option.group !== visible[index - 1]?.group && (
                <li role="presentation" className="selectControl__group">
                  {option.group}
                </li>
              )}
              <li
                id={`${listId}-${index}`}
                ref={index === active ? activeOption : undefined}
                role="option"
                aria-selected={option.value === current}
                aria-label={option.group ? `${option.label}, ${option.group}` : undefined}
                data-active={index === active || undefined}
                onMouseDown={(event) => event.preventDefault()}
                onClick={() => choose(option)}
              >
                {columns && option.value ? columns.map(({ label: heading, end, wide, render }) => (
                  <span key={heading} data-end={end} data-wide={wide}>{render(option)}</span>
                )) : renderOption(option)}
              </li>
            </Fragment>
          ))}
        </ul>
        {(loadingMenu || loadingMore) && (
          <p role="status" className="selectControl__empty selectControl__loading">
            Carregando opções…
            <LoadingIndicator />
          </p>
        )}
        {!loadingMenu && !visible.length && (
          <p role="status" className="selectControl__empty">
            {emptyText}
          </p>
        )}
        {!loadingMenu && matches.length > visible.length && (
          <p className="selectControl__empty">Digite para refinar a busca.</p>
        )}
        {!loadingMenu && menuAction && <div className="selectControl__actions">
          <button type="button" className="selectControl__action" aria-haspopup="dialog" onClick={() => {
            close(true);
            menuAction.onSelect();
          }}>
            <i className="fa fa-plus" aria-hidden="true" />
            {menuAction.label}
          </button>
        </div>}
      </SelectMenu>
    </div>
  );
}
