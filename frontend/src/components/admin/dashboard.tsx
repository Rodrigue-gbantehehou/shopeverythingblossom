"use client";

import Link from "next/link";
import Image from "next/image";
import { usePathname, useRouter } from "next/navigation";
import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { resolveProductImage } from "@/lib/catalog";
import { ApiRequestError, useSession } from "@/lib/session";
import type { Tab } from "@/lib/admin-access";
import { DashboardData, Copy, adminDetailPath } from "./shared";

export const orderStatusNames: Record<Locale, Record<string, string>> = {
  en: { pending: "Awaiting payment", processing: "Paid, to prepare", paid_stock_review: "Paid, check stock", paid_refund_due: "Paid twice, refund due", payment_failed: "Payment failed", payment_expired: "Payment expired", shipped: "Shipped", delivered: "Delivered", cancelled: "Cancelled", cancelled_refund_due: "Cancelled, refund due", refunded: "Refunded" },
  fr: { pending: "En attente de paiement", processing: "Payée, à préparer", paid_stock_review: "Payée, vérifier le stock", paid_refund_due: "Payée en double, à rembourser", payment_failed: "Paiement échoué", payment_expired: "Paiement expiré", shipped: "Expédiée", delivered: "Livrée", cancelled: "Annulée", cancelled_refund_due: "Annulée, à rembourser", refunded: "Remboursée" },
};

