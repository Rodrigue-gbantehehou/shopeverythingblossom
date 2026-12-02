"use client";

import Link from "next/link";
import { useCart } from "@/lib/cart";
import type { Locale } from "@/lib/i18n";

export function CartLink({ locale, label }: { locale: Locale; label: string }) {
  const { itemCount, isLoading, hasError } = useCart();
  const ready = !isLoading && !hasError;

  return (
    <Link className="cart-link" href={`/${locale}/cart`} aria-label={`${label}${ready && itemCount ? `, ${itemCount}` : ""}`}>
      {label}{ready && <span className="cart-count" aria-live="polite">{itemCount}</span>}
    </Link>
  );
}
