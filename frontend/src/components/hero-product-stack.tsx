"use client";

import Image from "next/image";
import Link from "next/link";
import { useEffect, useState } from "react";
import { formatPrice, resolveProductImage, type Product } from "@/lib/catalog";
import type { Locale } from "@/lib/i18n";

export function HeroProductStack({
  products,
  locale,
  label,
  featuredLabel,
  previousLabel,
  nextLabel,
  priceMissingLabel,
}: {
  products: Product[];
  locale: Locale;
  label: string;
  featuredLabel: string;
  previousLabel: string;
  nextLabel: string;
  priceMissingLabel: string;
}) {
  const [activeIndex, setActiveIndex] = useState(0);
  const [isPaused, setIsPaused] = useState(false);
  const [motionAllowed, setMotionAllowed] = useState(false);

  useEffect(() => {
    const preference = window.matchMedia("(prefers-reduced-motion: no-preference)");
    const updatePreference = () => setMotionAllowed(preference.matches);
    updatePreference();
    preference.addEventListener("change", updatePreference);
    return () => preference.removeEventListener("change", updatePreference);
  }, []);

  useEffect(() => {
    if (products.length < 2 || isPaused || !motionAllowed) return;
    const timer = window.setInterval(() => {
      if (document.visibilityState === "visible") setActiveIndex((current) => (current + 1) % products.length);
    }, 5000);
    return () => window.clearInterval(timer);
  }, [isPaused, motionAllowed, products.length]);

  if (products.length === 0) return null;

  const activeProduct = products[activeIndex];
  const activeCover = activeProduct.images.find((image) => image.cover) ?? activeProduct.images[0];
  const activeImage = activeCover ? resolveProductImage(activeCover.path) : null;
  const prices = Object.values(activeProduct.pricesFrom);

  return (
    <div className="hero-product-stack" aria-label={label} onFocusCapture={() => setIsPaused(true)} onBlurCapture={(event) => { if (!event.currentTarget.contains(event.relatedTarget as Node | null)) setIsPaused(false); }}>
      <div className="hero-product-stack-cards" aria-hidden="true">
        {products.slice(0, 3).map((product, index) => {
          const cover = product.images.find((image) => image.cover) ?? product.images[0];
          const image = cover ? resolveProductImage(cover.path) : null;
          const relative = (index - activeIndex + Math.min(products.length, 3)) % Math.min(products.length, 3);
          return (
            <div className={`hero-stack-card hero-stack-card-${relative}`} key={product.id}>
              {image && <Image src={image} alt="" fill sizes="(max-width: 760px) 55vw, 25vw" unoptimized />}
            </div>
          );
        })}
      </div>
      <Link className="hero-stack-active" href={`/${locale}/products/${encodeURIComponent(activeProduct.slug)}/${encodeURIComponent(activeProduct.id)}`}>
        <span className="hero-stack-image">
          {activeImage ? <Image src={activeImage} alt={activeCover?.altText ?? activeProduct.name ?? ""} fill priority sizes="(max-width: 760px) 70vw, 28vw" unoptimized /> : <span>{activeProduct.name ?? activeProduct.slug}</span>}
        </span>
        <span className="hero-stack-copy">
          <span className="hero-stack-kicker">{activeProduct.brand ?? featuredLabel}</span>
          <strong>{activeProduct.name ?? activeProduct.slug}</strong>
          <span className="hero-stack-price">{prices.length > 0 ? prices.map((price) => <span key={price.currency}>{prices.length > 1 ? `${price.currency} ` : ""}{formatPrice(price.amountMinor, price.currency, locale)}</span>) : <span>{priceMissingLabel}</span>}</span>
        </span>
      </Link>
      {products.length > 1 && <div className="hero-stack-controls">
        <button type="button" aria-label={previousLabel} onClick={() => setActiveIndex((current) => (current - 1 + products.length) % products.length)}>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6" /></svg>
        </button>
        <span aria-live="off">{activeIndex + 1} / {products.length}</span>
        <button type="button" aria-label={nextLabel} onClick={() => setActiveIndex((current) => (current + 1) % products.length)}>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6" /></svg>
        </button>
      </div>}
    </div>
  );
}
