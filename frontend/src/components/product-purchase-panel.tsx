"use client";

import { useState } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { formatPrice, type Product } from "@/lib/catalog";
import { ApiRequestError } from "@/lib/session";
import { useCart } from "@/lib/cart";

export function ProductPurchasePanel({ product, locale }: { product: Product; locale: Locale }) {
  const messages = getMessages(locale);
  const { add } = useCart();
  const firstAvailable = product.variants.find((variant) => variant.available || variant.allowBackorder);
  const [variantId, setVariantId] = useState(firstAvailable?.id ?? product.variants[0]?.id ?? "");
  const [quantity, setQuantity] = useState(1);
  const [message, setMessage] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const selected = product.variants.find((variant) => variant.id === variantId);

  if (product.variants.length === 0) {
    return <p className="offer-pending" role="status">{messages.offerPending}</p>;
  }

  async function handleAdd() {
    if (!selected || (!selected.available && !selected.allowBackorder) || isSubmitting) return;
    setIsSubmitting(true);
    setMessage("");
    try {
      await add(selected.id, quantity);
      setMessage(messages.addedToBag);
    } catch (error) {
      setMessage(error instanceof ApiRequestError ? error.message : messages.requestFailed);
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div className="purchase-panel">
      {product.variants.length > 0 && (
        <label className="field-label">
          <span>{messages.chooseVariant}</span>
          <select value={variantId} onChange={(event) => setVariantId(event.target.value)}>
            {product.variants.map((variant) => (
              <option key={variant.id} value={variant.id} disabled={!variant.available && !variant.allowBackorder}>
                {Object.values(variant.options).filter(Boolean).join(" · ") || variant.sku}{!variant.available && variant.allowBackorder ? ` · ${messages.backorderAvailable}` : ""}
              </option>
            ))}
          </select>
        </label>
      )}
      {selected && <div className="selected-variant-summary" role="status" aria-live="polite" aria-atomic="true">
        <span>{messages.selectedOptionPrice}</span>
        <span className="selected-variant-prices">
          {selected.promotion && selected.regularPrice && selected.regularPrice.amountMinor > selected.price.amountMinor && <del><span className="visually-hidden">{messages.storePromoOriginalPrice}: </span>{formatPrice(selected.regularPrice.amountMinor, selected.regularPrice.currency, locale)}</del>}
          <strong>{formatPrice(selected.price.amountMinor, selected.price.currency, locale)}</strong>
          {selected.promotion && <small>{messages.storePromoDiscountLabel}</small>}
        </span>
        <span data-available={selected.available}>{selected.available ? messages.inStock : selected.allowBackorder ? messages.backorderAvailable : messages.outOfStock}</span>
      </div>}
      {selected?.promotion && <p className="offer-pending" role="status">{messages.storePromoPeriodEnds.replace("{date}", new Intl.DateTimeFormat(locale === "fr" ? "fr-BJ" : "en-BJ", { dateStyle: "medium", timeStyle: "short", timeZone: "Africa/Porto-Novo" }).format(new Date(selected.promotion.endsAt)))}</p>}
      {selected && !selected.available && selected.allowBackorder && <p className="offer-pending" role="status">{messages.backorderNotice}</p>}
      <label className="field-label quantity-field">
        <span>{messages.quantity}</span>
        <input
          type="number"
          min={1}
          max={selected?.available || selected?.allowBackorder ? undefined : 1}
          value={quantity}
          onChange={(event) => setQuantity(Math.max(1, Number(event.target.value) || 1))}
        />
      </label>
      <button className="button button-primary purchase-button" type="button" aria-busy={isSubmitting} disabled={(!selected?.available && !selected?.allowBackorder) || isSubmitting} onClick={handleAdd}>
        {isSubmitting ? messages.loading : messages.addToBag}
      </button>
      {message && <p className="form-status" role="status">{message}</p>}
    </div>
  );
}
