"use client";

import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import { useSession } from "@/lib/session";
import { useMarket } from "@/lib/market";
import type { ProductPromotion } from "@/lib/catalog";

export type CartItem = {
  id: string;
  product: {
    id: string;
    slug: string;
    name: string | null;
    contentLocale: string | null;
    dataSource: { name: string; url: string | null; license: string | null; licenseUrl: string | null } | null;
    images: { id: string; path: string; position: number; cover: boolean; altText: string | null; attribution: string | null; sourceUrl: string | null; license: string | null; licenseUrl: string | null }[];
  };
  variant: { id: string; sku: string; options: Record<string, string | number | boolean | null>; allowBackorder: boolean };
  quantity: number;
  unitPrice: { amountMinor: number; currency: string };
  regularUnitPrice?: { amountMinor: number; currency: string };
  promotion?: ProductPromotion | null;
  lineTotal: { amountMinor: number; currency: string };
  availableQuantity: number;
  available: boolean;
  backorder: boolean;
};

export type Cart = {
  id: string;
  items: CartItem[];
  coupon: null | { code: string; discountType: "percent" | "fixed"; discountValue: number; currency: string | null };
  totalsByCurrency: { currency: string; subtotalMinor: number; promotionDiscountMinor?: number; couponDiscountMinor?: number; discountMinor: number; totalMinor: number }[];
  expiresAt: string;
};

type CartContextValue = {
  cart: Cart | null;
  isLoading: boolean;
  hasError: boolean;
  itemCount: number;
  refresh: () => Promise<void>;
  add: (variantId: string, quantity: number) => Promise<void>;
  update: (variantId: string, quantity: number) => Promise<void>;
  remove: (variantId: string) => Promise<void>;
  applyCoupon: (code: string) => Promise<void>;
  removeCoupon: () => Promise<void>;
};

const CartContext = createContext<CartContextValue | null>(null);

export function CartProvider({ children, locale }: { children: ReactNode; locale: string }) {
  const { request, accessToken, isRestoring } = useSession();
  const { marketId } = useMarket();
  const [cart, setCart] = useState<Cart | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [hasError, setHasError] = useState(false);

  const refresh = useCallback(async () => {
    try {
      const market = marketId ? `&market=${encodeURIComponent(marketId)}` : "";
      setCart(await request<Cart>(`/api/v1/cart?lang=${locale}${market}`));
      setHasError(false);
    } catch (error) {
      setHasError(true);
      throw error;
    } finally {
      setIsLoading(false);
    }
  }, [locale, marketId, request]);

  useEffect(() => {
    if (!isRestoring) void refresh().catch(() => setCart(null));
  }, [accessToken, isRestoring, refresh]);

  const mutate = useCallback(async (path: string, method: string, body?: unknown) => {
    const result = await request<Cart>(path, {
      method,
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    setCart(result);
    setHasError(false);
  }, [request]);

  const withMarket = (path: string) => `${path}${marketId ? `&market=${encodeURIComponent(marketId)}` : ""}`;
  const add = useCallback((variantId: string, quantity: number) =>
    mutate(withMarket(`/api/v1/cart/items?lang=${locale}`), "POST", { variantId, quantity }), [locale, marketId, mutate]);

  const update = useCallback((variantId: string, quantity: number) =>
    mutate(withMarket(`/api/v1/cart/items/${encodeURIComponent(variantId)}?lang=${locale}`), "PUT", { quantity }), [locale, marketId, mutate]);

  const remove = useCallback((variantId: string) =>
    mutate(withMarket(`/api/v1/cart/items/${encodeURIComponent(variantId)}?lang=${locale}`), "DELETE"), [locale, marketId, mutate]);

  const applyCoupon = useCallback((code: string) =>
    mutate(withMarket(`/api/v1/cart/coupon?lang=${locale}`), "POST", { code }), [locale, marketId, mutate]);

  const removeCoupon = useCallback(() =>
    mutate(withMarket(`/api/v1/cart/coupon?lang=${locale}`), "DELETE"), [locale, marketId, mutate]);

  const value = useMemo<CartContextValue>(() => ({
    cart,
    isLoading,
    hasError,
    itemCount: cart?.items.reduce((total, item) => total + item.quantity, 0) ?? 0,
    refresh,
    add,
    update,
    remove,
    applyCoupon,
    removeCoupon,
  }), [add, applyCoupon, cart, hasError, isLoading, refresh, remove, removeCoupon, update]);

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>;
}

export function useCart() {
  const context = useContext(CartContext);
  if (!context) throw new Error("useCart must be used within CartProvider.");
  return context;
}
