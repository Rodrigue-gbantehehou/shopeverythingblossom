"use client";

import Image from "next/image";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { formatPrice, resolveProductImage } from "@/lib/catalog";
import { useCart, type CartItem } from "@/lib/cart";
import { getMessages, type Locale } from "@/lib/i18n";
import styles from "./cart-panel.module.css";

export function CartPanel({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const pathname = usePathname();
  const { cart, itemCount, isLoading, hasError, refresh, update, remove } = useCart();
  const [isOpen, setIsOpen] = useState(false);
  const [error, setError] = useState("");
  const [changingProduct, setChangingProduct] = useState<string | null>(null);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const panelRef = useRef<HTMLElement>(null);

  useEffect(() => setIsOpen(false), [pathname]);

  // Open the drawer after "Add to bag" (cards and product page) so the customer sees the result.
  useEffect(() => {
    const open = () => setIsOpen(true);
    window.addEventListener("seb:cart-item-added", open);
    return () => window.removeEventListener("seb:cart-item-added", open);
  }, []);

  useEffect(() => {
    if (!isOpen) return;
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    panelRef.current?.querySelector<HTMLButtonElement>("[data-cart-close]")?.focus();

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") {
        setIsOpen(false);
        triggerRef.current?.focus();
        return;
      }
      if (event.key !== "Tab") return;
      const elements = panelRef.current?.querySelectorAll<HTMLElement>("a[href], button:not([disabled])");
      if (!elements?.length) return;
      const first = elements.item(0);
      const last = elements.item(elements.length - 1);
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    };

    document.addEventListener("keydown", onKeyDown);
    return () => {
      document.body.style.overflow = previousOverflow;
      document.removeEventListener("keydown", onKeyDown);
    };
  }, [isOpen]);

  async function changeQuantity(item: CartItem, quantity: number) {
    if (changingProduct !== null) return;
    setError("");
    setChangingProduct(item.product.id);
    try { await update(item.product.id, quantity); }
    catch { setError(messages.requestFailed); }
    finally { setChangingProduct(null); }
  }

  async function removeItem(item: CartItem) {
    if (changingProduct !== null) return;
    setError("");
    setChangingProduct(item.product.id);
    try { await remove(item.product.id); }
    catch { setError(messages.requestFailed); }
    finally { setChangingProduct(null); }
  }

  return (
    <>
      <button
        ref={triggerRef}
        type="button"
        className={styles.cartTrigger}
        aria-label={`${messages.cartTitle}${itemCount ? `, ${itemCount}` : ""}`}
        aria-controls="cart-drawer"
        aria-expanded={isOpen}
        onClick={() => setIsOpen(true)}
      >
        <span className={`${styles.cartIcon} feather icon-shopping-cart`} aria-hidden="true" />
        {itemCount > 0 && <span className={styles.cartBadge} aria-live="polite">{itemCount}</span>}
      </button>

      <button
        className={`${styles.backdrop}${isOpen ? ` ${styles.backdropOpen}` : ""}`}
        type="button"
        tabIndex={isOpen ? 0 : -1}
        aria-label={messages.closeCart}
        aria-hidden={!isOpen}
        onClick={() => { setIsOpen(false); triggerRef.current?.focus(); }}
      />

      <aside
        ref={panelRef}
        id="cart-drawer"
        className={`${styles.drawer}${isOpen ? ` ${styles.drawerOpen}` : ""}`}
        role="dialog"
        aria-modal={isOpen || undefined}
        aria-labelledby="cart-drawer-title"
        aria-hidden={!isOpen}
      >
        <button data-cart-close type="button" className={styles.closeButton} aria-label={messages.closeCart} onClick={() => { setIsOpen(false); triggerRef.current?.focus(); }}>×</button>
        <div className={styles.drawerBody}>
          <div className={styles.sidebarCartWrapper}>
            <h2 id="cart-drawer-title" className={styles.drawerTitle}>
              {messages.cartTitle}
              <span className={styles.countBadge}>{itemCount}</span>
            </h2>

            <div className={styles.sidebarCart}>
              {isLoading ? <p className={styles.stateMessage} role="status">{messages.loading}</p> : hasError ? (
                <div className={styles.stateMessage}>
                  <p role="alert">{messages.cartUnavailable}</p>
                  <button type="button" className={styles.textButton} onClick={() => void refresh().catch(() => undefined)}>{messages.retry}</button>
                </div>
              ) : !cart || cart.items.length === 0 ? (
                <div className={styles.stateMessage}>
                  <p>{messages.emptyCart}</p>
                  <Link className={styles.textButton} href={`/${locale}/shop`}>{messages.continueShopping}</Link>
                </div>
              ) : (
                <>
                  <ul className={styles.itemList}>
                    {cart.items.map((item) => {
                      const cover = [...item.product.images].sort((a, b) => Number(b.cover) - Number(a.cover) || a.position - b.position)[0];
                      const image = cover ? resolveProductImage(cover.path) : null;
                      const name = item.product.name ?? item.product.slug;
                      const isChanging = changingProduct === item.product.id;
                      return (
                        <li className={styles.item} key={item.product.id}>
                          <div className={styles.itemWidget}>
                            <Link className={styles.media} href={`/${locale}/products/${encodeURIComponent(item.product.slug)}/${encodeURIComponent(item.product.id)}`} aria-label={name}>
                              {image ? <Image src={image} alt={cover?.altText ?? name} fill sizes="80px" /> : <span aria-hidden="true">{name.slice(0, 1).toUpperCase()}</span>}
                            </Link>
                            <div className={styles.itemContent}>
                              <Link className={styles.itemTitle} href={`/${locale}/products/${encodeURIComponent(item.product.slug)}/${encodeURIComponent(item.product.id)}`}>{name}</Link>
                              <p className={styles.productDetails}></p>
                              <div className={styles.itemControls}>
                                <div className={styles.quantityControl} aria-label={messages.quantity}>
                                  <button type="button" aria-label={messages.decreaseQuantity} disabled={isChanging || item.quantity <= 1} onClick={() => void changeQuantity(item, item.quantity - 1)}>−</button>
                                  <span aria-live="polite">{isChanging ? "…" : item.quantity}</span>
                                  <button type="button" aria-label={messages.increaseQuantity} disabled={isChanging || !item.available || item.quantity >= item.product.stockQuantity} onClick={() => void changeQuantity(item, item.quantity + 1)}>+</button>
                                </div>
                                <strong className={styles.itemPrice}>{formatPrice(item.lineTotal.amountMinor, item.lineTotal.currency, locale)}</strong>
                              </div>
                              {!item.available && <p className={styles.unavailable}>{messages.outOfStock}</p>}
                            </div>
                            <button type="button" className={styles.removeButton} aria-label={`${messages.removeFromBag}: ${name}`} disabled={isChanging} onClick={() => void removeItem(item)}>×</button>
                          </div>
                        </li>
                      );
                    })}
                  </ul>
                  {error && <p className={styles.errorMessage} role="alert">{error}</p>}
                  <div className={styles.totals}>
                    {cart.totalsByCurrency.map((total) => (
                      <p key={total.currency}><span>{messages.subtotal} · {total.currency}</span><strong>{formatPrice(total.subtotalMinor, total.currency, locale)}</strong></p>
                    ))}
                  </div>
                  <div className={styles.drawerActions}>
                    <a className={styles.checkoutButton} href={`/${locale}/checkout`}>{messages.checkout}</a>
                    <Link className={styles.viewCartButton} href={`/${locale}/cart`}>{messages.viewCart}</Link>
                    <p>{messages.checkoutUnavailable}</p>
                  </div>
                </>
              )}
            </div>
          </div>
        </div>
      </aside>
    </>
  );
}
