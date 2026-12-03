import type { Locale } from "@/lib/i18n";

export type SalesMarket = { id: string; countryCode: string; countryName: string; currency: string; active: boolean };

export async function loadActiveMarkets(locale: Locale): Promise<SalesMarket[]> {
  const base = (process.env.API_BASE_URL ?? process.env.NEXT_PUBLIC_API_BASE_URL ?? "http://localhost:8000").replace(/\/$/, "");
  try {
    const response = await fetch(`${base}/api/v1/markets?lang=${locale}`, {
      headers: { Accept: "application/json" },
      cache: "no-store",
    });
    if (!response.ok) return [];
    const envelope = await response.json() as { data?: SalesMarket[] };
    return Array.isArray(envelope.data) ? envelope.data : [];
  } catch {
    return [];
  }
}
