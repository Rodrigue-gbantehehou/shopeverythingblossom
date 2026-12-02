"use client";

import { useCallback, useEffect, useRef, useState, type ReactNode } from "react";

export function ProductCarousel({
  children,
  label,
  previousLabel,
  nextLabel,
}: {
  children: ReactNode;
  label: string;
  previousLabel: string;
  nextLabel: string;
}) {
  const viewportRef = useRef<HTMLDivElement>(null);
  const [canScrollPrevious, setCanScrollPrevious] = useState(false);
  const [canScrollNext, setCanScrollNext] = useState(false);

  const updateControls = useCallback(() => {
    const viewport = viewportRef.current;
    if (!viewport) return;
    setCanScrollPrevious(viewport.scrollLeft > 1);
    setCanScrollNext(viewport.scrollLeft + viewport.clientWidth < viewport.scrollWidth - 1);
  }, []);

  useEffect(() => {
    const viewport = viewportRef.current;
    if (!viewport) return;
    updateControls();
    viewport.addEventListener("scroll", updateControls, { passive: true });
    const observer = new ResizeObserver(updateControls);
    observer.observe(viewport);
    return () => {
      viewport.removeEventListener("scroll", updateControls);
      observer.disconnect();
    };
  }, [updateControls, children]);

  function scroll(direction: -1 | 1) {
    const viewport = viewportRef.current;
    const firstCard = viewport?.querySelector<HTMLElement>(".shop-card");
    if (!viewport || !firstCard) return;
    const styles = window.getComputedStyle(viewport);
    const gap = Number.parseFloat(styles.columnGap || styles.gap) || 0;
    viewport.scrollBy({ left: direction * (firstCard.getBoundingClientRect().width + gap), behavior: "smooth" });
  }

  return (
    <div className="home-product-carousel">
      <button
        className="home-product-carousel-control home-product-carousel-previous"
        type="button"
        aria-label={previousLabel}
        disabled={!canScrollPrevious}
        onClick={() => scroll(-1)}
      >
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6" /></svg>
      </button>
      <div ref={viewportRef} className="product-grid home-product-carousel-viewport" role="region" aria-label={label} tabIndex={0}>
        {children}
      </div>
      <button
        className="home-product-carousel-control home-product-carousel-next"
        type="button"
        aria-label={nextLabel}
        disabled={!canScrollNext}
        onClick={() => scroll(1)}
      >
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6" /></svg>
      </button>
    </div>
  );
}
