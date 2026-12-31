"use client";

import Link from "next/link";
import { useCallback, useEffect, useState, type ReactNode } from "react";
import { ApiRequestError, useSession } from "@/lib/session";
import type { Copy } from "./shared";

/** Loads one admin record. `reload` keeps the current record on screen while it refreshes. */
export function useAdminRecord<T>(path: string, m: Copy) {
  const { request } = useSession();
  const [record, setRecord] = useState<T | null>(null);
  const [error, setError] = useState("");
  const fetchRecord = useCallback(() => request<T>(path, {}, { requiresAuth: true }), [path, request]);
  const describe = useCallback((reason: unknown) => reason instanceof ApiRequestError && reason.status === 404 ? m.adminRecordNotFound : reason instanceof ApiRequestError && reason.status === 403 ? m.permissionRequired : m.requestFailed, [m]);

  useEffect(() => {
    let current = true;
    fetchRecord().then((result) => { if (current) setRecord(result); }).catch((reason) => { if (current) setError(describe(reason)); });
    return () => { current = false; };
  }, [describe, fetchRecord]);

  const reload = useCallback(async (): Promise<T | null> => {
    setError("");
    try { const result = await fetchRecord(); setRecord(result); return result; } catch (reason) { setError(describe(reason)); return null; }
  }, [describe, fetchRecord]);

  return { record, setRecord, error, setError, describe, reload };
}

/** Shown until the record is loaded, or when it cannot be. */
export function AdminDetailPending({ backHref, error, retry, m }: { backHref: string; error: string; retry: () => void; m: Copy }) {
  return <article className="admin-detail">
    <Link className="admin-form-return" href={backHref}>{m.adminBackToList}</Link>
    {error ? <section className="admin-card" role="alert"><p>{error}</p><button type="button" className="button button-secondary" onClick={retry}>{m.retry}</button></section> : <p role="status">{m.loading}</p>}
  </article>;
}

/** Read-only page of one admin record: back link, title, main column and side column. */
export function AdminDetailPage({ backHref, title, meta, amount, error, children, side, m }: { backHref: string; title: string; meta: ReactNode; amount?: string; error?: string; children: ReactNode; side: ReactNode; m: Copy }) {
  return <article className="admin-detail">
    <Link className="admin-form-return" href={backHref}>{m.adminBackToList}</Link>
    <header className="admin-detail-head">
      <div><h1>{title}</h1><div className="admin-detail-meta">{meta}</div></div>
      {amount && <strong className="admin-detail-amount">{amount}</strong>}
    </header>
    {error && <p role="alert" className="form-status">{error}</p>}
    <div className="admin-detail-grid"><div className="admin-detail-column">{children}</div><div className="admin-detail-column">{side}</div></div>
  </article>;
}

export function AdminDetailCard({ title, children }: { title: string; children: ReactNode }) {
  return <section className="admin-card"><h3>{title}</h3>{children}</section>;
}
