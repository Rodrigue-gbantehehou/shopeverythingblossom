"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import type { Locale } from "@/lib/i18n";
import { getAccessMessages } from "@/lib/access-messages";
import { ApiRequestError, useSession } from "@/lib/session";
import { orderStatusNames } from "./dashboard";
import { AdminDetailCard, AdminDetailPage, AdminDetailPending, useAdminRecord } from "./detail-page";
import { adminDetailPath, recordList, type ContactRecord, type Copy, type Customer, type Order, type ReviewRecord } from "./shared";

type DetailProps<T> = { id: string; locale: Locale; m: Copy; backHref: string; canManage: boolean; onUpdated: (record: T) => void };

const pageSize = 20;
const formatDate = (value: string, locale: Locale) => new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short" }).format(new Date(value));

/** Sends one change, then updates the page and the list behind it. */
function useRecordUpdate<T>(path: string, state: ReturnType<typeof useAdminRecord<T>>, onUpdated: (record: T) => void) {
  const { request } = useSession();
  const [busy, setBusy] = useState(false);
  const texts = getAccessMessages(usePathname().startsWith("/fr") ? "fr" : "en");
  const { setRecord, setError, describe } = state;
  async function update(record: T, change: Partial<T>) {
    setBusy(true); setError("");
    try {
      await request(path, { method: "PUT", body: JSON.stringify(change) }, { requiresAuth: true });
      const updated = { ...record, ...change };
      setRecord(updated); onUpdated(updated);
    } catch (reason) { setError((reason instanceof ApiRequestError && texts.errors[reason.code ?? ""]) || describe(reason)); } finally { setBusy(false); }
  }
  return { busy, update };
}

function CustomerOrders({ customerId, locale, m }: { customerId: string; locale: Locale; m: Copy }) {
  const { request } = useSession();
  const pathname = usePathname();
  const [orders, setOrders] = useState<Order[]>([]);
  const [page, setPage] = useState(0);
  const [hasMore, setHasMore] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const fetchPage = useCallback(async (next: number) => recordList(await request<Order[] | { items: Order[] }>(`/api/v1/admin/customers/${encodeURIComponent(customerId)}/orders?page=${next}&size=${pageSize}`, {}, { requiresAuth: true })), [customerId, request]);

  useEffect(() => {
    let current = true;
    fetchPage(1).then((rows) => { if (current) { setOrders(rows); setPage(1); setHasMore(rows.length === pageSize); } }).catch(() => { if (current) setError(m.requestFailed); }).finally(() => { if (current) setLoading(false); });
    return () => { current = false; };
  }, [fetchPage, m.requestFailed]);

  async function loadNext() {
    setLoading(true); setError("");
    try { const rows = await fetchPage(page + 1); setOrders((existing) => [...existing, ...rows]); setPage(page + 1); setHasMore(rows.length === pageSize); } catch { setError(m.requestFailed); } finally { setLoading(false); }
  }

  const money = (order: Order) => { const format = new Intl.NumberFormat(locale, { style: "currency", currency: order.currency }); return format.format(order.totalMinor / (10 ** (format.resolvedOptions().maximumFractionDigits ?? 2))); };
  return <AdminDetailCard title={m.customerOrders}>
    {orders.length > 0 && <ul className="admin-detail-lines">{orders.map((order) => <li key={order.id}><span><Link href={adminDetailPath(pathname, "orders", order.id)}>{order.orderNumber}</Link><small>{formatDate(order.createdAt, locale)}</small></span><span className={`dash-badge dash-status-${order.status}`}>{orderStatusNames[locale][order.status] ?? order.status}</span><b>{money(order)}</b></li>)}</ul>}
    {error && <p role="alert" className="form-status">{error}</p>}
    {loading ? <p role="status">{m.loading}</p> : !error && orders.length === 0 && <p>{m.noCustomerOrders}</p>}
    {!loading && (hasMore || (error !== "" && page === 0)) && <button type="button" className="button button-secondary" onClick={() => void loadNext()}>{page === 0 ? m.retry : m.loadMoreCustomerOrders}</button>}
  </AdminDetailCard>;
}

