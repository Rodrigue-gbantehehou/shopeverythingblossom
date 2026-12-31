"use client";

import { useRef, useState, type FormEvent } from "react";
import { formatPrice } from "@/lib/catalog";
import type { Locale } from "@/lib/i18n";
import { ApiRequestError, useSession } from "@/lib/session";
import { AdminDetailCard } from "./detail-page";
import type { Copy, Order, OrderPayment } from "./shared";

const refundMethods = ["mobile_money", "bank_transfer", "cash", "other"] as const;

export function refundMethodName(method: string, m: Copy): string {
  return ({ mobile_money: m.refundByMobileMoney, bank_transfer: m.refundByBank, cash: m.refundByCash, other: m.refundByOther } as Record<string, string>)[method] ?? method;
}

function errorText(reason: unknown, m: Copy): string {
  if (!(reason instanceof ApiRequestError)) return m.requestFailed;
  if (reason.status === 403) return m.permissionRequired;
  return ({
    order_now_paid: m.orderNowPaid, order_changed: m.orderChanged, order_not_cancellable: m.orderChanged, order_shipped: m.orderAlreadyShipped, payment_unreadable: m.orderPaymentUnreadable, order_busy: m.orderBusy,
    already_refunded: m.refundAlreadyRecorded, refund_not_due: m.orderChanged, refund_amount_invalid: m.refundAmountInvalid, refund_date_invalid: m.refundDateInvalid,
  } as Record<string, string>)[reason.code ?? ""] ?? m.requestFailed;
}

/** One request at a time, even on a double click. After a refusal the order is read again: it may have changed. */
function useOrderAction(order: Order, m: Copy, onUpdated: (order: Order) => void, reload: () => Promise<Order | null>) {
  const { request } = useSession();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const running = useRef(false);
  async function run(path: string, body: object): Promise<boolean> {
    if (running.current) return false;
    running.current = true;
    setBusy(true);
    setError("");
    try {
      onUpdated(await request<Order>(`/api/v1/admin/orders/${encodeURIComponent(order.id)}/${path}`, { method: "POST", body: JSON.stringify(body) }, { requiresAuth: true }));
      return true;
    } catch (reason) {
      setError(errorText(reason, m));
      if (reason instanceof ApiRequestError && reason.status === 409) await reload();
      return false;
    } finally {
      running.current = false;
      setBusy(false);
    }
  }
  return { busy, error, run };
}

type ActionProps = { order: Order; m: Copy; onUpdated: (order: Order) => void; reload: () => Promise<Order | null> };

export function CancelOrder({ order, m, onUpdated, reload }: ActionProps) {
  const { busy, error, run } = useOrderAction(order, m, onUpdated, reload);
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState("");
  // Nothing left to do, but the explanation of a refusal stays readable.
  if (!order.canCancel) return error ? <p role="alert" className="form-status">{error}</p> : null;
  const paid = order.status !== "pending";

  async function submit(event: FormEvent) {
    event.preventDefault();
    // Closed after a refusal too: the order may have changed, so the decision is taken again.
    await run("cancellation", { reason: reason.trim(), expectedStatus: order.status });
    setOpen(false);
  }

  return <AdminDetailCard title={m.cancelOrder}>
    {error && <p role="alert" className="form-status">{error}</p>}
    {!open ? <><p>{paid ? m.cancelOrderPaidIntro : m.cancelOrderUnpaidIntro}</p><button type="button" className="button button-secondary" onClick={() => setOpen(true)}>{m.cancelOrder}</button></>
      : <form className="admin-form order-action-form" onSubmit={submit}>
        <p><strong>{m.cancelOrderQuestion.replace("{number}", order.orderNumber)}</strong></p>
        <p>{paid ? m.cancelOrderPaidEffect : m.cancelOrderUnpaidEffect}</p>
        <label className="field-label"><span>{m.cancelOrderReason}</span><textarea required maxLength={300} rows={3} autoFocus value={reason} onChange={(event) => setReason(event.target.value)} /></label>
        <div className="order-action-buttons"><button className="button button-primary" disabled={busy || reason.trim() === ""}>{busy ? m.loading : m.cancelOrderConfirm}</button><button type="button" className="button button-secondary" disabled={busy} onClick={() => setOpen(false)}>{m.cancelOrderKeep}</button></div>
      </form>}
  </AdminDetailCard>;
}

export function RefundPayment({ order, payment, locale, canManage, m, onUpdated, reload }: ActionProps & { payment: OrderPayment; locale: Locale; canManage: boolean }) {
  const { busy, error, run } = useOrderAction(order, m, onUpdated, reload);
  const digits = new Intl.NumberFormat("en", { style: "currency", currency: payment.currency }).resolvedOptions().maximumFractionDigits ?? 0;
  // The amount received is not known when it differs from the expected one.
  const [amount, setAmount] = useState(payment.status === "paid" ? String(payment.chargedMinor / 10 ** digits) : "");
  const today = new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Porto-Novo", year: "numeric", month: "2-digit", day: "2-digit" }).format(new Date());
  const [refundedOn, setRefundedOn] = useState(today);
  const [method, setMethod] = useState("");
  const [reference, setReference] = useState("");

  function submit(event: FormEvent) {
    event.preventDefault();
    void run("refunds", { paymentId: payment.id, amountMinor: Math.round(Number(amount) * 10 ** digits), refundedOn, method, reference: reference.trim() || null });
  }

  return <AdminDetailCard title={m.refundTitle}>
    <p>{(payment.status === "paid" ? m.refundIntro : m.refundIntroOtherAmount).replace("{amount}", formatPrice(payment.chargedMinor, payment.currency, locale)).replace("{reference}", payment.reference ?? "—")}</p>
    <p role="note" className="form-status">{m.refundByYourself}</p>
    {error && <p role="alert" className="form-status">{error}</p>}
    {canManage && <form className="admin-form order-action-form" onSubmit={submit}>
      <div className="form-grid">
        <label className="field-label"><span>{m.refundAmount.replace("{currency}", payment.currency === "XOF" ? "F CFA" : payment.currency)}</span><input required type="number" min={1 / 10 ** digits} max={payment.status === "paid" ? payment.chargedMinor / 10 ** digits : undefined} step={1 / 10 ** digits} value={amount} onChange={(event) => setAmount(event.target.value)} /></label>
        <label className="field-label"><span>{m.refundDate}</span><input required type="date" max={today} value={refundedOn} onChange={(event) => setRefundedOn(event.target.value)} /></label>
        <label className="field-label"><span>{m.refundMethod}</span><select required value={method} onChange={(event) => setMethod(event.target.value)}><option value="" disabled>{m.refundChoose}</option>{refundMethods.map((name) => <option key={name} value={name}>{refundMethodName(name, m)}</option>)}</select></label>
        <label className="field-label"><span>{method === "cash" ? m.refundReferenceOptional : m.refundReference}</span><input required={method !== "cash"} maxLength={120} value={reference} onChange={(event) => setReference(event.target.value)} /></label>
      </div>
      <button className="button button-primary" disabled={busy}>{busy ? m.loading : m.refundConfirm}</button>
    </form>}
  </AdminDetailCard>;
}
