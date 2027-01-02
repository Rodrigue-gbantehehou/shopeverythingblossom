"use client";

import { formatPrice } from "@/lib/catalog";
import type { Locale } from "@/lib/i18n";
import { storeEvent } from "@/lib/order-events";
import { orderStatusNames } from "./dashboard";
import { AdminDetailCard, AdminDetailPage, AdminDetailPending, useAdminRecord } from "./detail-page";
import { CancelOrder, refundMethodName, RefundPayment } from "./order-actions";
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
  // FeexPay's own words follow the first sentence.
  const reason = /\. (HTTP \d+.*)$/.exec(note)?.[1];
  const answer = reason ? m.orderEventAnswer.replace("{answer}", reason) : null;
  if (note.startsWith("Payment request was not accepted")) return { label: m.orderEventRefused, note: answer };
  if (note.startsWith("FeexPay answered that this network")) return { label: m.orderEventNetworkClosed, note: [m.orderEventNetworkClosedNote, answer].filter(Boolean).join(" ") };
  if (note.startsWith("The customer tried to pay this order again")) {
    const change = /: (\d+) F CFA instead of (\d+) F CFA/.exec(note);
    return { label: m.orderEventRetried, note: change ? m.orderEventRetriedTotal.replace("{new}", formatPrice(Number(change[1]), "XOF", locale)).replace("{old}", formatPrice(Number(change[2]), "XOF", locale)) : null };
  }
  if (note.startsWith("Second payment received for this order")) return { label: m.orderEventSecondPayment, note: m.orderSecondPaymentNotice.replace("{reference}", /\((.+?)\)/.exec(note)?.[1] ?? "") };
  if (note.includes("This earlier attempt was paid at its own price")) return { label, note: m.orderEventOldPrice };
  const event = storeEvent(note, m);
  if (event) return event;
  const mismatch = /^FeexPay reports a payment of (.+?) instead of (.+?)\. /.exec(note);
  if (mismatch) return { label: m.orderEventMismatch, note: m.orderEventMismatchNote.replace("{received}", mismatch[1]).replace("{expected}", mismatch[2]) };
  const duplicate = /already paid with order (\S+?)\. /.exec(note);
  if (duplicate) return { label: m.orderEventDuplicate.replace("{order}", duplicate[1]), note: null };
  if (/^Payment (verified by provider webhook|attempt (failed|expired))\.$/.test(note) || note === "Shipment status updated by the store.") return { label, note: null };
  return { label, note: entry.note };
}

