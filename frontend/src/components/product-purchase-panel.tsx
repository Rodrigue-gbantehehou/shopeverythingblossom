"use client";

import { useState } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { formatPrice, type Product } from "@/lib/catalog";
import { ApiRequestError } from "@/lib/session";
import { useCart } from "@/lib/cart";

export function ProductPurchasePanel({ product, locale }: { product: Product; locale: Locale }) {
  const messages = getMessages(locale);
  const { add } = useCart();
  const [quantity, setQuantity] = useState(1);
  const [message, setMessage] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const canBuy = product.price !== null && product.inStock && product.stockQuantity > 0;
  const promo = product.promotionPrice;

  async function handleAdd() {
    if (!canBuy || isSubmitting) return;
    setIsSubmitting(true); setMessage("");
    try { await add(product.id, quantity); setMessage(messages.addedToBag); }
    catch (error) { setMessage(error instanceof ApiRequestError ? error.message : messages.requestFailed); }
    finally { setIsSubmitting(false); }
  }

  return <div className="purchase-panel">
    {product.price ? <div className="selected-product-summary" role="status" aria-live="polite" aria-atomic="true">
      <span>{messages.selectedOptionPrice}</span><span className="selected-product-prices">
        {promo && <del><span className="visually-hidden">{messages.storePromoOriginalPrice}: </span>{formatPrice(product.price.amountMinor, "XOF", locale)}</del>}
        <strong>{formatPrice((promo ?? product.price).amountMinor, "XOF", locale)}</strong>{promo && <small>{messages.storePromoDiscountLabel}</small>}
      </span><span data-available={canBuy}>{canBuy ? messages.inStock : messages.outOfStock}</span>
    </div> : <p className="offer-pending" role="status">{messages.offerPending}</p>}
    <label className="field-label quantity-field"><span>{messages.quantity}</span><input type="number" min={1} max={Math.max(1, product.stockQuantity)} value={quantity} onChange={(event) => setQuantity(Math.min(Math.max(1, product.stockQuantity), Math.max(1, Number(event.target.value) || 1)))} /></label>
    <button className="button button-primary purchase-button" type="button" aria-busy={isSubmitting} disabled={!canBuy || isSubmitting} onClick={handleAdd}>{isSubmitting ? messages.loading : messages.addToBag}</button>
    {message && <p className="form-status" role="status">{message}</p>}
  </div>;
}
