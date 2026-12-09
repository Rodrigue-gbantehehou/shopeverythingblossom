"use client";

import { useRef, useState } from "react";
import Link from "next/link";
import Image from "next/image";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { formatPrice, resolveProductImage, type Product } from "@/lib/catalog";
import { useWishlist } from "@/lib/wishlist";
import { useCart } from "@/lib/cart";
import styles from "./product-card.module.css";

export function ProductCard({ product, locale, actionsBelowPriceOnMobile = false, squareCorners = false, eagerImage = false }: { product: Product; locale: Locale; actionsBelowPriceOnMobile?: boolean; squareCorners?: boolean; eagerImage?: boolean }) {
  const messages = getMessages(locale);
  const isDemoListing = product.dataSource?.name === "DEMO: Open Products Facts";
  const images = [...product.images].sort((a, b) => Number(b.cover) - Number(a.cover) || a.position - b.position).flatMap((image) => {
    const src = resolveProductImage(image.path);
    return src ? [{ ...image, src }] : [];
  });
  const touchStartX = useRef<number | null>(null);
  const [activeImageIndex, setActiveImageIndex] = useState(0);
  const currentImageIndex = images.length ? activeImageIndex % images.length : 0;
  const activeImage = images[currentImageIndex];
  const prices = Object.values(product.pricesFrom);
  const pricesWithPromo = prices.map((price) => {
    const lowestVariant = product.variants
      .filter((variant) => variant.price.currency === price.currency)
      .sort((a, b) => a.price.amountMinor - b.price.amountMinor)[0];
    const regular = price.regularAmountMinor !== undefined
      ? { amountMinor: price.regularAmountMinor, currency: price.currency }
      : lowestVariant?.promotion ? lowestVariant.regularPrice : null;
    return { price, regular: regular && regular.amountMinor > price.amountMinor ? regular : null, onPromotion: Boolean(lowestVariant?.promotion) || (regular?.amountMinor ?? 0) > price.amountMinor };
  });
  const productHref = `/${locale}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`;
  const { contains, toggle, ready } = useWishlist();
  const saved = contains(product.id);
  const { add } = useCart();
  const availableVariant = product.variants.find((variant) => variant.available || variant.allowBackorder);
  const [cartMessage, setCartMessage] = useState("");
  const [adding, setAdding] = useState(false);
  const showPreviousImage = () => setActiveImageIndex((index) => (index - 1 + images.length) % images.length);
  const showNextImage = () => setActiveImageIndex((index) => (index + 1) % images.length);
  const imageCounter = messages.galleryImageCount.replace("{current}", String(currentImageIndex + 1)).replace("{total}", String(images.length));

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
      <button className="shop-action meta-icon dz-carticon" type="button" disabled={!availableVariant || adding} aria-label={availableVariant ? messages.addToBag : isDemoListing ? messages.offerPending : messages.outOfStock} onClick={() => void addToCart()}>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h2l2.4 12.2a2 2 0 0 0 2 1.6h8.8a2 2 0 0 0 1.9-1.5L22 8H6"/><circle cx="10" cy="21" r="1"/><circle cx="19" cy="21" r="1"/></svg>
      </button>
    </div>
  );

  return (
    <article className={`shop-card ${styles.card}${squareCorners ? " shop-card-square" : ""}`}>
      <div className={`dz-media ${styles.media}`} role="group" aria-label={`${product.name ?? product.slug} · ${messages.productGalleryLabel}`} onTouchStart={(event) => { touchStartX.current = event.touches[0]?.clientX ?? null; }} onTouchEnd={(event) => {
        const start = touchStartX.current;
        const end = event.changedTouches[0]?.clientX;
        touchStartX.current = null;
        if (start === null || end === undefined || images.length < 2) return;
        const distance = end - start;
        if (Math.abs(distance) > 40) distance > 0 ? showPreviousImage() : showNextImage();
      }} onTouchCancel={() => { touchStartX.current = null; }}>
        {!isDemoListing && !product.inStock && <span className={styles.stockBadge}>{product.variants.some((variant) => variant.allowBackorder) ? messages.backorderAvailable : messages.outOfStock}</span>}
        {product.variants.some((variant) => variant.promotion) && <span className={styles.saleBadge}>{messages.storePromoBadge}</span>}
        {activeImage ? <Image key={activeImage.id} src={activeImage.src} alt={activeImage.altText ?? product.name ?? ""} fill sizes="(max-width: 640px) 46vw, (max-width: 900px) 46vw, 18vw" loading={eagerImage ? "eager" : "lazy"} unoptimized /> : <span className="image-pending">{messages.productImageUnavailable}</span>}
        {images.length > 1 && <>
          <button type="button" className={`${styles.galleryControl} ${styles.galleryPrevious}`} aria-label={messages.galleryPreviousImage} onTouchStart={(event) => event.stopPropagation()} onClick={showPreviousImage}>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6" /></svg>
          </button>
          <button type="button" className={`${styles.galleryControl} ${styles.galleryNext}`} aria-label={messages.galleryNextImage} onTouchStart={(event) => event.stopPropagation()} onClick={showNextImage}>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6" /></svg>
          </button>
          <span className={styles.galleryCount} aria-hidden="true">{currentImageIndex + 1} / {images.length}</span>
          <span className="visually-hidden" aria-live="polite" aria-atomic="true">{imageCounter}</span>
        </>}
        {renderActions(actionsBelowPriceOnMobile ? "shop-meta shop-meta-mobile-hidden" : "shop-meta")}
        <span className="visually-hidden" aria-live="polite">{cartMessage}</span>
      </div>
      <div className={`dz-content ${styles.content}`}>
        <div className="inner-content">
          <h3 className={`title ${styles.title}`}><Link href={productHref}>{product.name ?? product.slug}</Link></h3>
          {product.categories[0]?.name && <p className={styles.categories}>{product.categories[0].name}</p>}
          <div className={`price ${styles.price}`}>
            {pricesWithPromo.length > 0 ? pricesWithPromo.map(({ price, regular, onPromotion }) => (
              <span className={onPromotion ? styles.promoPrice : undefined} key={price.currency}>
                {pricesWithPromo.length > 1 ? `${price.currency} ` : ""}
                {regular && <del><span className="visually-hidden">{messages.storePromoOriginalPrice}: </span>{formatPrice(regular.amountMinor, regular.currency, locale)}</del>}
                <strong>{formatPrice(price.amountMinor, price.currency, locale)}</strong>
              </span>
            )) : <span>{messages.priceToBeConfirmed}</span>}
          </div>
        </div>
        {actionsBelowPriceOnMobile && renderActions("product-card-mobile-actions")}
      </div>
    </article>
  );
}
