"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import { ProductCard } from "@/components/product-card";
import { getMessages, type Locale } from "@/lib/i18n";
import type { Category, Product, ProductFilters } from "@/lib/catalog";
import styles from "./catalog-product-list.module.css";

export function CatalogProductList({ products, locale, squareCorners = false, brands, categories, filters, totalItems }: { products: Product[]; locale: Locale; squareCorners?: boolean; brands: string[]; categories: Category[]; filters: ProductFilters; totalItems: number }) {
  const messages = getMessages(locale);
  const [filterOpen, setFilterOpen] = useState(false);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const closeRef = useRef<HTMLButtonElement>(null);

  const hasFilters = Boolean(filters.q || filters.category || filters.brand || filters.inStock);
  const activeCount = Number(Boolean(filters.q)) + Number(Boolean(filters.category)) + Number(Boolean(filters.brand)) + Number(Boolean(filters.inStock));

  useEffect(() => {
    if (!filterOpen) return;
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    closeRef.current?.focus();
    function onKeyDown(event: KeyboardEvent) {
      if (event.key === "Escape") {
        setFilterOpen(false);
        requestAnimationFrame(() => triggerRef.current?.focus());
        return;
      }
      if (event.key !== "Tab") return;
      const panel = closeRef.current?.closest("[role='dialog']");
      const focusable = panel?.querySelectorAll<HTMLElement>("button:not(:disabled), input:not(:disabled), select:not(:disabled), a[href]");
      if (!focusable?.length) return;
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    }
    window.addEventListener("keydown", onKeyDown);
    return () => {
      document.body.style.overflow = previousOverflow;
      window.removeEventListener("keydown", onKeyDown);
    };
  }, [filterOpen]);

  function closeFilters() {
    setFilterOpen(false);
    requestAnimationFrame(() => triggerRef.current?.focus());
  }

  return (
    <div className={styles.catalogContent}>
      <div className={styles.mobileToolbar}>
        <button ref={triggerRef} className={styles.filterTrigger} type="button" aria-expanded={filterOpen} aria-controls="catalog-filter-panel" onClick={() => setFilterOpen(true)}>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h9m4 0h3M4 17h3m4 0h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/></svg>
          <span>{messages.showFilters}</span>
          {activeCount > 0 && <span className={styles.activeCount}>{activeCount}</span>}
        </button>
        <span className={styles.mobileResultCount}>{totalItems} {messages.filterResultCount}</span>
      </div>

      <form action={`/${locale}/shop`} method="get">
      {filterOpen && <button className={styles.drawerBackdrop} type="button" tabIndex={-1} aria-label={messages.closeFilters} onClick={closeFilters} />}

      <div className={`${styles.filterPanel}${filterOpen ? ` ${styles.filterPanelOpen}` : ""}`} id="catalog-filter-panel" role={filterOpen ? "dialog" : undefined} aria-modal={filterOpen ? true : undefined} aria-label={messages.filtersTitle}>
        <div className={styles.drawerHeader}>
          <h2>{messages.filtersTitle}</h2>
          <button ref={closeRef} type="button" className={styles.drawerClose} aria-label={messages.closeFilters} onClick={closeFilters}>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
          </button>
        </div>
        <label className={styles.searchField}>
          <span>{messages.searchProducts}</span>
          <input type="search" name="q" defaultValue={filters.q ?? ""} placeholder={messages.searchProductsPlaceholder} />
        </label>
        <div className={styles.selectRow}>
          {categories.length > 0 && (
            <label className={styles.selectField}>
              <span>{messages.filterCategory}</span>
              <select name="category" defaultValue={filters.category ?? ""}>
                <option value="">{messages.filterAll}</option>
                {categories.map((category) => <option key={category.id} value={category.id}>{category.name ?? category.slug}</option>)}
              </select>
            </label>
          )}
          {brands.length > 0 && (
            <label className={styles.selectField}>
              <span>{messages.filterBrand}</span>
              <select name="brand" defaultValue={filters.brand ?? ""}>
                <option value="">{messages.filterAll}</option>
                {brands.map((name) => <option key={name} value={name}>{name}</option>)}
              </select>
            </label>
          )}
        </div>
        <label className={styles.availabilityField}>
          <span>{messages.filterAvailability}</span>
          <select name="inStock" defaultValue={filters.inStock ?? ""}>
            <option value="">{messages.filterAll}</option>
            <option value="true">{messages.filterAvailableOnly}</option>
            <option value="false">{messages.filterUnavailableOnly}</option>
          </select>
        </label>
        {hasFilters && <Link className={styles.clearButton} href={`/${locale}/shop`}>{messages.clearFilters}</Link>}
        <button className={styles.desktopApply} type="submit">{messages.applyFilters.replace("{count}", String(totalItems))}</button>
        {hasFilters && <Link className={`${styles.clearButton} ${styles.mobileClearButton}`} href={`/${locale}/shop`}>{messages.clearFilters}</Link>}
        <div className={styles.drawerFooter}>
          <button type="submit">{totalItems === 1 ? messages.applyFiltersSingle : messages.applyFilters.replace("{count}", String(totalItems))}</button>
        </div>
      </div>
      </form>

      <div className={styles.resultsMeta} aria-live="polite">
        <span>{totalItems} {totalItems === 1 ? messages.product.toLocaleLowerCase(locale) : messages.totalProducts}</span>
      </div>

      {products.length > 0 ? (
        <div className={`product-grid ${styles.productGrid}`}>
          {products.map((product) => <ProductCard key={product.id} product={product} locale={locale} />)}
        </div>
      ) : (
        <p className={styles.emptyResults} role="status">{messages.filterNoResults}</p>
      )}
    </div>
  );
}
