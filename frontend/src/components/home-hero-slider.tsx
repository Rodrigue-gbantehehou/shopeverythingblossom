"use client";

import Image from "next/image";
import Link from "next/link";
import { useCallback, useEffect, useRef, useState } from "react";

export type HeroSlide = {
  id: string;
  kind: "product" | "message";
  imageCandidates: string[];
  imageAlt: string;
  kicker: string | null;
  heading: string;
  body: string | null;
  priceLabel: string;
  href: string;
  ctaLabel: string;
};

/** API-product carousel. It rotates at the approved interval and pauses for keyboard focus or reduced motion. */
export function HomeHeroSlider({ slides, previousLabel, nextLabel, slideLabel }: { slides: HeroSlide[]; previousLabel: string; nextLabel: string; slideLabel: string }) {
  const [index, setIndex] = useState(0);
  const [focused, setFocused] = useState(false);
  const [motionAllowed, setMotionAllowed] = useState(false);
  const [imageIndexes, setImageIndexes] = useState<Record<string, number>>({});
  const [imageOrientations, setImageOrientations] = useState<Record<string, "portrait" | "landscape">>({});
  const touchStart = useRef<number | null>(null);
  const count = slides.length;
  const go = useCallback((next: number) => setIndex((next + count) % count), [count]);

  useEffect(() => {
    const preference = window.matchMedia("(prefers-reduced-motion: no-preference)");
    const updatePreference = () => setMotionAllowed(preference.matches);
    updatePreference();
    preference.addEventListener("change", updatePreference);
    return () => preference.removeEventListener("change", updatePreference);
  }, []);

  useEffect(() => {
    if (count < 2 || focused || !motionAllowed) return;
    const timer = window.setInterval(() => {
      if (document.visibilityState === "visible") setIndex((current) => (current + 1) % count);
    }, 5000);
    return () => window.clearInterval(timer);
  }, [count, focused, motionAllowed]);

  return <div className="hs-banner" aria-roledescription="carousel" onFocusCapture={() => setFocused(true)} onBlurCapture={(event) => { if (!event.currentTarget.contains(event.relatedTarget as Node | null)) setFocused(false); }}
    onTouchStart={(event) => { touchStart.current = event.touches[0]?.clientX ?? null; }}
    onTouchEnd={(event) => {
      const start = touchStart.current; const end = event.changedTouches[0]?.clientX; touchStart.current = null;
      if (start === null || end === undefined || count < 2) return;
      if (Math.abs(end - start) > 40) go(end < start ? index + 1 : index - 1);
    }}>
    {slides.map((slide, position) => {
      const imageIndex = imageIndexes[slide.id] ?? 0;
      const image = slide.imageCandidates[imageIndex];
      return <div key={slide.id} className={`hs-slide ${slide.kind === "message" ? "hs-slide-message" : "hs-slide-product"}`} data-active={position === index} data-image-orientation={imageOrientations[slide.id] ?? "portrait"} aria-hidden={position !== index} role="group" aria-roledescription="slide" aria-label={slideLabel.replace("{current}", String(position + 1)).replace("{total}", String(count))}>
      {slide.kind === "product" && image && <div className="hs-slide-media">
        <Image key={image} src={image} alt={slide.imageAlt} fill sizes="(max-width: 640px) 72vw, (max-width: 900px) 42vw, 34vw" priority={position === 0} onLoad={(event) => setImageOrientations((current) => ({ ...current, [slide.id]: event.currentTarget.naturalHeight > event.currentTarget.naturalWidth ? "portrait" : "landscape" }))} onError={() => setImageIndexes((current) => ({ ...current, [slide.id]: Math.min((current[slide.id] ?? 0) + 1, slide.imageCandidates.length) }))} />
      </div>}
      <div className="hs-slide-copy">
        {slide.kicker && <span className="hs-kicker">{slide.kicker}</span>}
        {position === 0 ? <h1 id="home-title">{slide.heading}</h1> : <h2>{slide.heading}</h2>}
        {slide.body && <p>{slide.body}</p>}
        {slide.kind === "product" && <p className="hs-price">{slide.priceLabel}</p>}
        <Link className="hs-cta" href={slide.href} tabIndex={position === index ? 0 : -1}>{slide.ctaLabel} <span aria-hidden="true">→</span></Link>
      </div>
    </div>;
    })}
    {count > 1 && <>
      <div className="hs-dots">
        {slides.map((slide, position) => <button key={slide.id} type="button" aria-label={slideLabel.replace("{current}", String(position + 1)).replace("{total}", String(count))} aria-current={position === index} onClick={() => go(position)} />)}
      </div>
      <div className="hs-arrows">
        <button type="button" aria-label={previousLabel} onClick={() => go(index - 1)}><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6" /></svg></button>
        <button type="button" aria-label={nextLabel} onClick={() => go(index + 1)}><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6" /></svg></button>
      </div>
    </>}
  </div>;
}
