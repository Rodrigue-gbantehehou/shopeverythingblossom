"use client";

import { useState } from "react";
import Link from "next/link";
import Image from "next/image";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { formatPrice, resolveProductImage, type Product } from "@/lib/catalog";
import { useWishlist } from "@/lib/wishlist";
import { useCart } from "@/lib/cart";

export function ProductCard({ product, locale, actionsBelowPriceOnMobile = false, squareCorners = false }: { product: Product; locale: Locale; actionsBelowPriceOnMobile?: boolean; squareCorners?: boolean }) {
  const messages = getMessages(locale);
  const cover = product.images.find((image) => image.cover) ?? product.images[0];
  const imageUrl = cover ? resolveProductImage(cover.path) : null;
  const prices = Object.values(product.pricesFrom);
  const productHref = `/${locale}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`;
  const { contains, toggle, ready } = useWishlist();
  const saved = contains(product.id);
  const { add } = useCart();
  const availableVariant = product.variants.find((variant) => variant.available);
  const [cartMessage, setCartMessage] = useState("");
  const [adding, setAdding] = useState(false);

  async function addToCart() {
    if (!availableVariant || adding) return;
    setAdding(true);
    setCartMessage("");
    try {
      await add(availableVariant.id, 1);
      setCartMessage(messages.addedToBag);
    } catch {
      setCartMessage(messages.requestFailed);
    } finally {
      setAdding(false);
    }
  }

  const renderActions = (className: string) => (
    <div className={className}>
      <Link className="shop-action quick-view" href={productHref} aria-label={`${messages.quickView}: ${product.name ?? product.slug}`}>
        <svg className="quick-view-mobile-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
        <span>{messages.quickView}</span>
      </Link>
      <button className="shop-action meta-icon dz-wishicon" type="button" disabled={!ready} aria-pressed={saved} aria-label={saved ? messages.removeFromWishlist : messages.addToWishlist} onClick={() => toggle(product.id)}>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8Z"/></svg>
      </button>
      <button className="shop-action meta-icon dz-carticon" type="button" disabled={!availableVariant || adding} aria-label={availableVariant ? messages.addToBag : messages.outOfStock} onClick={() => void addToCart()}>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h2l2.4 12.2a2 2 0 0 0 2 1.6h8.8a2 2 0 0 0 1.9-1.5L22 8H6"/><circle cx="10" cy="21" r="1"/><circle cx="19" cy="21" r="1"/></svg>
      </button>
    </div>
  );

  return (
    <article className={`shop-card${squareCorners ? " shop-card-square" : ""}`}>
      <div className="dz-media">
        {imageUrl ? (
          <Image src={imageUrl} alt={cover?.altText ?? product.name ?? ""} fill sizes="(max-width: 640px) 46vw, (max-width: 900px) 46vw, 24vw" unoptimized />
        ) : (
          <span className="image-pending">{messages.productImageUnavailable}</span>
        )}
        {renderActions(actionsBelowPriceOnMobile ? "shop-meta shop-meta-mobile-hidden" : "shop-meta")}
        <span className="visually-hidden" aria-live="polite">{cartMessage}</span>
      </div>
      <div className="dz-content">
        <div className="inner-content">
          <h3 className="title"><Link href={productHref}>{product.name ?? product.slug}</Link></h3>
          {product.categories.length > 0 && <p className="product-card-categories">{product.categories.map((category) => category.name ?? category.slug).join(" · ")}</p>}
          <div className="price">
            {prices.length > 0 ? prices.map((price) => (
              <span key={price.currency}>{prices.length > 1 ? `${price.currency} ` : ""}{formatPrice(price.amountMinor, price.currency, locale)}</span>
            )) : <span>{messages.priceToBeConfirmed}</span>}
          </div>
        </div>
        {actionsBelowPriceOnMobile && renderActions("product-card-mobile-actions")}
      </div>
    </article>
  );
}