export function CustomerDetailPage({ id, locale, m, backHref, canManage, canReadOrders, onUpdated }: DetailProps<Customer> & { canReadOrders: boolean }) {
  const path = `/api/v1/admin/customers/${encodeURIComponent(id)}`;
  const state = useAdminRecord<Customer>(path, m);
  const { busy, update } = useRecordUpdate(path, state, onUpdated);
  const customer = state.record;
  if (!customer) return <AdminDetailPending backHref={backHref} error={state.error} retry={() => void state.reload()} m={m} />;
  return <AdminDetailPage backHref={backHref} m={m} error={state.error} title={customer.email} meta={<span className={`dash-badge ${customer.active ? "dash-status-delivered" : "dash-status-cancelled"}`}>{customer.active ? m.active : m.inactive}</span>}
    side={<AdminDetailCard title={m.customerDetails}>
      <dl><dt>{m.email}</dt><dd><a href={`mailto:${customer.email}`}>{customer.email}</a></dd><dt>{m.emailVerified}</dt><dd>{customer.emailVerified ? m.verified : m.unverified}</dd><dt>{m.createdAt}</dt><dd>{formatDate(customer.createdAt, locale)}</dd></dl>
      {canManage && <button type="button" className="button button-secondary admin-detail-action" disabled={busy} onClick={() => void update(customer, { active: !customer.active })}>{customer.active ? m.deactivateCustomer : m.activateCustomer}</button>}
    </AdminDetailCard>}>
    {canReadOrders ? <CustomerOrders customerId={id} locale={locale} m={m} /> : <AdminDetailCard title={m.customerOrders}><p>{m.permissionRequired}</p></AdminDetailCard>}
  </AdminDetailPage>;
}

function StatusField({ value, options, canManage, busy, change, m }: { value: string; options: [string, string][]; canManage: boolean; busy: boolean; change: (value: string) => void; m: Copy }) {
  if (!canManage) return <p>{options.find(([key]) => key === value)?.[1] ?? value}</p>;
  return <select className="admin-detail-select" aria-label={m.adminStatus} value={value} disabled={busy} onChange={(event) => change(event.target.value)}>{options.map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select>;
}

export function ContactDetailPage({ id, locale, m, backHref, canManage, onUpdated }: DetailProps<ContactRecord>) {
  const path = `/api/v1/admin/contact-messages/${encodeURIComponent(id)}`;
  const state = useAdminRecord<ContactRecord>(path, m);
  const { busy, update } = useRecordUpdate(path, state, onUpdated);
  const contact = state.record;
  if (!contact) return <AdminDetailPending backHref={backHref} error={state.error} retry={() => void state.reload()} m={m} />;
  return <AdminDetailPage backHref={backHref} m={m} error={state.error} title={contact.subject} meta={<p>{formatDate(contact.createdAt, locale)}</p>}
    side={<>
      <AdminDetailCard title={m.orderCustomer}><dl><dt>{m.contactName}</dt><dd>{contact.name}</dd><dt>{m.email}</dt><dd><a href={`mailto:${contact.email}`}>{contact.email}</a></dd><dt>{m.language}</dt><dd>{contact.locale.toUpperCase()}</dd></dl></AdminDetailCard>
      <AdminDetailCard title={m.adminStatus}><StatusField m={m} value={contact.status} canManage={canManage} busy={busy} change={(status) => void update(contact, { status })} options={[["new", m.messageStatusNew], ["read", m.messageStatusRead], ["closed", m.messageStatusClosed]]} /></AdminDetailCard>
    </>}>
    <AdminDetailCard title={m.message}><p className="admin-detail-text">{contact.message}</p></AdminDetailCard>
  </AdminDetailPage>;
}

export function ReviewDetailPage({ id, locale, m, backHref, canManage, onUpdated }: DetailProps<ReviewRecord>) {
  const path = `/api/v1/admin/reviews/${encodeURIComponent(id)}`;
  const state = useAdminRecord<ReviewRecord>(path, m);
  const { busy, update } = useRecordUpdate(path, state, onUpdated);
  const review = state.record;
  if (!review) return <AdminDetailPending backHref={backHref} error={state.error} retry={() => void state.reload()} m={m} />;
  const product = review.productNames?.[locale] ?? Object.values(review.productNames ?? {})[0] ?? "—";
  return <AdminDetailPage backHref={backHref} m={m} error={state.error} title={review.title || m.reviewContent} meta={<p>{formatDate(review.createdAt, locale)}</p>} amount={`${review.rating} / 5`}
    side={<>
      <AdminDetailCard title={m.adminStatus}><StatusField m={m} value={review.status} canManage={canManage} busy={busy} change={(status) => void update(review, { status })} options={[["pending", m.reviewStatusPending], ["approved", m.reviewStatusApproved], ["rejected", m.reviewStatusRejected]]} /></AdminDetailCard>
      <AdminDetailCard title={m.product}><dl><dt>{m.product}</dt><dd>{product}</dd><dt>{m.language}</dt><dd>{review.locale.toUpperCase()}</dd></dl></AdminDetailCard>
    </>}>
    <AdminDetailCard title={m.reviewContent}><p className="admin-detail-text">{review.content}</p></AdminDetailCard>
  </AdminDetailPage>;
}
