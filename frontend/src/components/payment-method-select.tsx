"use client";

import Image from "next/image";
import { type KeyboardEvent, useEffect, useId, useRef, useState } from "react";
import type { PaymentMethodDisplay, PaymentMethodType } from "@/lib/payment-methods";
import styles from "./payment-method-select.module.css";

type Props = {
  label: string;
  /** Groups without a title show their options only. */
  groupLabels?: Partial<Record<PaymentMethodType, string>>;
  methods: PaymentMethodDisplay[];
  value: string;
  disabled?: boolean;
  onChange: (code: string) => void;
};

function MethodName({ method }: { method: PaymentMethodDisplay }) {
  return <>
    {method.logos.length > 0 && <span className={styles.logos}>{method.logos.map((logo) => <Image key={logo} src={logo} alt="" width={28} height={28} unoptimized={logo.endsWith(".svg")} />)}</span>}
    <span className={styles.name}>{method.name}</span>
  </>;
}

/** Select-only combobox (WAI-ARIA pattern): focus stays on the field, the active option is announced. */
export function PaymentMethodSelect({ label, groupLabels = {}, methods, value, disabled = false, onChange }: Props) {
  const id = useId();
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(0);
  const root = useRef<HTMLDivElement>(null);
  const list = useRef<HTMLDivElement>(null);
  const typed = useRef({ text: "", at: 0 });
  const selected = methods.find((method) => method.code === value) ?? methods[0];
  const groups = (["country", "mobile_money", "card", "bank"] as const).map((type) => ({ type, items: methods.filter((method) => method.type === type) })).filter((group) => group.items.length > 0);
  const ordered = groups.flatMap((group) => group.items);

  useEffect(() => {
    if (!open) return;
    const closeOutside = (event: PointerEvent) => { if (!root.current?.contains(event.target as Node)) setOpen(false); };
    document.addEventListener("pointerdown", closeOutside);
    return () => document.removeEventListener("pointerdown", closeOutside);
  }, [open]);

  useEffect(() => {
    if (open) list.current?.querySelector('[data-active="true"]')?.scrollIntoView({ block: "nearest" });
  }, [active, open]);

  function show() {
    setActive(Math.max(0, ordered.findIndex((method) => method.code === selected?.code)));
    setOpen(true);
  }

  function choose(index: number) {
    const method = ordered[index];
    if (method) onChange(method.code);
    setOpen(false);
  }

  function handleKey(event: KeyboardEvent) {
    const last = ordered.length - 1;
    if (!open) {
      if (["ArrowDown", "ArrowUp", "Enter", " "].includes(event.key)) { event.preventDefault(); show(); }
      return;
    }
    if (event.key === "ArrowDown") setActive((index) => Math.min(last, index + 1));
    else if (event.key === "ArrowUp") setActive((index) => Math.max(0, index - 1));
    else if (event.key === "Home") setActive(0);
    else if (event.key === "End") setActive(last);
    else if (event.key === "Enter" || event.key === " ") choose(active);
    else if (event.key === "Escape") setOpen(false);
    else if (event.key === "Tab") { choose(active); return; }
    else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
      const now = Date.now();
      typed.current = { text: (now - typed.current.at < 700 ? typed.current.text : "") + event.key.toLowerCase(), at: now };
      const match = ordered.findIndex((method) => method.name.toLowerCase().startsWith(typed.current.text));
      if (match >= 0) setActive(match);
    } else return;
    event.preventDefault();
  }

  if (!selected) return null;

  return <div className={styles.root} ref={root}>
    <span className={styles.label} id={`${id}-label`}>{label}</span>
    <button type="button" className={styles.control} role="combobox" aria-haspopup="listbox" aria-expanded={open} aria-controls={`${id}-list`}
      aria-labelledby={`${id}-label ${id}-value`} aria-activedescendant={open ? `${id}-${ordered[active]?.code}` : undefined}
      disabled={disabled} onClick={() => (open ? setOpen(false) : show())} onKeyDown={handleKey}>
      <span className={styles.value} id={`${id}-value`}><MethodName method={selected} /></span>
      <span className={styles.chevron} aria-hidden="true" />
    </button>
    <div className={styles.list} id={`${id}-list`} role="listbox" aria-labelledby={`${id}-label`} hidden={!open} ref={list}>
      {groups.map((group) => <div role="group" aria-labelledby={groupLabels[group.type] ? `${id}-${group.type}` : `${id}-label`} key={group.type}>
        {groupLabels[group.type] && <div className={styles.group} id={`${id}-${group.type}`} role="presentation">{groupLabels[group.type]}</div>}
        {group.items.map((method) => {
          const index = ordered.indexOf(method);
          return <div key={method.code} id={`${id}-${method.code}`} role="option" aria-selected={method.code === selected.code} data-active={index === active}
            className={styles.option} onPointerMove={() => setActive(index)} onClick={() => choose(index)}><MethodName method={method} /></div>;
        })}
      </div>)}
    </div>
  </div>;
}
