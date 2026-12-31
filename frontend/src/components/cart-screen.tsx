"use client";

import Image from "next/image";
import Link from "next/link";
import { useState, type FormEvent } from "react";
import { formatPrice, resolveProductImage } from "@/lib/catalog";
import { useCart, type CartItem } from "@/lib/cart";
import { ApiRequestError } from "@/lib/session";
import { getMessages, type Locale } from "@/lib/i18n";
import styles from "./cart-screen.module.css";

export function CartScreen({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const { cart, isLoading, hasError, refresh, update, remove, applyCoupon, removeCoupon } = useCart();
  const [error, setError] = useState("");
  const [couponCode, setCouponCode] = useState("");
  const [couponError, setCouponError] = useState("");
  const [couponBusy, setCouponBusy] = useState(false);
  const [changingProduct, setChangingProduct] = useState<string | null>(null);

  async function changeQuantity(item: CartItem, quantity: number) {
    if (changingProduct !== null) return;
    setError("");
    setChangingProduct(item.product.id);
    try { await update(item.product.id, quantity); }
    catch { setError(messages.requestFailed); }
    finally { setChangingProduct(null); }
  }

  async function removeLine(item: CartItem) {
    if (changingProduct !== null) return;
    setError("");
    setChangingProduct(item.product.id);
    try { await remove(item.product.id); }
    catch { setError(messages.requestFailed); }
    finally { setChangingProduct(null); }
  }

  async function submitCoupon(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (couponBusy) return;
    setCouponBusy(true); setCouponError("");
    try { await applyCoupon(couponCode.trim()); setCouponCode(""); }
    catch (reason) { setCouponError(reason instanceof ApiRequestError && reason.code === "coupon_no_eligible_items" ? messages.storePromoCouponOnlyFullPrice : reason instanceof ApiRequestError && reason.code === "coupon_exhausted" ? messages.couponExhausted : reason instanceof ApiRequestError && reason.code === "rate_limit_exceeded" ? messages.couponTooManyTries : reason instanceof ApiRequestError && reason.code === "coupon_unavailable" ? messages.couponInvalid : reason instanceof ApiRequestError && (reason.code === "coupon_configuration_invalid" || reason.code === "coupon_currency_mismatch") ? messages.couponUnavailable : reason instanceof ApiRequestError && reason.code === "cart_empty" ? messages.couponCartEmpty : messages.requestFailed); }
    finally { setCouponBusy(false); }
  }

  async function clearCoupon() {
    if (couponBusy) return;
    setCouponBusy(true); setCouponError("");
    try { await removeCoupon(); }
    catch { setCouponError(messages.requestFailed); }
    finally { setCouponBusy(false); }
  }

  return (
    <main id="main-content" className={styles.cartPage}>
      <section className={styles.banner} aria-labelledby="cart-title">
        <div className={styles.bannerInner}>
          <p className={styles.bannerEyebrow}>{messages.cart}</p>
          <h1 id="cart-title">{messages.cartTitle}</h1>
          <nav aria-label={messages.informationSection}>
            <ol className={styles.breadcrumb}>
              <li><Link href={`/${locale}`}>{messages.backHome}</Link><span aria-hidden="true">/</span>{messages.cartTitle}</li>
            </ol>
          </nav>
        </div>
      </section>

      <div className={styles.content}>
        {isLoading ? <p className={styles.loadingMessage} role="status">{messages.loading}</p> : hasError ? (
          <section className={styles.errorState} aria-labelledby="cart-error-title">
            <h2 id="cart-error-title">{messages.cartUnavailable}</h2>
            <button className={styles.retryButton} type="button" onClick={() => void refresh().catch(() => undefined)}>{messages.retry}</button>
          </section>
        ) : !cart || cart.items.length === 0 ? (
          <section className={styles.emptyState} aria-labelledby="cart-empty-title">
            <h2 id="cart-empty-title">{messages.emptyCart}</h2>
            <Link className={styles.continueButton} href={`/${locale}/shop`}>{messages.continueShopping}</Link>
          </section>
        ) : (
          <div className={styles.cartLayout}>
            <section aria-label={messages.cartTitle}>
              <div className={styles.cartItems}>
                {cart.items.map((item) => {
                  const cover = [...item.product.images].sort((a, b) => Number(b.cover) - Number(a.cover) || a.position - b.position)[0];
                  const image = cover ? resolveProductImage(cover.path) : null;
                  const name = item.product.name ?? item.product.slug;
                  const isChanging = changingProduct === item.product.id;
                  return (
                    <article className={styles.cartItem} key={item.product.id}>
                      <div className={styles.productInformation}>
                        <Link className={styles.productImage} href={`/${locale}/products/${encodeURIComponent(item.product.slug)}/${encodeURIComponent(item.product.id)}`} aria-label={name}>
                          {image ? <Image src={image} alt={cover?.altText ?? name} fill sizes="80px" /> : <span aria-hidden="true">{name.slice(0, 1).toUpperCase()}</span>}
                        </Link>
                        <div>
                          <Link className={styles.productName} href={`/${locale}/products/${encodeURIComponent(item.product.slug)}/${encodeURIComponent(item.product.id)}`}>{name}</Link>

                          <p className={styles.unitPrice}>{item.regularUnitPrice && item.regularUnitPrice.amountMinor > item.unitPrice.amountMinor && <del><span className="visually-hidden">{messages.storePromoOriginalPrice}: </span>{formatPrice(item.regularUnitPrice.amountMinor, item.regularUnitPrice.currency, locale)}</del>} <strong>{formatPrice(item.unitPrice.amountMinor, item.unitPrice.currency, locale)}</strong></p>
                          {!item.available && <p className={styles.unavailable}>{messages.outOfStock}</p>}
                        </div>
                      </div>
                      <div className={styles.itemActions}>
                        <div className={styles.quantityControl} aria-label={messages.quantity}>
                          <button type="button" aria-label={messages.decreaseQuantity} disabled={isChanging || changingProduct !== null || item.quantity <= 1} onClick={() => void changeQuantity(item, item.quantity - 1)}>−</button>
                          <span aria-live="polite">{isChanging ? "…" : item.quantity}</span>
                          <button type="button" aria-label={messages.increaseQuantity} disabled={isChanging || changingProduct !== null || !item.available || item.quantity >= item.product.stockQuantity} onClick={() => void changeQuantity(item, item.quantity + 1)}>+</button>
                        </div>
                        <strong className={styles.lineTotal}>{formatPrice(item.lineTotal.amountMinor, item.lineTotal.currency, locale)}</strong>
                        <button className={styles.removeButton} type="button" disabled={changingProduct !== null} onClick={() => void removeLine(item)}>{messages.remove}</button>
                      </div>
                    </article>
                  );
                })}
              </div>
              {error && <p className={styles.inlineError} role="alert">{error}</p>}
              <Link className={styles.backToShop} href={`/${locale}/shop`}>{messages.continueShopping}</Link>
            </section>

            <aside className={styles.summary} aria-labelledby="cart-summary-title">
              <h2 id="cart-summary-title">{messages.subtotal}</h2>
              <ul className={styles.summaryRows}>
                {cart.totalsByCurrency.map((total) => (
                  <li key={total.currency}><span>{messages.subtotal} · {total.currency}</span><strong>{formatPrice(total.subtotalMinor, total.currency, locale)}</strong></li>
                ))}
                {cart.totalsByCurrency.map((total) => (total.promotionDiscountMinor ?? 0) > 0 && <li key={`promo-savings-${total.currency}`}><span>{messages.storePromoSavings} · {total.currency}</span><strong>−{formatPrice(total.promotionDiscountMinor ?? 0, total.currency, locale)}</strong></li>)}
                {cart.coupon && cart.totalsByCurrency.map((total) => (total.couponDiscountMinor ?? 0) > 0 && <li key={`discount-${total.currency}`}><span>{messages.couponDiscount} · {cart.coupon?.code}</span><strong>−{formatPrice(total.couponDiscountMinor ?? 0, total.currency, locale)}</strong></li>)}
                {cart.totalsByCurrency.map((total) => <li key={`total-${total.currency}`}><span>{messages.orderTotal} · {total.currency}</span><strong>{formatPrice(total.totalMinor, total.currency, locale)}</strong></li>)}
              </ul>
              <form className={styles.couponForm} onSubmit={(event) => void submitCoupon(event)}>
                <label htmlFor="cart-coupon-code">{messages.couponCode}</label>
                <p className={styles.couponPolicy}>{messages.storePromoCouponOnlyFullPrice}</p>
                <div><input id="cart-coupon-code" autoComplete="off" value={couponCode} onChange={(event) => setCouponCode(event.target.value)} disabled={couponBusy || Boolean(cart.coupon)} /><button type="submit" disabled={couponBusy || Boolean(cart.coupon) || !couponCode.trim()}>{couponBusy ? messages.loading : messages.applyCoupon}</button></div>
                {cart.coupon && <p className={styles.couponApplied}>{messages.couponApplied}: <strong>{cart.coupon.code}</strong> <button type="button" disabled={couponBusy} onClick={() => void clearCoupon()}>{messages.remove}</button></p>}
                {cart.exhaustedCoupon && !couponError && <p className={styles.inlineError} role="status">{messages.couponExhaustedNotice.replace("{code}", cart.exhaustedCoupon)}</p>}
                {couponError && <p className={styles.inlineError} role="alert">{couponError}</p>}
              </form>
              <a className={styles.checkoutButton} href={`/${locale}/checkout`}>{messages.checkout}</a>
            </aside>
          </div>
        )}
      </div>
    </main>
  );
}
