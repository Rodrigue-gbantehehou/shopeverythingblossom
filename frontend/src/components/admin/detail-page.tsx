"use client";

import Link from "next/link";
import type { ReactNode } from "react";

/** Read-only page of one admin record: back link, title, main column and side column. */
export function AdminDetailPage({ backHref, backLabel, title, meta, amount, children, side }: { backHref: string; backLabel: string; title: string; meta: ReactNode; amount?: string; children: ReactNode; side: ReactNode }) {
  return <article className="admin-detail">
    <Link className="admin-form-return" href={backHref}>{backLabel}</Link>
    <header className="admin-detail-head">
      <div><h1>{title}</h1><div className="admin-detail-meta">{meta}</div></div>
      {amount && <strong className="admin-detail-amount">{amount}</strong>}
    </header>
    <div className="admin-detail-grid"><div className="admin-detail-column">{children}</div><div className="admin-detail-column">{side}</div></div>
  </article>;
}

export function AdminDetailCard({ title, children }: { title: string; children: ReactNode }) {
  return <section className="admin-card"><h3>{title}</h3>{children}</section>;
}
