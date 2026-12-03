"use client";

import Image from "next/image";
import { useRef, useState } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { resolveProductImage, type Product } from "@/lib/catalog";
import styles from "./product-gallery.module.css";

export function ProductGallery({ product, locale }: { product: Product; locale: Locale }) {
  const messages = getMessages(locale);
  const touchStartX = useRef<number | null>(null);
  const images = [...product.images].sort((a, b) => Number(b.cover) - Number(a.cover) || a.position - b.position);
  const availableImages = images.flatMap((image) => {
    const src = resolveProductImage(image.path);
    return src ? [{ ...image, src }] : [];
  });
  const [activeIndex, setActiveIndex] = useState(0);

  if (availableImages.length === 0) {
    return <div className={`${styles.gallery} ${styles.empty}`}>
      <span className="image-pending">{messages.productImageUnavailable}</span>
    </div>;
  }

  const currentIndex = activeIndex % availableImages.length;
  const activeImage = availableImages[currentIndex];
  const showPrevious = () => setActiveIndex((index) => (index - 1 + availableImages.length) % availableImages.length);
  const showNext = () => setActiveIndex((index) => (index + 1) % availableImages.length);
  const counter = messages.galleryImageCount.replace("{current}", String(currentIndex + 1)).replace("{total}", String(availableImages.length));

  return <section className={styles.gallery} aria-label={messages.productGalleryLabel}>
    <div className={styles.stage} onTouchStart={(event) => { touchStartX.current = event.touches[0]?.clientX ?? null; }} onTouchEnd={(event) => {
      const start = touchStartX.current;
      const end = event.changedTouches[0]?.clientX;
      touchStartX.current = null;
      if (start === null || end === undefined || availableImages.length < 2) return;
      const distance = end - start;
      if (Math.abs(distance) > 40) distance > 0 ? showPrevious() : showNext();
    }}>
      <Image
        key={activeImage.id}
        src={activeImage.src}
        alt={activeImage.altText ?? product.name ?? ""}
        fill
        sizes="(max-width: 640px) 100vw, 55vw"
        priority={currentIndex === 0}
        unoptimized
      />
      {availableImages.length > 1 && <>
        <button type="button" className={`${styles.control} ${styles.previous}`} aria-label={messages.galleryPreviousImage} onClick={showPrevious}>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6" /></svg>
        </button>
        <button type="button" className={`${styles.control} ${styles.next}`} aria-label={messages.galleryNextImage} onClick={showNext}>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6" /></svg>
        </button>
      </>}
      <span className={styles.counter} aria-live="polite" aria-atomic="true">{counter}</span>
    </div>
    {availableImages.length > 1 && <div className={styles.thumbnails} role="group" aria-label={messages.productGalleryLabel}>
      {availableImages.map((image, index) => <button key={image.id} type="button" className={`${styles.thumbnail}${index === currentIndex ? ` ${styles.selected}` : ""}`} aria-label={`${messages.galleryShowImage} ${index + 1}`} aria-pressed={index === currentIndex} onClick={() => setActiveIndex(index)}>
        <Image src={image.src} alt="" fill sizes="5rem" unoptimized />
      </button>)}
    </div>}
  </section>;
}
