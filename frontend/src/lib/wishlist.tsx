"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from "react";

type WishlistContextValue = { productIds: string[]; ready: boolean; contains: (id: string) => boolean; toggle: (id: string) => void; remove: (id: string) => void };
const WishlistContext = createContext<WishlistContextValue | null>(null);
const storageKey = "everything-blossom:wishlist:v1";
const uuidPattern = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

export function WishlistProvider({ children }: { children: ReactNode }) {
  const [productIds, setProductIds] = useState<string[]>([]);
  const [ready, setReady] = useState(false);
  useEffect(() => {
    try {
      const parsed: unknown = JSON.parse(localStorage.getItem(storageKey) ?? "[]");
      if (Array.isArray(parsed)) setProductIds([...new Set(parsed.filter((id): id is string => typeof id === "string" && uuidPattern.test(id)))]);
    } catch { setProductIds([]); }
    setReady(true);
  }, []);
  useEffect(() => { if (ready) { try { localStorage.setItem(storageKey, JSON.stringify(productIds)); } catch { /* Storage may be unavailable or full. */ } } }, [productIds, ready]);
  const contains = useCallback((id: string) => productIds.includes(id), [productIds]);
  const toggle = useCallback((id: string) => { if (!uuidPattern.test(id)) return; setProductIds((current) => current.includes(id) ? current.filter((item) => item !== id) : [...current, id]); }, []);
  const remove = useCallback((id: string) => setProductIds((current) => current.filter((item) => item !== id)), []);
  const value = useMemo(() => ({ productIds, ready, contains, toggle, remove }), [contains, productIds, ready, remove, toggle]);
  return <WishlistContext.Provider value={value}>{children}</WishlistContext.Provider>;
}

export function useWishlist() {
  const context = useContext(WishlistContext);
  if (!context) throw new Error("useWishlist must be used within WishlistProvider.");
  return context;
}
