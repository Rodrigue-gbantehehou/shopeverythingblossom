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

export type CartItem = {
  product: {
    id: string;
    slug: string;
    name: string | null;
    contentLocale: string | null;
    stockQuantity: number;
    dataSource: { name: string; url: string | null; license: string | null; licenseUrl: string | null } | null;
    images: { id: string; path: string; position: number; cover: boolean; altText: string | null; attribution: string | null; sourceUrl: string | null; license: string | null; licenseUrl: string | null }[];
  };
  quantity: number;
  unitPrice: { amountMinor: number; currency: string };
  regularUnitPrice?: { amountMinor: number; currency: string };
  lineTotal: { amountMinor: number; currency: string };
  available: boolean;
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
  add: (productId: string, quantity: number) => Promise<void>;
  update: (productId: string, quantity: number) => Promise<void>;
  remove: (productId: string) => Promise<void>;
  applyCoupon: (code: string) => Promise<void>;
  removeCoupon: () => Promise<void>;
};

const CartContext = createContext<CartContextValue | null>(null);

export function CartProvider({ children, locale }: { children: ReactNode; locale: string }) {
  const { request, accessToken, isRestoring } = useSession();
  const [cart, setCart] = useState<Cart | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [hasError, setHasError] = useState(false);

  const refresh = useCallback(async () => {
    try {
      const result = await request<{ cart: Cart }>(`/api/v1/cart?lang=${locale}`);
      setCart(result.cart);
      setHasError(false);
    } catch (error) {
      setHasError(true);
      throw error;
    } finally {
      setIsLoading(false);
    }
  }, [locale, request]);

  useEffect(() => {
    if (!isRestoring) void refresh().catch(() => setCart(null));
  }, [accessToken, isRestoring, refresh]);

  const mutate = useCallback(async (path: string, method: string, body?: unknown) => {
    const result = await request<{ cart: Cart }>(path, {
      method,
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    setCart(result.cart);
    setHasError(false);
  }, [request]);

  const add = useCallback((productId: string, quantity: number) =>
    mutate(`/api/v1/cart/items?lang=${locale}`, "POST", { productId, quantity }), [locale, mutate]);

  const update = useCallback((productId: string, quantity: number) =>
    mutate(`/api/v1/cart/items/${encodeURIComponent(productId)}?lang=${locale}`, "PUT", { quantity }), [locale, mutate]);

  const remove = useCallback((productId: string) =>
    mutate(`/api/v1/cart/items/${encodeURIComponent(productId)}?lang=${locale}`, "DELETE"), [locale, mutate]);

  const applyCoupon = useCallback((code: string) =>
    mutate(`/api/v1/cart/coupon?lang=${locale}`, "POST", { code }), [locale, mutate]);

  const removeCoupon = useCallback(() =>
    mutate(`/api/v1/cart/coupon?lang=${locale}`, "DELETE"), [locale, mutate]);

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
