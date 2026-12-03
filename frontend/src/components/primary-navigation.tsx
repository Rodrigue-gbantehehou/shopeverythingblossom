"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { getMessages, type Locale } from "@/lib/i18n";
import { useSession } from "@/lib/session";
import { LanguageSwitcher } from "@/components/language-switcher";
import { MarketSelector } from "@/components/market-selector";
import styles from "./template-shell.module.css";

const navigationItems = [
  { key: "homeNavigation", href: "", activeFor: (path: string) => path === "/" },
  { key: "shop", href: "shop", activeFor: (path: string) => path === "/shop" || path.startsWith("/products/") || path.startsWith("/categories") },
  { key: "contactPage", href: "contact", activeFor: (path: string) => path === "/contact" },
  { key: "wishlistTitle", href: "wishlist", activeFor: (path: string) => path === "/wishlist" },
  { key: "account", href: "account", activeFor: (path: string) => path === "/account" || path.startsWith("/account/") },
] as const;

export function PrimaryNavigation({ locale, contactEmail, whatsappHref }: { locale: Locale; contactEmail: string | null; whatsappHref: string | null }) {
  const pathname = usePathname();
  const localizedPath = pathname.replace(/^\/(en|fr)(?=\/|$)/, "") || "/";
  const messages = getMessages(locale);
  const { isAuthenticated, isRestoring } = useSession();
  const [isOpen, setIsOpen] = useState(false);
  const [isSidebarOpen, setIsSidebarOpen] = useState(false);
  const toggleRef = useRef<HTMLButtonElement>(null);
  const sidebarToggleRef = useRef<HTMLButtonElement>(null);
  const sidebarCloseRef = useRef<HTMLButtonElement>(null);
  const navRef = useRef<HTMLElement>(null);

  useEffect(() => {
    setIsOpen(false);
  }, [pathname]);

  useEffect(() => {
    if (!isOpen && !isSidebarOpen) return;

    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    if (isSidebarOpen) sidebarCloseRef.current?.focus();
    else navRef.current?.querySelector<HTMLAnchorElement>("a")?.focus();

    const handleEscape = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        if (isSidebarOpen) {
          setIsSidebarOpen(false);
          sidebarToggleRef.current?.focus();
        } else {
          setIsOpen(false);
          toggleRef.current?.focus();
        }
        return;
      }

      if (event.key !== "Tab") return;
      const activePanel = isSidebarOpen ? document.getElementById("header-sidebar") : navRef.current;
      const links = Array.from(activePanel?.querySelectorAll<HTMLAnchorElement | HTMLButtonElement>("a[href], button:not([disabled])") ?? []).filter((link) => !link.closest("[inert]"));
      const first = links[0] ?? null;
      const last = links.at(-1) ?? null;
      const trigger = isSidebarOpen ? sidebarToggleRef.current : toggleRef.current;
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
  }, [isOpen, isSidebarOpen]);

  const closeMenu = () => { setIsOpen(false); setIsSidebarOpen(false); };

  const renderLinks = () => navigationItems.map(({ key, href, activeFor }, index) => (
    <Link key={href} className={`${styles.menuLink} wow fadeInUp`} data-wow-delay={`${0.2 + index * 0.1}s`} data-wow-duration="0.8s" href={`/${locale}${href ? `/${href}` : ""}`} aria-current={activeFor(localizedPath) ? "page" : undefined} onClick={closeMenu}><span>{messages[key]}</span></Link>
  ));

  const renderAdminLink = () => isAuthenticated && !isRestoring ? (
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
        ref={sidebarToggleRef}
        type="button"
        className={styles.sidebarToggle}
        aria-label={messages.navigationLabel}
        aria-controls="header-sidebar"
        aria-expanded={isSidebarOpen}
        onClick={() => setIsSidebarOpen((open) => !open)}
      >
        <span /><span /><span />
      </button>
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
        className={`${styles.menuBackdrop}${isOpen || isSidebarOpen ? ` ${styles.menuBackdropOpen}` : ""}`}
        type="button"
        aria-label={messages.cancel}
        tabIndex={isOpen || isSidebarOpen ? 0 : -1}
        onClick={() => { const wasSidebar = isSidebarOpen; closeMenu(); (wasSidebar ? sidebarToggleRef : toggleRef).current?.focus(); }}
        aria-hidden={!isOpen && !isSidebarOpen}
      />
      <nav ref={navRef} id="primary-menu" className={`${styles.menu}${isOpen ? ` ${styles.menuOpen}` : ""}`} aria-label={messages.navigationLabel}>
        <div className={styles.menuLinks}>{renderLinks()}{renderAdminLink()}</div>
        <div className={styles.mobileMenuUtilities}><MarketSelector locale={locale} /><LanguageSwitcher locale={locale} /></div>
      </nav>
      <aside id="header-sidebar" className={`${styles.sidebar}${isSidebarOpen ? ` ${styles.sidebarOpen}` : ""}`} aria-label={messages.navigationLabel} aria-hidden={!isSidebarOpen}>
        <button ref={sidebarCloseRef} type="button" className={styles.sidebarClose} aria-label={messages.cancel} onClick={() => { setIsSidebarOpen(false); sidebarToggleRef.current?.focus(); }}>×</button>
        <Link href={`/${locale}`} className={styles.sidebarWordmark} onClick={closeMenu}>EVERYTHING<br />BLOSSOM</Link>
        <p className={styles.sidebarDescription}>{messages.siteDescription}</p>
        <section className={styles.sidebarWidget} aria-labelledby="sidebar-contact-title">
          <h2 id="sidebar-contact-title" className={styles.sidebarTitle}>{messages.sidebarContact}</h2>
          <p>{messages.contactWaysDescription}</p>
          {contactEmail && <a className={styles.sidebarDetail} href={`mailto:${contactEmail}`}>{contactEmail}</a>}
          {whatsappHref && <a className={styles.sidebarDetail} href={whatsappHref} target="_blank" rel="noopener noreferrer">WhatsApp</a>}
          <Link className={styles.sidebarAction} href={`/${locale}/contact`} onClick={closeMenu}>{messages.contactPage}</Link>
        </section>
        <section className={styles.sidebarWidget} aria-labelledby="sidebar-newsletter-title">
          <h2 id="sidebar-newsletter-title" className={styles.sidebarTitle}>{messages.sidebarNewsletter}</h2>
          <p>{messages.newsletterDescription}</p>
          <button className={styles.sidebarAction} type="button" onClick={() => { window.dispatchEvent(new Event("blossom:open-newsletter")); closeMenu(); }}>{messages.newsletterSignUp}</button>
        </section>
        <div className={styles.sidebarLanguage}><LanguageSwitcher locale={locale} /></div>
      </aside>
    </>
  );
}
