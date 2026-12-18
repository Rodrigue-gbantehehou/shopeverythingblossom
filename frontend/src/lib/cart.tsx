"use client";

import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from "react";
import { ApiRequestError, useSession } from "@/lib/session";
import { getMessages, isLocale } from "@/lib/i18n";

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

  const [toast, setToast] = useState<{ kind: "ok" | "error"; text: string; detail?: string } | null>(null);
  const toastTimer = useRef<number | null>(null);
  const showToast = useCallback((next: { kind: "ok" | "error"; text: string; detail?: string }) => {
    setToast(next);
    if (toastTimer.current) window.clearTimeout(toastTimer.current);
    toastTimer.current = window.setTimeout(() => setToast(null), 4000);
  }, []);
  const messages = getMessages(isLocale(locale) ? locale : "en");

  // Every "Add to bag" (cards, product page) goes through here, so feedback is always visible.
  const add = useCallback(async (productId: string, quantity: number) => {
    try {
      const result = await request<{ cart: Cart }>(`/api/v1/cart/items?lang=${locale}`, { method: "POST", body: JSON.stringify({ productId, quantity }) });
      setCart(result.cart);
      setHasError(false);
      const added = result.cart.items.find((item) => item.product.id === productId);
      showToast({ kind: "ok", text: messages.cartToastAdded, detail: added?.product.name ?? undefined });
      window.dispatchEvent(new Event("seb:cart-item-added"));
    } catch (error) {
      showToast({ kind: "error", text: error instanceof ApiRequestError ? error.message : messages.requestFailed });
      throw error;
    }
  }, [locale, messages.cartToastAdded, messages.requestFailed, request, showToast]);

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

  return <CartContext.Provider value={value}>{children}{toast && <div className={`cart-toast cart-toast-${toast.kind}`} role={toast.kind === "error" ? "alert" : "status"}>
    <span className="cart-toast-icon" aria-hidden="true">{toast.kind === "ok" ? "✓" : "!"}</span>
    <span className="cart-toast-text"><strong>{toast.text}</strong>{toast.detail && <small>{toast.detail}</small>}</span>
    {toast.kind === "ok" && <button type="button" onClick={() => { setToast(null); window.dispatchEvent(new Event("seb:cart-item-added")); }}>{messages.cartToastView}</button>}
  </div>}</CartContext.Provider>;
}

export function useCart() {
  const context = useContext(CartContext);
  if (!context) throw new Error("useCart must be used within CartProvider.");
  return context;
}
