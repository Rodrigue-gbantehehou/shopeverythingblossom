"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import Image from "next/image";
import { usePathname } from "next/navigation";
import { getMessages, type Locale } from "@/lib/i18n";
import { useSession } from "@/lib/session";
import { LanguageSwitcher } from "@/components/language-switcher";
import { formatPrice, resolveProductImage, type Category, type Product } from "@/lib/catalog";
import styles from "./template-shell.module.css";

const navigationItems = [
  { key: "homeNavigation", href: "", activeFor: (path: string) => path === "/" },
  { key: "shop", href: "shop", activeFor: (path: string) => path === "/shop" || path.startsWith("/products/") || path.startsWith("/categories") },
  { key: "contactPage", href: "contact", activeFor: (path: string) => path === "/contact" },
  { key: "wishlistTitle", href: "wishlist", activeFor: (path: string) => path === "/wishlist" },
  { key: "account", href: "account", activeFor: (path: string) => path === "/account" || path.startsWith("/account/") },
] as const;

export function PrimaryNavigation({ locale, contactEmail, whatsappHref, categories, spotlightProduct }: { locale: Locale; contactEmail: string | null; whatsappHref: string | null; categories: Category[]; spotlightProduct: Product | null }) {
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
  const shopNavRef = useRef<HTMLDivElement>(null);
  const [categoriesOpen, setCategoriesOpen] = useState(false);

  useEffect(() => {
    setIsOpen(false);
    setCategoriesOpen(false);
  }, [pathname]);

  useEffect(() => {
    if (!categoriesOpen) return;
    const closeOnOutsideClick = (event: PointerEvent) => {
      if (event.target instanceof Node && !shopNavRef.current?.contains(event.target)) setCategoriesOpen(false);
    };
    const closeOnEscape = (event: KeyboardEvent) => {
      if (event.key === "Escape") setCategoriesOpen(false);
    };
    document.addEventListener("pointerdown", closeOnOutsideClick);
    document.addEventListener("keydown", closeOnEscape);
    return () => {
      document.removeEventListener("pointerdown", closeOnOutsideClick);
      document.removeEventListener("keydown", closeOnEscape);
    };
  }, [categoriesOpen]);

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

  const renderDepartments = () => {
    const departments = categories.filter((category) => category.parentId === null);
    return <div className={styles.departmentPanel} id="shop-departments-panel" hidden={!categoriesOpen}>
      <div className={styles.departmentPanelHeader}>
        <p>{messages.shop}</p>
        <Link href={`/${locale}/shop`} onClick={closeMenu}>{messages.allProducts}</Link>
      </div>
      <div className={`${styles.departmentContent}${spotlightProduct ? ` ${styles.departmentContentWithSpotlight}` : ""}`}>
        {departments.length > 0 ? <div className={styles.departmentGrid}>
          {departments.map((department) => <section className={styles.departmentColumn} key={department.id}>
            <Link className={styles.departmentTitle} href={`/${locale}/shop?category=${encodeURIComponent(department.id)}`} onClick={closeMenu}>{department.name ?? department.slug}</Link>
            <ul>{categories.filter((category) => category.parentId === department.id).map((category) => <li key={category.id}>
              <Link href={`/${locale}/shop?category=${encodeURIComponent(category.id)}`} onClick={closeMenu}>{category.name ?? category.slug}</Link>
            </li>)}</ul>
          </section>)}
        </div> : <Link className={styles.allDepartmentsLink} href={`/${locale}/categories`} onClick={closeMenu}>{messages.allDepartments}</Link>}
        {spotlightProduct && (() => {
          const image = [...spotlightProduct.images].sort((a, b) => Number(b.cover) - Number(a.cover) || a.position - b.position)[0];
          const imageUrl = image ? resolveProductImage(image.path) : null;
          if (!imageUrl) return null;
          const hasPromotion = spotlightProduct.variants.some((variant) => variant.promotion);
          const productHref = `/${locale}/products/${encodeURIComponent(spotlightProduct.slug)}/${encodeURIComponent(spotlightProduct.id)}`;
          const price = Object.values(spotlightProduct.pricesFrom)[0];
          return <Link className={styles.departmentSpotlight} href={productHref} onClick={closeMenu}>
            <span className={styles.spotlightEyebrow}>{hasPromotion ? messages.storePromoBadge : messages.featured}</span>
            <span className={styles.spotlightImage}><Image src={imageUrl} alt={image.altText ?? spotlightProduct.name ?? ""} fill sizes="(max-width: 1200px) 28vw, 18vw" unoptimized /></span>
            <span className={styles.spotlightName}>{spotlightProduct.name ?? spotlightProduct.slug}</span>
            {price && <span className={styles.spotlightPrice}>{formatPrice(price.amountMinor, price.currency, locale)}</span>}
          </Link>;
        })()}
      </div>
      <Link className={styles.departmentFooterLink} href={`/${locale}/categories`} onClick={closeMenu}>{messages.allDepartments}</Link>
    </div>;
  };

  const renderLinks = () => navigationItems.map(({ key, href, activeFor }, index) => {
    const link = <Link className={`${styles.menuLink} wow fadeInUp`} data-wow-delay={`${0.2 + index * 0.1}s`} data-wow-duration="0.8s" href={`/${locale}${href ? `/${href}` : ""}`} aria-current={activeFor(localizedPath) ? "page" : undefined} onClick={closeMenu}><span>{messages[key]}</span></Link>;
    if (key !== "shop") return <div key={href}>{link}</div>;
    return <div className={styles.shopNavItem} key={href} ref={shopNavRef}>
      <div className={styles.shopNavControls}>{link}<button className={styles.departmentToggle} type="button" aria-label={categoriesOpen ? messages.collapseDepartments : messages.expandDepartments} aria-controls="shop-departments-panel" aria-expanded={categoriesOpen} onClick={() => setCategoriesOpen((open) => !open)}>
        <svg viewBox="0 0 16 16" aria-hidden="true"><path d="m3.5 6 4.5 4 4.5-4" /></svg>
      </button></div>
      {renderDepartments()}
    </div>;
  });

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
        <div className={styles.mobileMenuUtilities}><LanguageSwitcher locale={locale} /></div>
      </nav>
      <aside id="header-sidebar" className={`${styles.sidebar}${isSidebarOpen ? ` ${styles.sidebarOpen}` : ""}`} aria-label={messages.navigationLabel} aria-hidden={!isSidebarOpen}>
        <button ref={sidebarCloseRef} type="button" className={styles.sidebarClose} aria-label={messages.cancel} onClick={() => { setIsSidebarOpen(false); sidebarToggleRef.current?.focus(); }}>×</button>
        <Link href={`/${locale}`} className={styles.sidebarWordmark} onClick={closeMenu} aria-label={messages.homeLabel}>
          <Image src="/brand/blossom-treasure-cosmetics-20261206.png" alt="" width={689} height={278} />
        </Link>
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
