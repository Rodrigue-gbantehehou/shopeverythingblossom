"use client";

import { useState } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import type { Product } from "@/lib/catalog";
import { ApiRequestError } from "@/lib/session";
import { useCart } from "@/lib/cart";

export function ProductPurchasePanel({ product, locale }: { product: Product; locale: Locale }) {
  const messages = getMessages(locale);
  const { add } = useCart();
  const firstAvailable = product.variants.find((variant) => variant.available);
  const [variantId, setVariantId] = useState(firstAvailable?.id ?? product.variants[0]?.id ?? "");
  const [quantity, setQuantity] = useState(1);
  const [message, setMessage] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const selected = product.variants.find((variant) => variant.id === variantId);

  if (product.variants.length === 0) {
    return <p className="offer-pending" role="status">{messages.offerPending}</p>;
  }

  async function handleAdd() {
    if (!selected || !selected.available || isSubmitting) return;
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
              <option key={variant.id} value={variant.id} disabled={!variant.available}>
                {Object.values(variant.options).filter(Boolean).join(" · ") || variant.sku}
              </option>
            ))}
          </select>
        </label>
      )}
      <label className="field-label quantity-field">
        <span>{messages.quantity}</span>
        <input
          type="number"
          min={1}
          max={selected?.available ? undefined : 1}
          value={quantity}
          onChange={(event) => setQuantity(Math.max(1, Number(event.target.value) || 1))}
        />
      </label>
      <button className="button button-primary purchase-button" type="button" disabled={!selected?.available || isSubmitting} onClick={handleAdd}>
        {isSubmitting ? "…" : messages.addToBag}
      </button>
      {message && <p className="form-status" role="status">{message}</p>}
    </div>
  );
}
