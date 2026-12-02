"use client";

import type { Locale } from "@/lib/i18n";
import { useMarket } from "@/lib/market";
import { useCart } from "@/lib/cart";

export function MarketSelector({ locale }: { locale: Locale }) {
  const { markets, marketId, setMarketId } = useMarket();
  const { itemCount } = useCart();
  const label = locale === "fr" ? "Pays et devise" : "Country and currency";
  return <label className="market-selector" title={itemCount ? (locale === "fr" ? "Videz le panier pour changer de marché." : "Empty your cart before changing markets.") : undefined}>
    <span className="visually-hidden">{label}</span>
    <select aria-label={label} value={marketId ?? ""} disabled={itemCount > 0} onChange={(event) => setMarketId(event.target.value || null)}>
      <option value="">{locale === "fr" ? "Choisir un marché" : "Select market"}</option>
      {markets.map((market) => <option key={market.id} value={market.id}>{market.countryName} · {market.currency}</option>)}
    </select>
  </label>;
}
