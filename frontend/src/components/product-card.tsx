"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { formatPrice, resolveProductImage, type Product } from "@/lib/catalog";
import { useWishlist } from "@/lib/wishlist";
import { useCart } from "@/lib/cart";
import { ApiRequestError } from "@/lib/session";
import { StarRating } from "@/components/star-rating";
import { WholePhoto } from "@/components/whole-photo";
import styles from "./product-card.module.css";

export function ProductCard({ product, locale, eagerImage = false }: { product: Product; locale: Locale; eagerImage?: boolean }) {
  const messages = getMessages(locale);
  const isDemoListing = product.dataSource?.name === "DEMO: Open Products Facts";
  const images = [...product.images].sort((a, b) => Number(b.cover) - Number(a.cover) || a.position - b.position).flatMap((image) => {
    const src = resolveProductImage(image.path);
    return src ? [{ ...image, src }] : [];
  });
  const touchStartX = useRef<number | null>(null);
  const mediaRef = useRef<HTMLDivElement | null>(null);
  const [activeImageIndex, setActiveImageIndex] = useState(0);
  const [mediaInView, setMediaInView] = useState(false);
  const [rotationPaused, setRotationPaused] = useState(false);
  const [reducedMotion, setReducedMotion] = useState(false);
  const [pageVisible, setPageVisible] = useState(true);
  const currentImageIndex = images.length ? activeImageIndex % images.length : 0;
  const activeImage = images[currentImageIndex];
  const regularPrice = product.price && product.promotionPrice && product.promotionPrice.amountMinor < product.price.amountMinor ? product.price : null;
  const displayPrice = product.promotionPrice ?? product.price;
  const productHref = `/${locale}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`;
  const { contains, toggle, ready } = useWishlist();
  const saved = contains(product.id);
  const { add, cart } = useCart();
  const cartQuantity = cart?.items.find((item) => item.product.id === product.id)?.quantity ?? 0;
  const remainingStock = Math.max(0, product.stockQuantity - cartQuantity);
  const canBuy = product.price !== null && product.inStock && remainingStock > 0;
  const [cartMessage, setCartMessage] = useState("");
  const [adding, setAdding] = useState(false);
  const showPreviousImage = useCallback(() => setActiveImageIndex((index) => (index - 1 + images.length) % images.length), [images.length]);
  const showNextImage = useCallback(() => setActiveImageIndex((index) => (index + 1) % images.length), [images.length]);

  useEffect(() => {
    const node = mediaRef.current;
    if (!node || images.length < 2) return;
    const observer = new IntersectionObserver(([entry]) => setMediaInView(entry.isIntersecting), { threshold: 0.2 });
    observer.observe(node);
    return () => observer.disconnect();
  }, [images.length]);

  useEffect(() => {
    const preference = window.matchMedia("(prefers-reduced-motion: reduce)");
    const update = () => setReducedMotion(preference.matches);
    update();
    preference.addEventListener("change", update);
    return () => preference.removeEventListener("change", update);
  }, []);

  useEffect(() => {
    const update = () => setPageVisible(document.visibilityState === "visible");
    document.addEventListener("visibilitychange", update);
    update();
    return () => document.removeEventListener("visibilitychange", update);
  }, []);

  useEffect(() => {
    if (images.length < 2 || !mediaInView || rotationPaused || reducedMotion || !pageVisible) return;
    const timer = window.setInterval(showNextImage, 4000);
    return () => window.clearInterval(timer);
  }, [images.length, mediaInView, pageVisible, reducedMotion, rotationPaused, showNextImage]);

  async function addToCart() {
    if (!canBuy || adding) return;
    setAdding(true);
    setCartMessage("");
    try {
      await add(product.id, 1);
      setCartMessage(messages.addedToBag);

      window.setTimeout(() => setCartMessage(""), 2500);
    } catch (error) {
      const text = error instanceof ApiRequestError
        ? error.code === "insufficient_stock" ? messages.cartInsufficientStock
          : error.code === "product_unpriced" ? messages.cartProductUnpriced
            : error.code === "product_unavailable" ? messages.cartProductUnavailable
              : error.message
        : messages.requestFailed;
      setCartMessage(text);
      window.setTimeout(() => setCartMessage(""), 4000);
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
      <button className="shop-action meta-icon dz-carticon" type="button" disabled={!canBuy || adding} aria-label={canBuy ? messages.addToBag : !product.price ? messages.offerPending : remainingStock === 0 && cartQuantity > 0 ? messages.cartStockAlreadyInBag : messages.outOfStock} onClick={() => void addToCart()}>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h2l2.4 12.2a2 2 0 0 0 2 1.6h8.8a2 2 0 0 0 1.9-1.5L22 8H6"/><circle cx="10" cy="21" r="1"/><circle cx="19" cy="21" r="1"/></svg>
      </button>
    </div>
  );

  return (
    <article className={`shop-card shop-card-square ${styles.card}`}>
      <div ref={mediaRef} className={`dz-media ${styles.media}`} role="group" aria-label={`${product.name ?? product.slug} · ${messages.productGalleryLabel}`} onMouseEnter={() => setRotationPaused(true)} onMouseLeave={() => setRotationPaused(false)} onFocusCapture={() => setRotationPaused(true)} onBlurCapture={(event) => { if (!event.currentTarget.contains(event.relatedTarget as Node | null)) setRotationPaused(false); }} onTouchStart={(event) => { touchStartX.current = event.touches[0]?.clientX ?? null; }} onTouchEnd={(event) => {
        const start = touchStartX.current;
        const end = event.changedTouches[0]?.clientX;
        touchStartX.current = null;
        if (start === null || end === undefined || images.length < 2) return;
        const distance = end - start;
        if (Math.abs(distance) > 40) distance > 0 ? showPreviousImage() : showNextImage();
      }} onTouchCancel={() => { touchStartX.current = null; }}>
        {!isDemoListing && !product.inStock && <span className={styles.stockBadge}>{messages.outOfStock}</span>}
        {regularPrice && <span className={styles.saleBadge}>{messages.storePromoBadge}</span>}
        {activeImage ? <WholePhoto key={activeImage.id} src={activeImage.src} alt={activeImage.altText ?? product.name ?? ""} sizes="(max-width: 640px) 46vw, (max-width: 900px) 46vw, 18vw" loading={eagerImage ? "eager" : "lazy"} /> : <span className="image-pending">{messages.productImageUnavailable}</span>}
        {images.length > 1 && <>
          <button type="button" className={`${styles.galleryControl} ${styles.galleryPrevious}`} aria-label={messages.galleryPreviousImage} onTouchStart={(event) => event.stopPropagation()} onClick={showPreviousImage}>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6" /></svg>
          </button>
          <button type="button" className={`${styles.galleryControl} ${styles.galleryNext}`} aria-label={messages.galleryNextImage} onTouchStart={(event) => event.stopPropagation()} onClick={showNextImage}>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6" /></svg>
          </button>
        </>}
        {renderActions("shop-meta")}
        <span className="visually-hidden" aria-live="polite">{cartMessage}</span>
      </div>
      <div className={`dz-content ${styles.content}`}>
        <div className="inner-content">
          <h3 className={`title ${styles.title}`}><Link href={productHref}>{product.name ?? product.slug}</Link></h3>
          <StarRating rating={product.rating} label={messages.ratingSummary} />
          {product.categories[0]?.name && <p className={styles.categories}>{product.categories[0].name}</p>}
          <div className={`price ${styles.price}`}>
            {displayPrice ? <span className={product.promotionPrice ? styles.promoPrice : undefined}>
              {regularPrice && <del><span className="visually-hidden">{messages.storePromoOriginalPrice}: </span>{formatPrice(regularPrice.amountMinor, "XOF", locale)}</del>}
              <strong>{formatPrice(displayPrice.amountMinor, "XOF", locale)}</strong>
            </span> : <span>{messages.priceToBeConfirmed}</span>}
          </div>
        </div>
        <button className={styles.addButton} type="button" disabled={!canBuy || adding} aria-busy={adding} data-added={cartMessage === messages.addedToBag || undefined} onClick={() => void addToCart()}>
          {!product.price ? messages.priceToBeConfirmed : !canBuy ? remainingStock === 0 && cartQuantity > 0 ? messages.cartStockAlreadyInBag : messages.outOfStock : adding ? messages.loading : cartMessage === messages.addedToBag ? messages.addedToBag : messages.addToBag}
        </button>
      </div>
    </article>
  );
}
