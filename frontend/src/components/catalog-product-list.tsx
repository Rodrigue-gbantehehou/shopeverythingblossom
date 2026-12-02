"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import { ProductCard } from "@/components/product-card";
import { getMessages, type Locale } from "@/lib/i18n";
import type { Product } from "@/lib/catalog";
import styles from "./catalog-product-list.module.css";

export function CatalogProductList({ products, locale, squareCorners = false }: { products: Product[]; locale: Locale; squareCorners?: boolean }) {
  const messages = getMessages(locale);
  const [search, setSearch] = useState("");
  const [categoryId, setCategoryId] = useState("");
  const [brand, setBrand] = useState("");
  const [availableOnly, setAvailableOnly] = useState(false);
  const [filterOpen, setFilterOpen] = useState(false);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const closeRef = useRef<HTMLButtonElement>(null);

  const categories = useMemo(() => {
    const entries = new Map<string, string>();
    for (const product of products) {
      for (const category of product.categories) {
        entries.set(category.id, category.name ?? category.slug);
      }
    }
    return [...entries].sort((a, b) => a[1].localeCompare(b[1], locale));
  }, [products, locale]);

  const brands = useMemo(() => [...new Set(products.map((product) => product.brand).filter((value): value is string => Boolean(value)))].sort((a, b) => a.localeCompare(b, locale)), [products, locale]);

  const filteredProducts = useMemo(() => {
    const term = search.trim().toLocaleLowerCase(locale);
    return products.filter((product) => {
      const matchesSearch = !term || [product.name, product.brand, product.slug, ...product.categories.map((category) => category.name ?? category.slug)]
        .some((value) => value?.toLocaleLowerCase(locale).includes(term));
      const matchesCategory = !categoryId || product.categories.some((category) => category.id === categoryId);
      const matchesBrand = !brand || product.brand === brand;
      return matchesSearch && matchesCategory && matchesBrand && (!availableOnly || product.inStock);
    });
  }, [products, search, categoryId, brand, availableOnly, locale]);

  const hasFilters = Boolean(search || categoryId || brand || availableOnly);
  const activeCount = Number(Boolean(search.trim())) + Number(Boolean(categoryId)) + Number(Boolean(brand)) + Number(availableOnly);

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

  function clearFilters() {
    setSearch("");
    setCategoryId("");
    setBrand("");
    setAvailableOnly(false);
  }

  return (
    <div className={styles.catalogContent}>
      <div className={styles.mobileToolbar}>
        <button ref={triggerRef} className={styles.filterTrigger} type="button" aria-expanded={filterOpen} aria-controls="catalog-filter-panel" onClick={() => setFilterOpen(true)}>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h9m4 0h3M4 17h3m4 0h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/></svg>
          <span>{messages.showFilters}</span>
          {activeCount > 0 && <span className={styles.activeCount}>{activeCount}</span>}
        </button>
        <span className={styles.mobileResultCount}>{filteredProducts.length} {filteredProducts.length === 1 ? messages.product.toLocaleLowerCase(locale) : messages.totalProducts}</span>
      </div>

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
          <input type="search" value={search} placeholder={messages.searchProductsPlaceholder} onChange={(event) => setSearch(event.target.value)} />
        </label>
        {categories.length > 0 && (
          <label className={styles.selectField}>
            <span>{messages.filterCategory}</span>
            <select value={categoryId} onChange={(event) => setCategoryId(event.target.value)}>
              <option value="">{messages.filterAll}</option>
              {categories.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
            </select>
          </label>
        )}
        {brands.length > 0 && (
          <label className={styles.selectField}>
            <span>{messages.filterBrand}</span>
            <select value={brand} onChange={(event) => setBrand(event.target.value)}>
              <option value="">{messages.filterAll}</option>
              {brands.map((name) => <option key={name} value={name}>{name}</option>)}
            </select>
          </label>
        )}
        <label className={styles.availabilityField}>
          <input type="checkbox" checked={availableOnly} onChange={(event) => setAvailableOnly(event.target.checked)} />
          <span>{messages.filterAvailableOnly}</span>
        </label>
        {hasFilters && <button className={styles.clearButton} type="button" onClick={clearFilters}>{messages.clearFilters}</button>}
        <div className={styles.drawerFooter}>
          <button type="button" onClick={closeFilters}>
            {filteredProducts.length === 1 ? messages.applyFiltersSingle : messages.applyFilters.replace("{count}", String(filteredProducts.length))}
          </button>
        </div>
      </div>

      <div className={styles.resultsMeta} aria-live="polite">
        <span>{filteredProducts.length} {filteredProducts.length === 1 ? messages.product.toLocaleLowerCase(locale) : messages.totalProducts}</span>
      </div>

      {filteredProducts.length > 0 ? (
        <div className={`product-grid ${styles.productGrid}`}>
          {filteredProducts.map((product) => <ProductCard key={product.id} product={product} locale={locale} squareCorners={squareCorners} />)}
        </div>
      ) : (
        <p className={styles.emptyResults} role="status">{messages.filterNoResults}</p>
      )}
    </div>
  );
}
