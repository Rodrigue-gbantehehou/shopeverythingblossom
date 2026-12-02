"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { ProductCard } from "@/components/product-card";
import { getMessages, type Locale } from "@/lib/i18n";
import type { Product } from "@/lib/catalog";
import { useWishlist } from "@/lib/wishlist";

type Envelope<T> = { data: T; errors: { message?: string }[] };
function apiBaseUrl() { return (process.env.NEXT_PUBLIC_API_BASE_URL ?? "http://localhost:8000").replace(/\/$/, ""); }

export function WishlistScreen({ locale, embedded = false }: { locale: Locale; embedded?: boolean }) {
  const m = getMessages(locale); const { productIds, ready, remove } = useWishlist();
  const [products, setProducts] = useState<Product[]>([]); const [unavailableIds, setUnavailableIds] = useState<string[]>([]); const [loading, setLoading] = useState(true); const [failed, setFailed] = useState(false);
  useEffect(() => {
    if (!ready) return;
    let cancelled = false;
    if (!productIds.length) { setProducts([]); setUnavailableIds([]); setLoading(false); setFailed(false); return; }
    setLoading(true); setFailed(false);
    void Promise.all(productIds.map(async (id) => {
      try {
        const response = await fetch(`${apiBaseUrl()}/api/v1/products/${encodeURIComponent(id)}?lang=${locale}`, { headers: { Accept: "application/json", "Accept-Language": locale }, cache: "no-store" });
        if (!response.ok) return null;
        const envelope = await response.json() as Envelope<Product>;
        if (envelope.errors?.length || !envelope.data?.id) return null;
        return envelope.data;
      } catch { return null; }
    })).then((loaded) => {
      if (!cancelled) {
        const available = loaded.filter((item): item is Product => item !== null);
        const availableIds = new Set(available.map((item) => item.id));
        setProducts(available); setUnavailableIds(productIds.filter((id) => !availableIds.has(id))); setFailed(available.length === 0 && productIds.length > 0); setLoading(false);
      }
    });
    return () => { cancelled = true; };
  }, [locale, productIds, ready]);

  const content = <>
    {embedded ? <h2 className="account-panel-title">{m.wishlistTitle}</h2> : <div className="page-intro"><p className="eyebrow">{m.account}</p><h1>{m.wishlistTitle}</h1><p className="section-description">{m.wishlistDescription}</p></div>}
        {!ready || loading ? <p>{m.loading}</p> : failed ? (
          <div className="catalogue-message"><h2>{m.wishlistUnavailable}</h2><div className="unavailable-wishlist-items">{unavailableIds.map((id) => <button className="text-button" type="button" key={id} onClick={() => remove(id)}>{m.removeUnavailableSavedProduct}</button>)}</div></div>
        ) : products.length === 0 ? (
          <div className="catalogue-message"><h2>{m.wishlistEmpty}</h2><Link className="button button-primary" href={`/${locale}/shop`}>{m.continueShopping}</Link></div>
        ) : (
          <><div className="product-grid">{products.map((product) => <div className="wishlist-card" key={product.id}><ProductCard product={product} locale={locale} /></div>)}</div>{unavailableIds.length > 0 && <section className="unavailable-wishlist-items"><p>{m.wishlistSomeUnavailable}</p>{unavailableIds.map((id) => <button className="text-button" type="button" key={id} onClick={() => remove(id)}>{m.removeUnavailableSavedProduct}</button>)}</section>}</>
        )}
  </>;
  return embedded ? <div>{content}</div> : <main id="main-content" className="page-shell">{content}</main>;
}
