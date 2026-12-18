"use client";

import { useState } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { formatPrice, type Product } from "@/lib/catalog";
import { useCart } from "@/lib/cart";
import { WishlistToggle } from "@/components/wishlist-toggle";

/** Quantity stepper + add-to-bag + wishlist. Price and stock are shown by the page above; feedback comes from the cart toast. */
export function ProductPurchasePanel({ product, locale }: { product: Product; locale: Locale }) {
  const messages = getMessages(locale);
  const { add, cart } = useCart();
  const [quantity, setQuantity] = useState(1);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const cartQuantity = cart?.items.find((item) => item.product.id === product.id)?.quantity ?? 0;
  const remainingStock = Math.max(0, product.stockQuantity - cartQuantity);
  const canBuy = product.price !== null && product.inStock && remainingStock > 0;
  const max = Math.max(1, remainingStock);
  const unit = product.price ? (product.promotionPrice ?? product.price).amountMinor : null;
  const clamp = (value: number) => Math.min(max, Math.max(1, value));

  async function handleAdd() {
    if (!canBuy || isSubmitting) return;
    setIsSubmitting(true);
    try { await add(product.id, quantity); } catch { /* the cart toast already shows the error */ }
    finally { setIsSubmitting(false); }
  }

  return <div className="pdp-buy">
    <div className="pdp-buy-row">
      <div className="pdp-stepper" role="group" aria-label={messages.quantity}>
        <button type="button" aria-label={messages.pdpDecrease} disabled={!canBuy || quantity <= 1} onClick={() => setQuantity((value) => clamp(value - 1))}>−</button>
        <input type="number" inputMode="numeric" min={1} max={max} value={quantity} aria-label={messages.quantity} disabled={!canBuy} onChange={(event) => setQuantity(clamp(Number(event.target.value) || 1))} />
        <button type="button" aria-label={messages.pdpIncrease} disabled={!canBuy || quantity >= max} onClick={() => setQuantity((value) => clamp(value + 1))}>+</button>
      </div>
      <button className="button button-primary pdp-add" type="button" aria-busy={isSubmitting} disabled={!canBuy || isSubmitting} onClick={handleAdd}>
        <span>{isSubmitting ? messages.loading : canBuy ? messages.addToBag : remainingStock === 0 && cartQuantity > 0 ? messages.cartStockAlreadyInBag : messages.outOfStock}</span>
        {canBuy && unit !== null && !isSubmitting && <span className="pdp-add-total">{formatPrice(unit * quantity, "XOF", locale)}</span>}
      </button>
      <WishlistToggle productId={product.id} locale={locale} />
    </div>
  </div>;
}
