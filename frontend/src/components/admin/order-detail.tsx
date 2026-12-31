"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import type { Locale } from "@/lib/i18n";
import { availablePaymentMethods } from "@/lib/payment-methods";
import { ApiRequestError, useSession } from "@/lib/session";
import { orderStatusNames } from "./dashboard";
import { AdminDetailCard, AdminDetailPage } from "./detail-page";
import { ShipmentManager } from "./sales";
import type { Copy, Order, OrderPayment } from "./shared";

type HistoryEntry = NonNullable<Order["statusHistory"]>[number];

const paymentBadge: Record<string, string> = { pending: "pending", paid: "delivered", failed: "payment_failed", expired: "payment_expired" };
const shippableStatuses = ["processing", "paid_stock_review", "shipped", "delivered"];

/** The API stores technical notes: known ones get a clear label, any other note is shown as written. */
function historyLabel(entry: HistoryEntry, locale: Locale, m: Copy): { label: string; note: string | null } {
  const note = entry.note ?? "";
  const label = orderStatusNames[locale][entry.status] ?? entry.status;
  if (note.startsWith("The customer reported")) return { label: m.orderEventReportedCancelled, note: null };
  if (note.startsWith("Awaiting verified payment") || note.startsWith("En attente de la vérification")) return { label: m.orderEventCreated, note: null };
  if (note.startsWith("Replaced by a new attempt")) return { label: m.orderEventReplaced, note: null };
  if (note.startsWith("Payment request was not accepted")) return { label: m.orderEventRefused, note: null };
  const duplicate = /already paid with order (\S+?)\. /.exec(note);
  if (duplicate) return { label: m.orderEventDuplicate.replace("{order}", duplicate[1]), note: null };
  if (/^Payment (verified by provider webhook|attempt (failed|expired))\.$/.test(note)) return { label, note: null };
  return { label, note: entry.note };
}

