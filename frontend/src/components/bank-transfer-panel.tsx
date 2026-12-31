"use client";

import { useEffect, useState } from "react";
import { formatPrice } from "@/lib/catalog";
import type { getMessages, Locale } from "@/lib/i18n";
import styles from "./checkout-screen.module.css";

export type BankTransfer = { bankName: string; accountNumber: string; accountName: string; amountMinor: number; currency: string; deadline: string };

type Props = { transfer: BankTransfer; locale: Locale; m: ReturnType<typeof getMessages>; busy: boolean; error: string; onVerify: () => void; onOther: () => void };

/** Temporary account to credit. The API sends these details again after a reload, until the attempt is closed. */
export function BankTransferPanel({ transfer, locale, m, busy, error, onVerify, onOther }: Props) {
  const [now, setNow] = useState(() => Date.now());
  const [copied, setCopied] = useState("");
  const deadline = Date.parse(transfer.deadline);
  const left = Math.max(0, Math.ceil((deadline - now) / 1000));
  const late = left === 0;

  useEffect(() => {
    if (late) return;
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, [late]);

  async function copy(name: string, value: string) {
    try { await navigator.clipboard.writeText(value); setCopied(name); } catch { setCopied(""); }
  }

  // The bank app expects digits only, so the copied amount has no space or currency.
  const rows = [
    { name: "amount", label: m.checkoutTransferAmount, value: formatPrice(transfer.amountMinor, transfer.currency, locale), copy: String(transfer.amountMinor / 100) },
    { name: "number", label: m.checkoutTransferNumber, value: transfer.accountNumber, copy: transfer.accountNumber },
    { name: "bank", label: m.checkoutTransferBank, value: transfer.bankName },
    { name: "name", label: m.checkoutTransferName, value: transfer.accountName },
  ];

  return <section className={`${styles.verificationCard} ${styles.transferCard}`} aria-labelledby="bank-transfer-title">
    <h2 id="bank-transfer-title">{m.checkoutTransferTitle}</h2>
    {!late && <>
      <p className={styles.transferTime}><strong>{m.checkoutTransferDeadline.replace("{time}", new Intl.DateTimeFormat(locale, { hour: "2-digit", minute: "2-digit" }).format(deadline))}</strong> <span aria-hidden="true">{m.checkoutTransferLeft.replace("{left}", `${Math.floor(left / 60)}:${String(left % 60).padStart(2, "0")}`)}</span></p>
      <dl className={styles.transferDetails}>{rows.map((row) => <div key={row.name}>
        <dt>{row.label}</dt><dd>{row.value}</dd>
        {row.copy && <button type="button" aria-label={`${m.checkoutCopy} : ${row.label}`} onClick={() => void copy(row.name, row.copy)}>{copied === row.name ? m.checkoutCopied : m.checkoutCopy}</button>}
      </div>)}</dl>
      <p className={styles.transferWarning}>{m.checkoutTransferWarning}</p>
    </>}
    <p role="status">{late ? m.checkoutTransferLate : m.checkoutTransferWaiting}</p>
    <span className="visually-hidden" role="status">{copied && m.checkoutCopied}</span>
    <div className={styles.verificationActions}>
      {late && <button type="button" className={styles.verificationLink} disabled={busy} onClick={onVerify}>{m.checkoutVerifyAgain}</button>}
      <button type="button" className={styles.verificationSecondary} disabled={busy} onClick={onOther}>{m.checkoutTransferOther}</button>
      <small>{m.checkoutTransferOtherNote}</small>
    </div>
    {error && <p role="alert">{error}</p>}
  </section>;
}