export function OrderDetailPage({ id, locale, m, backHref, canManage, onUpdated }: { id: string; locale: Locale; m: Copy; backHref: string; canManage: boolean; onUpdated: (order: Order) => void }) {
  const { record: order, setRecord, error, reload } = useAdminRecord<Order>(`/api/v1/admin/orders/${encodeURIComponent(id)}`, m);

  if (!order) return <AdminDetailPending backHref={backHref} error={error} retry={() => void reload()} m={m} />;

  const money = (minor: number, currency: string) => formatPrice(minor, currency, locale);
  const date = (value: string) => new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short" }).format(new Date(value));
  const paymentStatus = (payment: OrderPayment) => ({ pending: m.orderPaymentPending, paid: m.orderPaymentPaid, failed: m.orderPaymentFailed, expired: m.orderPaymentExpired })[payment.status] ?? payment.status;
  const updated = (record: Order) => { setRecord(record); onUpdated(record); };
  const refresh = async () => { const record = await reload(); if (record) onUpdated(record); return record; };
  const address = order.shippingAddress;
  const payments = order.payments ?? [];
  // Entries of the same second keep "created" first.
  const history = [...(order.statusHistory ?? [])].sort((a, b) => Date.parse(a.createdAt) - Date.parse(b.createdAt) || Number(b.status === "pending") - Number(a.status === "pending"));

  return <AdminDetailPage backHref={backHref} m={m} error={error} title={m.orderPageTitle.replace("{number}", order.orderNumber)} amount={money(order.totalMinor, order.currency)}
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
          {payment.channel && <><dt>{m.orderPaymentNetwork}</dt><dd>{payment.channelName?.[locale] ?? payment.channel}</dd></>}
          {payment.currency === "NGN" && <><dt>{payment.status === "paid" ? m.orderPaymentNaira : m.orderPaymentNairaDue}</dt><dd>{money(payment.chargedMinor, payment.currency)}</dd>
            {payment.ngnPerThousandXof && <><dt>{m.orderPaymentRate}</dt><dd>{m.orderPaymentRateValue.replace("{rate}", money(Math.round(Number(payment.ngnPerThousandXof) * 100), "NGN")).replace("{date}", payment.rateDate ? new Intl.DateTimeFormat(locale, { dateStyle: "medium" }).format(new Date(payment.rateDate)) : "—")}</dd></>}</>}
          <dt>{payment.provider === "feexpay" ? m.orderPaymentReference : m.orderPaymentProviderReference}</dt><dd>{payment.reference ?? "—"}</dd>
          {payment.refundDue && <><dt>{m.refundLabel}</dt><dd><span className="dash-badge dash-badge-warn">{m.refundDueBadge}</span></dd></>}
          {payment.refund && <><dt>{m.refundLabel}</dt><dd>{m.refundDone.replace("{amount}", money(payment.refund.amountMinor, payment.refund.currency)).replace("{date}", new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeZone: "UTC" }).format(new Date(payment.refund.refundedOn))).replace("{method}", refundMethodName(payment.refund.method, m))}{payment.refund.reference && <> · {payment.refund.reference}</>}</dd></>}
        </dl>)}
      </AdminDetailCard>
      <AdminDetailCard title={m.orderHistoryTitle}><ol className="admin-detail-history">{history.map((entry, index) => { const { label, note } = historyLabel(entry, locale, m); return <li key={`${entry.createdAt}-${index}`}>{label}{note && <p>{note}</p>}<time dateTime={entry.createdAt}>{date(entry.createdAt)}</time></li>; })}</ol></AdminDetailCard>
    </>}>
    {payments.filter((payment) => payment.refundDue && payment.failureCode === "refund_due" && !["cancelled_refund_due", "paid_refund_due"].includes(order.status)).map((payment) => <p role="note" className="form-status" key={payment.id}>{m.orderSecondPaymentNotice.replace("{reference}", payment.reference ?? "")}</p>)}
    {order.status === "paid_refund_due" && <p role="note" className="form-status">{m.orderRefundNotice}</p>}
    {order.status === "cancelled_refund_due" && <p role="note" className="form-status">{m.orderCancelledRefundNotice}</p>}
    {payments.filter((payment) => payment.refundDue).map((payment) => <RefundPayment key={payment.id} order={order} payment={payment} locale={locale} canManage={canManage} m={m} onUpdated={updated} reload={refresh} />)}
    <AdminDetailCard title={m.orderItems}>
      {order.items?.length ? <ul className="admin-detail-lines">{order.items.map((item, index) => <li key={`${item.productId ?? "line"}-${index}`}><span>{item.productName}<small>{m.quantity}: {item.quantity} · {m.orderUnitPrice}: {money(item.unitPriceMinor, item.currency)}</small></span><b>{money(item.lineTotalMinor, item.currency)}</b></li>)}</ul> : <p>{m.noOrderItems}</p>}
      <dl className="admin-detail-totals">
        <dt>{m.subtotal}</dt><dd>{money(order.subtotalMinor, order.currency)}</dd>
        {order.discountMinor > 0 && <><dt>{m.discount}</dt><dd>-{money(order.discountMinor, order.currency)}</dd></>}
        <dt>{m.shipping}</dt><dd>{order.shippingMinor > 0 ? money(order.shippingMinor, order.currency) : m.orderDeliveryToAgree}</dd>
        <dt className="is-total">{m.orderTotal}</dt><dd className="is-total">{money(order.totalMinor, order.currency)}</dd>
      </dl>
    </AdminDetailCard>
    <ShipmentManager order={order} locale={locale} m={m} canManage={canManage} canCreate={shippableStatuses.includes(order.status)} onChanged={() => void refresh()} />
    {canManage && <CancelOrder order={order} m={m} onUpdated={updated} reload={refresh} />}
  </AdminDetailPage>;
}
