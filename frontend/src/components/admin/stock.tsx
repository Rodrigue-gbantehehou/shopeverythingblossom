"use client";

import { useState } from "react";
import { type Locale } from "@/lib/i18n";
import { resolveProductImage } from "@/lib/catalog";
import { useSession } from "@/lib/session";
import type { Copy, Product } from "./shared";

const LOW_STOCK = 5;
type Filter = "all" | "low" | "out";

/** Stock page: every product with a − / + stepper. Each change is saved right away. */
export function StockManager({ locale, products, m, onUpdated, onOpenProduct }: { locale: Locale; products: Product[]; m: Copy; onUpdated: (product: Product) => void; onOpenProduct: (id: string) => void }) {
  const { request } = useSession();
  const [filter, setFilter] = useState<Filter>("all");
  const [search, setSearch] = useState("");
  const [drafts, setDrafts] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState<string | null>(null);
  const [saved, setSaved] = useState<string | null>(null);
  const [error, setError] = useState("");

  const name = (product: Product) => product.translations[locale]?.name ?? product.translations.en?.name ?? product.slug;
  const stockOf = (product: Product) => product.stockQuantity ?? 0;
  const lowCount = products.filter((product) => stockOf(product) > 0 && stockOf(product) <= LOW_STOCK).length;
  const outCount = products.filter((product) => stockOf(product) === 0).length;
  const rows = products
    .filter((product) => filter === "all" || (filter === "out" ? stockOf(product) === 0 : stockOf(product) > 0 && stockOf(product) <= LOW_STOCK))
    .filter((product) => name(product).toLocaleLowerCase(locale).includes(search.trim().toLocaleLowerCase(locale)))
    .sort((a, b) => stockOf(a) - stockOf(b));

  async function save(product: Product, quantity: number) {
    if (!Number.isInteger(quantity) || quantity < 0 || quantity === stockOf(product)) {
      setDrafts((current) => { const next = { ...current }; delete next[product.id]; return next; });
      return;
    }
    setSaving(product.id); setError("");
    try {
      const updated = await request<Product>(`/api/v1/admin/products/${encodeURIComponent(product.id)}/stock`, { method: "PATCH", body: JSON.stringify({ stockQuantity: quantity }) }, { requiresAuth: true });
      onUpdated({ ...product, stockQuantity: updated.stockQuantity ?? quantity });
      setDrafts((current) => { const next = { ...current }; delete next[product.id]; return next; });
      setSaved(product.id); window.setTimeout(() => setSaved((value) => value === product.id ? null : value), 1800);
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : m.requestFailed);
    } finally {
      setSaving(null);
    }
  }

  const tabs: [Filter, string, number | null][] = [["all", m.stockAll, null], ["low", m.stockLowTab, lowCount], ["out", m.stockOutTab, outCount]];

  return <section className="admin-section">
    <header className="admin-section-heading"><div><h2>{m.adminStock}</h2><p>{m.stockNote}</p></div></header>
    {error && <p role="alert" className="form-status">{error}</p>}
    <div className="admin-table-card">
      <div className="admin-table-toolbar adm-toolbar">
        <div className="adm-tabs" role="tablist">{tabs.map(([key, label, count]) => <button key={key} type="button" role="tab" aria-selected={filter === key} className={filter === key ? "on" : ""} onClick={() => setFilter(key)}>{label}{count !== null && count > 0 ? ` (${count})` : ""}</button>)}</div>
        <label className="admin-table-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.5"/><path d="m16 16 5 5"/></svg><input type="search" aria-label={m.adminSearch} placeholder={m.adminSearch} value={search} onChange={(event) => setSearch(event.target.value)} /></label>
      </div>
      {rows.length === 0 ? <p className="dash-empty adm-empty">{m.stockEmpty}</p> : <table className="admin-table adm-stock-table">
        <thead><tr><th>{m.product}</th><th>{m.adminStatus}</th><th>{m.stockQuantityLabel}</th></tr></thead>
        <tbody>{rows.map((product) => {
          const stock = stockOf(product);
          const value = drafts[product.id] ?? String(stock);
          const cover = product.coverImagePath ? resolveProductImage(product.coverImagePath) : null;
          return <tr key={product.id}>
            <td><button type="button" className="adm-prod" onClick={() => onOpenProduct(product.id)}><span className="admin-product-thumb">{cover ? <img src={cover} alt="" loading="lazy" /> : <span aria-hidden="true">—</span>}</span><span><b>{name(product)}</b>{!product.active && <small>{m.inactive}</small>}</span></button></td>
            <td><span className={`dash-badge ${stock === 0 ? "dash-badge-bad" : stock <= LOW_STOCK ? "dash-badge-warn" : "dash-status-delivered"}`}>{stock === 0 ? m.outOfStock : stock <= LOW_STOCK ? m.stockLowBadge : m.stockInStock}</span></td>
            <td><span className="adm-step" aria-busy={saving === product.id}>
              <button type="button" aria-label={`${m.stockDecrease} · ${name(product)}`} disabled={saving === product.id || stock === 0} onClick={() => void save(product, stock - 1)}>−</button>
              <input inputMode="numeric" aria-label={`${m.stockQuantityLabel} · ${name(product)}`} value={value} onChange={(event) => setDrafts((current) => ({ ...current, [product.id]: event.target.value.replace(/\D/g, "") }))} onBlur={() => void save(product, Number(value))} onKeyDown={(event) => { if (event.key === "Enter") event.currentTarget.blur(); }} />
              <button type="button" aria-label={`${m.stockIncrease} · ${name(product)}`} disabled={saving === product.id} onClick={() => void save(product, stock + 1)}>+</button>
            </span>{saved === product.id && <small className="adm-saved" role="status">✓ {m.stockSaved}</small>}</td>
          </tr>;
        })}</tbody>
      </table>}
    </div>
  </section>;
}
