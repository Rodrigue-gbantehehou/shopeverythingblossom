"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { canOpenAdmin } from "@/lib/admin-access";
import { getMessages, type Locale } from "@/lib/i18n";
import { useSession } from "@/lib/session";
import { LanguageSwitcher } from "@/components/language-switcher";
import styles from "./template-shell.module.css";

const navigationItems = [
  { key: "homeNavigation", href: "", activeFor: (path: string) => path === "/" },
  { key: "shop", href: "shop", activeFor: (path: string) => path === "/shop" || path.startsWith("/products/") || path.startsWith("/categories") },
  { key: "contactPage", href: "contact", activeFor: (path: string) => path === "/contact" },
  { key: "wishlistTitle", href: "wishlist", activeFor: (path: string) => path === "/wishlist" },
  { key: "account", href: "account", activeFor: (path: string) => path === "/account" || path.startsWith("/account/") },
] as const;

export function PrimaryNavigation({ locale }: { locale: Locale }) {
  const pathname = usePathname();
  const localizedPath = pathname.replace(/^\/(en|fr)(?=\/|$)/, "") || "/";
  const messages = getMessages(locale);
  const { isAuthenticated, isRestoring, request } = useSession();
  const [hasAdminAccess, setHasAdminAccess] = useState(false);
  const [isOpen, setIsOpen] = useState(false);
  const toggleRef = useRef<HTMLButtonElement>(null);
  const navRef = useRef<HTMLElement>(null);

  useEffect(() => {
    setIsOpen(false);
  }, [pathname]);

  useEffect(() => {
    setHasAdminAccess(false);
    if (!isAuthenticated) return;
    let current = true;
    request<{ permissions: string[] }>("/api/v1/account/permissions", {}, { requiresAuth: true })
      .then((result) => { if (current) setHasAdminAccess(canOpenAdmin(result.permissions)); })
      .catch(() => undefined);
    return () => { current = false; };
  }, [isAuthenticated, request]);

  useEffect(() => {
    const desktop = window.matchMedia("(min-width: 992px)");
    const closeOnDesktop = (event: MediaQueryListEvent) => {
      if (event.matches) setIsOpen(false);
    };
    desktop.addEventListener("change", closeOnDesktop);
    return () => desktop.removeEventListener("change", closeOnDesktop);
  }, []);

  useEffect(() => {
    if (!isOpen) return;

    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    navRef.current?.querySelector<HTMLAnchorElement>("a")?.focus();

    const handleEscape = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        setIsOpen(false);
        toggleRef.current?.focus();
        return;
      }

      if (event.key !== "Tab") return;
      const links = Array.from(navRef.current?.querySelectorAll<HTMLAnchorElement | HTMLButtonElement>("a[href], button:not([disabled])") ?? []).filter((link) => !link.closest("[inert]"));
      const first = links[0] ?? null;
      const last = links.at(-1) ?? null;
      const trigger = toggleRef.current;
      if (event.shiftKey && document.activeElement === trigger) {
        event.preventDefault();
        last?.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        trigger?.focus();
      }
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        trigger?.focus();
      }
    };

    document.addEventListener("keydown", handleEscape);
    return () => {
      document.body.style.overflow = previousOverflow;
      document.removeEventListener("keydown", handleEscape);
    };
  }, [isOpen]);

  const closeMenu = () => setIsOpen(false);

  const renderLinks = () => navigationItems.map(({ key, href, activeFor }) => <div key={href}>
    <Link className={styles.menuLink} href={`/${locale}${href ? `/${href}` : ""}`} aria-current={activeFor(localizedPath) ? "page" : undefined} onClick={closeMenu}>
      <span>{messages[key]}</span>
    </Link>
  </div>);

  const renderAdminLink = () => isAuthenticated && !isRestoring && hasAdminAccess ? (
    <Link
      className={styles.menuLink}
      href={`/${locale}/admin`}
      aria-current={localizedPath === "/admin" ? "page" : undefined}
      onClick={closeMenu}
    >
      <span>{messages.admin}</span>
    </Link>
  ) : null;

  return (
    <>
      <button
        ref={toggleRef}
        type="button"
        className={`${styles.menuToggle} ${styles.navIcon}${isOpen ? ` ${styles.menuIconOpen}` : ""}`}
        aria-label={messages.navigationLabel}
        aria-controls="primary-menu"
        aria-expanded={isOpen}
        onClick={() => setIsOpen((open) => !open)}
      >
        <span />
        <span />
        <span />
      </button>
      <button
        className={`${styles.menuBackdrop}${isOpen ? ` ${styles.menuBackdropOpen}` : ""}`}
        type="button"
        aria-label={messages.cancel}
        tabIndex={-1}
        onClick={() => { closeMenu(); toggleRef.current?.focus(); }}
        aria-hidden={!isOpen}
      />
      <nav ref={navRef} id="primary-menu" className={`${styles.menu}${isOpen ? ` ${styles.menuOpen}` : ""}`} aria-label={messages.navigationLabel}>
        <div className={styles.menuPanelHeading}>{messages.navigationLabel}</div>
        <div className={styles.menuLinks}>{renderLinks()}{renderAdminLink()}</div>
        <div className={styles.mobileMenuUtilities}><LanguageSwitcher locale={locale} /></div>
      </nav>
    </>
  );
}
