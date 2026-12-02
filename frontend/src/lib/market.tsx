"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from "react";
import { useRouter } from "next/navigation";

export type SalesMarket = { id: string; countryCode: string; countryName: string; currency: string; active: boolean };
type MarketContextValue = { markets: SalesMarket[]; marketId: string | null; setMarketId: (id: string | null) => void };
const MarketContext = createContext<MarketContextValue | null>(null);

export function MarketProvider({ children, initialMarketId, markets }: { children: ReactNode; initialMarketId: string | null; markets: SalesMarket[] }) {
  const [marketId, setMarket] = useState(initialMarketId);
  const router = useRouter();
  useEffect(() => {
    if (initialMarketId === null && document.cookie.includes("sales_market=")) {
      document.cookie = "sales_market=; Path=/; Max-Age=0; SameSite=Lax";
      router.refresh();
    }
  }, [initialMarketId, markets.length, router]);
  const setMarketId = useCallback((id: string | null) => {
    setMarket(id);
    if (id) document.cookie = `sales_market=${encodeURIComponent(id)}; Path=/; Max-Age=31536000; SameSite=Lax`;
    else document.cookie = "sales_market=; Path=/; Max-Age=0; SameSite=Lax";
    router.refresh();
  }, [router]);
  const value = useMemo(() => ({ markets, marketId, setMarketId }), [markets, marketId, setMarketId]);
  return <MarketContext.Provider value={value}>{children}</MarketContext.Provider>;
}

export function useMarket() {
  const value = useContext(MarketContext);
  if (!value) throw new Error("useMarket must be used within MarketProvider.");
  return value;
}


