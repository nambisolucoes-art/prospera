import { useLayoutEffect, useRef, useState, type RefObject } from "react";

export const SIDEBAR_SUBMENU_DURATION = 350;

export function useSidebarSubmenuHeight(
  isOpen: boolean,
  collapsed: boolean,
): {
  ref: RefObject<HTMLUListElement | null>;
  maxHeight: string;
  finishOpening: () => void;
} {
  const ref = useRef<HTMLUListElement>(null);
  const [maxHeight, setMaxHeight] = useState<string>(isOpen ? "none" : "0px");
  // A tela nova monta o menu de novo: o grupo já aberto nasce aberto e só o clique anima.
  const mounted = useRef(false);

  useLayoutEffect(() => {
    const element = ref.current;
    if (!element) return;
    element.inert = collapsed || !isOpen;
    const first = !mounted.current;
    mounted.current = true;
    if (first) return;

    if (collapsed) {
      setMaxHeight(isOpen ? "none" : "0px");
      return;
    }

    if (!isOpen) {
      // Start the closing transition from its current, possibly uncapped height.
      element.style.maxHeight = `${element.getBoundingClientRect().height}px`;
      void element.offsetHeight;
      setMaxHeight("0px");
      return;
    }

    setMaxHeight(`${element.scrollHeight}px`);
    // Like slideDown's cleanup, leave an open branch free to grow with its children.
    const timer = window.setTimeout(
      () => setMaxHeight("none"),
      SIDEBAR_SUBMENU_DURATION,
    );
    return () => window.clearTimeout(timer);
  }, [collapsed, isOpen]);

  function finishOpening(): void {
    if (isOpen && !collapsed) setMaxHeight("none");
  }

  return { ref, maxHeight, finishOpening };
}
