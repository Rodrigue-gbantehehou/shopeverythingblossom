"use client";

import { useEffect, useRef, useState } from "react";
import styles from "@/components/template-shell.module.css";

/** Search icon in the header actions; opens the product search in a panel under the header. */
export function HeaderSearch({ action, label, placeholder, closeLabel }: { action: string; label: string; placeholder: string; closeLabel: string }) {
  const [open, setOpen] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (!open) return;
    inputRef.current?.focus();
    const onKeyDown = (event: KeyboardEvent) => { if (event.key === "Escape") setOpen(false); };
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [open]);

  return (
    <>
      <button className={styles.searchToggle} type="button" aria-expanded={open} aria-controls="store-header-search-panel" aria-label={open ? closeLabel : label} onClick={() => setOpen((value) => !value)}>
        {open
          ? <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
          : <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" /><path d="m16 16 5 5" /></svg>}
      </button>
      <div id="store-header-search-panel" className={styles.searchPanel} hidden={!open}>
        <form className={styles.headerSearch} action={action} role="search">
          <label className="visually-hidden" htmlFor="store-header-search">{label}</label>
          <input ref={inputRef} id="store-header-search" type="search" name="q" placeholder={placeholder} />
          <button type="submit" aria-label={label}>
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" /><path d="m16 16 5 5" /></svg>
          </button>
        </form>
      </div>
    </>
  );
}