export function DashboardManager({ data, locale, m, onNavigate, onCreateProduct, onOpenProduct, canManageCatalog, canViewOrders, canOpen }: { canOpen: (tab: Tab) => boolean; data: DashboardData; locale: Locale; m: Copy; onNavigate: (tab: Tab) => void; onCreateProduct: () => void; onOpenProduct: (id: string) => void; canManageCatalog: boolean; canViewOrders: boolean }) {
  const money = (minor: number, currency = "XOF") => {
    const formatter = new Intl.NumberFormat(locale, { style: "currency", currency });
    const digits = formatter.resolvedOptions().maximumFractionDigits ?? 0;
    return formatter.format(minor / (10 ** digits));
  };
  const pathname = usePathname();
  const statusName = (status: string) => orderStatusNames[locale][status] ?? status.replace(/_/g, " ");
  const countOf = (...statuses: string[]) => data.ordersByStatus.filter((row) => statuses.includes(row.status)).reduce((total, row) => total + row.count, 0);
  const periods = data.salesByPeriod;
  const toPrepare = countOf("processing", "paid_stock_review");
  const toRefund = countOf("cancelled_refund_due", "paid_refund_due");
  const lowStock = data.lowStock ?? [];
  const refusedNetworks = data.refusedNetworks ?? [];
  const todo = [
    { key: "payments", count: refusedNetworks.length, title: m.dashRefusedNetworks, hint: m.dashRefusedNetworksHint.replace("{networks}", refusedNetworks.map((name) => name[locale]).join(", ")), go: () => onNavigate("orders"), show: canViewOrders },
    { key: "orders", count: toPrepare, title: m.dashOrdersToPrepare, hint: m.dashOrdersToPrepareHint, go: () => onNavigate("orders"), show: canViewOrders },
    { key: "refunds", count: toRefund, title: m.dashOrdersToRefund, hint: m.dashOrdersToRefundHint, go: () => onNavigate("orders"), show: canViewOrders },
    { key: "contacts", count: data.pending?.contacts ?? 0, title: m.dashNewMessages, hint: m.dashNewMessagesHint, go: () => onNavigate("contacts"), show: canOpen("contacts") },
    { key: "reviews", count: data.pending?.reviews ?? 0, title: m.dashPendingReviews, hint: m.dashPendingReviewsHint, go: () => onNavigate("reviews"), show: canOpen("reviews") },
    { key: "stock", count: lowStock.length, title: m.dashLowStock, hint: m.dashLowStockHint.replace("{threshold}", String(data.lowStockThreshold ?? 5)), go: () => onNavigate("stock"), show: canManageCatalog },
  ].filter((item) => item.show && item.count > 0);

  return <section className="admin-section admin-dashboard dash">

    {periods && <div className="dash-sales">
      {([["today", m.dashSalesToday], ["week", m.dashSalesWeek], ["month", m.dashSalesMonth]] as const).map(([key, label]) => <article key={key} className={`dash-card${key === "today" ? " dash-card-main" : ""}`}>
        <span>{label}</span>
        <strong>{money(periods[key].totalMinor)}</strong>
        <small>{m.dashPaidOrders.replace("{count}", String(periods[key].orderCount))}</small>
      </article>)}
      <article className="dash-card"><span>{m.dashAvgBasket}</span><strong>{money(periods.month.orderCount > 0 ? Math.round(periods.month.totalMinor / periods.month.orderCount) : 0)}</strong><small>{m.dashOnMonth}</small></article>
    </div>}

    {data.dailySales && data.dailySales.length > 0 && <section className="dash-panel" aria-labelledby="dash-chart-title">
      <h2 id="dash-chart-title">{m.dashLast7Days}</h2>
      <div className="dash-chart">{(() => {
        const max = Math.max(1, ...data.dailySales!.map((day) => day.totalMinor));
        return data.dailySales!.map((day, index) => {
          const isToday = index === data.dailySales!.length - 1;
          const label = isToday ? m.dashTodayShort : new Date(`${day.date}T12:00:00`).toLocaleDateString(locale, { weekday: "short" });
          return <div key={day.date} className={`dash-bar${isToday ? " dash-bar-today" : ""}`} title={`${label} · ${money(day.totalMinor)} · ${m.dashPaidOrders.replace("{count}", String(day.orderCount))}`}>
            <span className="dash-bar-value">{day.totalMinor > 0 ? money(day.totalMinor) : ""}</span>
            <i style={{ height: `${Math.max(3, Math.round((day.totalMinor / max) * 100))}%` }} />
            <span>{label}</span>
          </div>;
        });
      })()}</div>
    </section>}

    <section className="dash-panel" aria-labelledby="dash-todo-title">
      <h2 id="dash-todo-title">{m.dashToDo}</h2>
      {todo.length === 0 ? <p className="dash-empty">✓ {m.dashAllDone}</p> : <ul className="dash-todo">
        {todo.map((item) => <li key={item.key}>
          <button type="button" onClick={item.go}>
            <span className="dash-count">{item.count}</span>
            <span className="dash-todo-text"><strong>{item.title}</strong><small>{item.hint}</small></span>
            <span className="dash-open">{m.dashOpen} →</span>
          </button>
        </li>)}
      </ul>}
      {lowStock.length > 0 && canManageCatalog && <ul className="dash-stock">
        {lowStock.map((product) => <li key={product.id}><button type="button" onClick={() => onOpenProduct(product.id)}>
          <span>{product.names[locale] ?? Object.values(product.names)[0] ?? product.slug}</span>
          <span className={product.stockQuantity === 0 ? "dash-badge dash-badge-bad" : "dash-badge dash-badge-warn"}>{product.stockQuantity === 0 ? m.outOfStock : m.dashLeft.replace("{count}", String(product.stockQuantity))}</span>
        </button></li>)}
      </ul>}
    </section>

    <div className="dash-columns">
      {canViewOrders && <section className="dash-panel" aria-labelledby="dash-orders-title">
        <div className="dash-panel-head"><h2 id="dash-orders-title">{m.dashRecentOrders}</h2>{(data.recentOrders?.length ?? 0) > 0 && <button type="button" className="dash-link" onClick={() => onNavigate("orders")}>{m.dashSeeAllOrders}</button>}</div>
        {(data.recentOrders?.length ?? 0) === 0 ? <p className="dash-empty">{m.dashNoOrders}</p> : <ul className="dash-orders">
          {data.recentOrders!.map((order) => <li key={order.id}>
            <span className="dash-order-main"><strong><Link href={adminDetailPath(pathname, "orders", order.id)}>{order.orderNumber}</Link>{order.customerName ? ` · ${order.customerName}` : ""}</strong><small>{new Date(order.createdAt).toLocaleDateString(locale, { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" })}</small></span>
            <span className={`dash-badge dash-status-${order.status}`}>{statusName(order.status)}</span>
            <span className="dash-order-total">{money(order.totalMinor, order.currency)}</span>
          </li>)}
        </ul>}
      </section>}
      <section className="dash-panel" aria-labelledby="dash-best-title">
        <h2 id="dash-best-title">{m.dashBestSellers}</h2>
        {data.bestSellers.length === 0 ? <p className="dash-empty">{m.dashNoOrders}</p> : <ol className="dash-best">
          {data.bestSellers.map((row) => <li key={row.productId ?? row.productName}><span className="dash-best-name"><span className="admin-product-thumb">{row.imagePath ? <img src={resolveProductImage(row.imagePath) ?? undefined} alt="" loading="lazy" /> : <span aria-hidden="true">—</span>}</span>{row.productName}</span><small>{m.dashSold.replace("{count}", String(row.quantitySold))}</small></li>)}
        </ol>}
        <p className="dash-totals"><span>{m.dashCustomers} : <strong>{data.customerCount}</strong></span><span>{m.dashProductsOnline} : <strong>{data.activeProductCount}</strong></span></p>
      </section>
    </div>
  </section>;
}
