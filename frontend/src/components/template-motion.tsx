"use client";

import { useCallback, useEffect, useRef } from "react";
import Script from "next/script";
import { usePathname } from "next/navigation";

type WowInstance = { init: () => void; stop: () => void };
type WowConstructor = new (options: {
  boxClass: string;
  animateClass: string;
  offset: number;
  mobile: boolean;
  live: boolean;
  resetAnimation: boolean;
}) => WowInstance;

declare global {
  interface Window {
    WOW?: WowConstructor;
  }
}

export function TemplateMotion() {
  const pathname = usePathname();
  const instance = useRef<WowInstance | null>(null);

  const startAnimations = useCallback(() => {
    const Wow = window.WOW;
    if (!Wow) return;

    instance.current?.stop();
    instance.current = null;

    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;

    const nextInstance = new Wow({
      boxClass: "wow",
      animateClass: "animated",
      offset: 50,
      mobile: false,
      live: false,
      resetAnimation: true,
    });
    nextInstance.init();
    instance.current = nextInstance;
  }, []);

  useEffect(() => {
    startAnimations();
  }, [pathname, startAnimations]);

  useEffect(() => () => instance.current?.stop(), []);

  // Start WOW from the React effect above. Its onReady callback can run before
  // the route has hydrated and writes inline styles that cause hydration errors.
  return <Script src="/template/wow.min.js" strategy="afterInteractive" />;
}
