"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { useSession } from "@/lib/session";
import styles from "./account-orders-screen.module.css";

type OrderItem = { productName: string; variantLabel: string | null; quantity: number; unitPriceMinor: number; lineTotalMinor: number; currency: string };
type Shipment = { id: string; methodCode: string; carrier: string | null; trackingNumber: string | null; status: string; shippedAt: string | null; deliveredAt: string | null };
type AccountOrder = {
  id: string; orderNumber: string; status: string; currency: string;
  amounts: { subtotalMinor: number; discountMinor: number; shippingMinor: number; totalMinor: number };
  createdAt: string; items: OrderItem[]; shipments: Shipment[];
};

function money(amountMinor: number, currency: string, locale: Locale) {
  const formatter = new Intl.NumberFormat(locale, { style: "currency", currency });
  const fractionDigits = formatter.resolvedOptions().maximumFractionDigits ?? 2;
  return formatter.format(amountMinor / (10 ** fractionDigits));
}

function localizedStatus(status: string, messages: ReturnType<typeof getMessages>) {
  if (status === "pending") return messages.statusPending;
  if (status === "shipped") return messages.statusShipped;
  if (status === "delivered") return messages.statusDelivered;
  return status;
}

function ShipmentUpdates({ shipments, locale, messages }: { shipments: Shipment[]; locale: Locale; messages: ReturnType<typeof getMessages> }) {
  if (!shipments.length) return <p className={styles.muted}>{messages.noShipmentsYet}</p>;
  return <div className={styles.shipments}>{shipments.map((shipment) => <article className={styles.shipment} key={shipment.id}>
    <p><span>{messages.shipmentStatusLabel}</span><strong>{localizedStatus(shipment.status, messages)}</strong></p>
    {shipment.carrier && <p><span>{messages.shipmentCarrierLabel}</span><strong>{shipment.carrier}</strong></p>}
    {shipment.trackingNumber && <p><span>{messages.shipmentTrackingLabel}</span><strong>{shipment.trackingNumber}</strong></p>}
    {(shipment.shippedAt || shipment.deliveredAt) && <p><span>{messages.shipmentUpdatedLabel}</span><strong>{new Intl.DateTimeFormat(locale, { dateStyle: "medium" }).format(new Date(shipment.deliveredAt ?? shipment.shippedAt ?? ""))}</strong></p>}
  </article>)}</div>;
}

export function AccountOrdersScreen({ locale, orderId, embedded = false }: { locale: Locale; orderId?: string; embedded?: boolean }) {
  const messages = getMessages(locale);
  const { isAuthenticated, isRestoring, request } = useSession();
  const [orders, setOrders] = useState<AccountOrder[]>([]);
  const [order, setOrder] = useState<AccountOrder | null>(null);
  const [loading, setLoading] = useState(true);
  const [failed, setFailed] = useState(false);
  const Title = embedded ? "h2" : "h1";

  useEffect(() => {
    if (isRestoring) return;
    if (!isAuthenticated) { setLoading(false); return; }
    let active = true;
    setLoading(true);
    setFailed(false);
    const path = orderId ? `/api/v1/account/orders/${encodeURIComponent(orderId)}` : "/api/v1/account/orders?page=1&size=50";
    void request<AccountOrder | AccountOrder[]>(path, {}, { requiresAuth: true })
      .then((data) => {
        if (!active) return;
        if (Array.isArray(data)) setOrders(data);
        else setOrder(data);
      })
      .catch(() => { if (active) setFailed(true); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [isAuthenticated, isRestoring, orderId, request]);

  const content = <>
    {!embedded && <p className="eyebrow">{messages.account}</p>}
    {orderId && <Link className={styles.backLink} href={`/${locale}/account/orders`}>{messages.backToOrders}</Link>}
    <Title>{orderId ? messages.orderDetailsLabel : messages.ordersPageTitle}</Title>
    <p className={styles.intro}>{messages.ordersPageDescription}</p>
    {loading && <p role="status">{messages.loading}</p>}
    {!loading && failed && <p className={styles.message} role="alert">{messages.ordersLoadFailed}</p>}
    {!loading && !failed && orderId && order && <OrderCard order={order} locale={locale} messages={messages} />}
    {!loading && !failed && !orderId && orders.length === 0 && <p className={styles.message}>{messages.noOrdersYet}</p>}
    {!loading && !failed && !orderId && <div className={styles.orderList}>{orders.map((item) => <OrderCard key={item.id} order={item} locale={locale} messages={messages} href={`/${locale}/account/orders/${encodeURIComponent(item.id)}`} />)}</div>}
  </>;

  if (isRestoring) return <div className={embedded ? styles.embedded : `page-shell ${styles.page}`} aria-busy="true"><p role="status">{messages.loading}</p></div>;
  if (!isAuthenticated) return <div className={embedded ? styles.embedded : `page-shell ${styles.page}`}><div className={styles.message}><h1>{messages.accountLoginRequired}</h1><Link className="button button-primary" href={`/${locale}/account/login`}>{messages.signIn}</Link></div></div>;
  return embedded ? <div className={styles.embedded}>{content}</div> : <main id="main-content" className={`page-shell ${styles.page}`}>{content}</main>;
}

function OrderCard({ order, locale, messages, href }: { order: AccountOrder; locale: Locale; messages: ReturnType<typeof getMessages>; href?: string }) {
  const content = <>
    <header className={styles.orderHeader}>
      <div><p className={styles.label}>{messages.orderNumberLabel}</p><h2>{order.orderNumber}</h2></div>
      <div className={styles.orderMeta}><span className={styles.pill}>{localizedStatus(order.status, messages)}</span><p>{messages.orderPlacedLabel} {new Intl.DateTimeFormat(locale, { dateStyle: "medium" }).format(new Date(order.createdAt))}</p></div>
    </header>
    <section className={styles.items} aria-label={messages.orderItemsLabel}>
      {order.items.map((item, index) => <div className={styles.item} key={`${item.productName}-${index}`}><div><strong>{item.productName}</strong>{item.variantLabel && <span>{item.variantLabel}</span>}<span>{item.quantity} × {money(item.unitPriceMinor, item.currency, locale)}</span></div><strong>{money(item.lineTotalMinor, item.currency, locale)}</strong></div>)}
    </section>
    <dl className={styles.amounts}>
      <div><dt>{messages.orderSubtotalLabel}</dt><dd>{money(order.amounts.subtotalMinor, order.currency, locale)}</dd></div>
      {order.amounts.discountMinor > 0 && <div><dt>{messages.orderDiscountLabel}</dt><dd>−{money(order.amounts.discountMinor, order.currency, locale)}</dd></div>}
      <div><dt>{messages.orderShippingLabel}</dt><dd>{order.amounts.shippingMinor > 0 ? money(order.amounts.shippingMinor, order.currency, locale) : messages.checkoutShippingManualNote}</dd></div>
      <div className={styles.total}><dt>{messages.orderTotalLabel}</dt><dd>{money(order.amounts.totalMinor, order.currency, locale)}</dd></div>
    </dl>
    <section className={styles.shipmentSection}><h3>{messages.orderShipmentsLabel}</h3><ShipmentUpdates shipments={order.shipments} locale={locale} messages={messages} /></section>
  </>;
  return <article className={styles.orderCard}>{href ? <Link className={styles.orderLink} href={href} aria-label={`${messages.orderDetailsLabel} ${order.orderNumber}`}>{content}</Link> : content}</article>;
}