export function OrderDetailPage({ id, locale, m, backHref, canManage }: { id: string; locale: Locale; m: Copy; backHref: string; canManage: boolean }) {
  const { request } = useSession();
  const [order, setOrder] = useState<Order | null>(null);
  const [error, setError] = useState("");
  const fetchOrder = useCallback(() => request<Order>(`/api/v1/admin/orders/${encodeURIComponent(id)}`, {}, { requiresAuth: true }), [id, request]);
  const describe = useCallback((reason: unknown) => reason instanceof ApiRequestError && reason.status === 404 ? m.orderNotFound : reason instanceof ApiRequestError && reason.status === 403 ? m.permissionRequired : m.requestFailed, [m]);

  useEffect(() => {
    let current = true;
    fetchOrder().then((result) => { if (current) setOrder(result); }).catch((reason) => { if (current) setError(describe(reason)); });
    return () => { current = false; };
  }, [describe, fetchOrder]);

  async function retry() {
    setError("");
    try { setOrder(await fetchOrder()); } catch (reason) { setError(describe(reason)); }
  }

  if (!order) return <article className="admin-detail">
    <Link className="admin-form-return" href={backHref}>{m.orderBackToList}</Link>
    {error ? <section className="admin-card" role="alert"><p>{error}</p><button type="button" className="button button-secondary" onClick={() => void retry()}>{m.retry}</button></section> : <p role="status">{m.loading}</p>}
  </article>;

  const money = (minor: number, currency: string) => { const format = new Intl.NumberFormat(locale, { style: "currency", currency }); return format.format(minor / (10 ** (format.resolvedOptions().maximumFractionDigits ?? 2))); };
  const date = (value: string) => new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short" }).format(new Date(value));
  const paymentStatus = (payment: OrderPayment) => ({ pending: m.orderPaymentPending, paid: m.orderPaymentPaid, failed: m.orderPaymentFailed, expired: m.orderPaymentExpired })[payment.status] ?? payment.status;
  const address = order.shippingAddress;
  const payments = order.payments ?? [];
  // Entries of the same second keep "created" first.
  const history = [...(order.statusHistory ?? [])].sort((a, b) => Date.parse(a.createdAt) - Date.parse(b.createdAt) || Number(b.status === "pending") - Number(a.status === "pending"));

  return <AdminDetailPage backHref={backHref} backLabel={m.orderBackToList} title={m.orderPageTitle.replace("{number}", order.orderNumber)} amount={money(order.totalMinor, order.currency)}
    meta={<><span className={`dash-badge dash-status-${order.status}`}>{orderStatusNames[locale][order.status] ?? order.status}</span><p>{m.orderPlacedOn.replace("{date}", date(order.createdAt))}</p></>}
    side={<>
      <AdminDetailCard title={m.orderCustomerAndDelivery}><dl>
        {address && <><dt>{m.orderCustomer}</dt><dd>{address.recipientName}</dd><dt>{m.phone}</dt><dd><a href={`tel:${address.phone.replace(/\s/g, "")}`}>{address.phone}</a></dd></>}
        {order.email && <><dt>{m.email}</dt><dd><a href={`mailto:${order.email}`}>{order.email}</a></dd></>}
        {address && <><dt>{m.orderShipTo}</dt><dd>{[address.addressLine1, address.addressLine2, address.postalCode, address.city, address.region, address.countryCode].filter(Boolean).join(", ")}</dd></>}
      </dl></AdminDetailCard>
      <AdminDetailCard title={m.orderPaymentTitle}>
        {payments.length === 0 && <p>{m.orderNoPayment}</p>}
        {payments.map((payment) => <dl className="admin-detail-attempt" key={payment.id}>
          <dt>{m.orderStatus}</dt><dd><span className={`dash-badge dash-status-${paymentBadge[payment.status] ?? ""}`}>{paymentStatus(payment)}</span></dd>
          <dt>{m.createdAt}</dt><dd>{date(payment.createdAt)}</dd>
          {payment.channel && <><dt>{m.orderPaymentNetwork}</dt><dd>{availablePaymentMethods([payment.channel])[0]?.name ?? payment.channel}</dd></>}
          <dt>{payment.provider === "feexpay" ? m.orderPaymentReference : m.orderPaymentProviderReference}</dt><dd>{payment.reference ?? "—"}</dd>
        </dl>)}
      </AdminDetailCard>
      <AdminDetailCard title={m.orderHistoryTitle}><ol className="admin-detail-history">{history.map((entry, index) => { const { label, note } = historyLabel(entry, locale, m); return <li key={`${entry.createdAt}-${index}`}>{label}{note && <p>{note}</p>}<time dateTime={entry.createdAt}>{date(entry.createdAt)}</time></li>; })}</ol></AdminDetailCard>
    </>}>
    {order.status === "paid_refund_due" && <p role="note" className="form-status">{m.orderRefundNotice}</p>}
    <AdminDetailCard title={m.orderItems}>
      {order.items?.length ? <ul className="admin-detail-lines">{order.items.map((item, index) => <li key={`${item.productId ?? "line"}-${index}`}><span>{item.productName}<small>{m.quantity}: {item.quantity} · {m.orderUnitPrice}: {money(item.unitPriceMinor, item.currency)}</small></span><b>{money(item.lineTotalMinor, item.currency)}</b></li>)}</ul> : <p>{m.noOrderItems}</p>}
      <dl className="admin-detail-totals">
        <dt>{m.subtotal}</dt><dd>{money(order.subtotalMinor, order.currency)}</dd>
        {order.discountMinor > 0 && <><dt>{m.discount}</dt><dd>-{money(order.discountMinor, order.currency)}</dd></>}
        <dt>{m.shipping}</dt><dd>{order.shippingMinor > 0 ? money(order.shippingMinor, order.currency) : m.orderDeliveryToAgree}</dd>
        <dt className="is-total">{m.orderTotal}</dt><dd className="is-total">{money(order.totalMinor, order.currency)}</dd>
      </dl>
    </AdminDetailCard>
    <ShipmentManager order={order} locale={locale} m={m} canManage={canManage} canCreate={shippableStatuses.includes(order.status)} />
  </AdminDetailPage>;
}
