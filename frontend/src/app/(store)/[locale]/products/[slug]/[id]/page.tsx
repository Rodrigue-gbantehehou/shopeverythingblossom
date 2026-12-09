import type { Metadata } from "next";
import Link from "next/link";
import { notFound, permanentRedirect } from "next/navigation";
import { getProduct, getProductReviews, getProducts, formatPrice, resolveProductImage, type Product, type ProductReview } from "@/lib/catalog";
import { getMessages, isLocale, type Locale } from "@/lib/i18n";
import { ProductPurchasePanel } from "@/components/product-purchase-panel";
import { WishlistToggle } from "@/components/wishlist-toggle";
import { getSiteUrl } from "@/lib/site-url";
import { ProductGallery } from "@/components/product-gallery";
import { cookies } from "next/headers";
import { ProductCard } from "@/components/product-card";
import { ProductReviewList } from "@/components/product-review-list";
import { ProductReviewForm } from "@/components/product-review-form";
import styles from "./product-page.module.css";

function structuredOffer(variant: Product["variants"][number]): Record<string, string> | null {
  try {
    const fractionDigits = new Intl.NumberFormat("en", { style: "currency", currency: variant.price.currency }).resolvedOptions().maximumFractionDigits ?? 2;
    return {
      "@type": "Offer",
      sku: variant.sku,
      priceCurrency: variant.price.currency,
      price: (variant.price.amountMinor / 10 ** fractionDigits).toFixed(fractionDigits),
      availability: variant.available ? "https://schema.org/InStock" : "https://schema.org/OutOfStock",
    };
  } catch { return null; }
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string; id: string }>;
}): Promise<Metadata> {
  const { locale: localeParam, id } = await params;
  if (!isLocale(localeParam)) return { title: "Product" };

  try {
    const marketId = (await cookies()).get("sales_market")?.value ?? null;
    const product = (await getProduct(id, localeParam, marketId)).data;
    const route = (language: Locale) => `/${language}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`;
    const cover = product.images.find((image) => image.cover) ?? product.images[0];
    const image = cover ? resolveProductImage(cover.path) : null;
    const title = product.name ?? product.slug;
    return {
      title,
      ...(product.description ? { description: product.description } : {}),
      alternates: {
        canonical: route(localeParam),
        languages: { en: route("en"), fr: route("fr") },
      },
      openGraph: {
        title,
        ...(product.description ? { description: product.description } : {}),
        type: "website",
        ...(image ? { images: [{ url: image, alt: cover?.altText ?? product.name ?? title }] } : {}),
      },
    };
  } catch {
    return { title: getMessages(localeParam).productUnavailable };
  }
}

export default async function ProductPage({
  params,
}: {
  params: Promise<{ locale: string; slug: string; id: string }>;
}) {
  const { locale: localeParam, slug, id } = await params;
  if (!isLocale(localeParam)) notFound();

  const locale: Locale = localeParam;
  const messages = getMessages(locale);
  let product: Product;
  try {
    const marketId = (await cookies()).get("sales_market")?.value ?? null;
    product = (await getProduct(id, locale, marketId)).data;
  } catch {
    notFound();
  }

  let reviews: ProductReview[] = [];
  let reviewTotal = 0;
  try {
    const response = await getProductReviews(id, locale);
    reviews = response.data;
    reviewTotal = response.meta.pagination?.totalItems ?? reviews.length;
  } catch {
    // Keep the product page available if the optional reviews endpoint is unavailable.
  }

  let recommendations: Product[] = [];
  const marketId = (await cookies()).get("sales_market")?.value ?? null;
  if (product.categories[0]) {
    try {
      const response = await getProducts(locale, 1, 5, marketId, { category: product.categories[0].id });
      recommendations = response.data.filter((candidate) => candidate.id !== product.id && candidate.images.length > 0);
    } catch {
      // Category recommendations are optional; try the brand if available.
    }
  }
  if (recommendations.length < 4 && product.brand) {
    try {
      const response = await getProducts(locale, 1, 8, marketId, { brand: product.brand });
      const combined = [...recommendations, ...response.data.filter((candidate) => candidate.id !== product.id && candidate.images.length > 0)];
      recommendations = Array.from(new Map(combined.map((candidate) => [candidate.id, candidate])).values()).slice(0, 4);
    } catch {
      // Never substitute invented catalogue entries for unavailable recommendations.
    }
  }

  if (product.slug !== slug) {
    permanentRedirect(`/${locale}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`);
  }

  const cover = product.images.find((image) => image.cover) ?? product.images[0];
  const imageUrl = cover ? resolveProductImage(cover.path) : null;
  const prices = Object.values(product.pricesFrom);
  const pricesWithPromo = prices.map((price) => {
    const lowestVariant = product.variants.filter((variant) => variant.price.currency === price.currency).sort((a, b) => a.price.amountMinor - b.price.amountMinor)[0];
    const regular = price.regularAmountMinor !== undefined
      ? { amountMinor: price.regularAmountMinor, currency: price.currency }
      : lowestVariant?.promotion ? lowestVariant.regularPrice : null;
    return { price, regular: regular && regular.amountMinor > price.amountMinor ? regular : null };
  });
  const offers = product.variants.flatMap((variant) => { const offer = structuredOffer(variant); return offer ? [offer] : []; });
  const structuredProduct = {
    "@context": "https://schema.org",
    "@type": "Product",
    name: product.name ?? product.slug,
    ...(product.description ? { description: product.description } : {}),
    ...(imageUrl ? { image: [imageUrl] } : {}),
    url: new URL(`/${locale}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`, getSiteUrl()).toString(),
    ...(offers.length ? { offers } : {}),
  };

  return (
    <main id="main-content" className={`page-shell product-page ${styles.productPage}`}>
      <nav className={styles.breadcrumbs} aria-label={messages.breadcrumbNavigationLabel}>
        <ol>
          <li><Link href={`/${locale}`}>{messages.homeNavigation}</Link></li>
          <li><Link href={`/${locale}/shop`}>{messages.shop}</Link></li>
          <li aria-current="page">{product.name ?? product.slug}</li>
        </ol>
      </nav>
      <article className={`product-detail ${styles.productLayout}`}>
        <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(structuredProduct).replace(/</g, "\\u003c") }} />
        <div className={styles.productVisual}>
          <ProductGallery product={product} locale={locale} />
        </div>
        <div className={`product-detail-copy ${styles.productCopy}`}>
          {product.dataSource?.name === "DEMO: Open Products Facts" && <p className="offer-pending" role="status">{messages.demoCatalogNotice}</p>}
          {product.brand && <p className={`eyebrow ${styles.productBrandLabel}`}>{product.brand}</p>}
          <div className={styles.productTitleRow}>
            <h1>{product.name ?? product.slug}</h1>
            <WishlistToggle productId={product.id} locale={locale} />
          </div>
          <div className={styles.productPriceStock}>
            {prices.length > 0 ? (
              <p className="detail-prices">
                {pricesWithPromo.map(({ price, regular }) => (
                  <span key={price.currency} className={regular ? styles.promoPrice : undefined}>
                    {pricesWithPromo.length > 1 ? `${price.currency} ` : ""}
                    {regular && <del><span className="visually-hidden">{messages.storePromoOriginalPrice}: </span>{formatPrice(regular.amountMinor, regular.currency, locale)}</del>}
                    <strong>{formatPrice(price.amountMinor, price.currency, locale)}</strong>
                  </span>
                ))}
              </p>
            ) : <p className="detail-prices">{messages.priceToBeConfirmed}</p>}
            {product.variants.length > 0 && <p className="stock-status" data-available={product.inStock}>
              {product.inStock ? messages.someVariantsAvailable : product.variants.some((variant) => variant.allowBackorder) ? messages.backorderAvailable : messages.outOfStock}
            </p>}
          </div>
          <ProductPurchasePanel product={product} locale={locale} />
          {(product.packageQuantity || product.barcode || product.categories.length > 0) && <section className={styles.productFacts} aria-labelledby="product-facts-title">
            <h2 id="product-facts-title">{messages.productDetailsLabel}</h2>
            <dl>
              {product.packageQuantity && <div><dt>{messages.productQuantityLabel}</dt><dd>{product.packageQuantity}</dd></div>}
              {product.barcode && <div><dt>{messages.productBarcodeLabel}</dt><dd>{product.barcode}</dd></div>}
              {product.categories.length > 0 && <div><dt>{messages.productCategoriesLabel}</dt><dd>{product.categories.map((category) => category.name ?? category.slug).join(" · ")}</dd></div>}
            </dl>
          </section>}
        </div>
      </article>
      {product.description && <section className={styles.descriptionSection} aria-labelledby="product-description-title">
        <h2 id="product-description-title">{messages.productDescriptionLabel}</h2>
        <p className={styles.productDescription}>{product.description}</p>
      </section>}
      {(product.dataSource || product.images.some((image) => image.attribution)) && <details className={styles.sourceCredits}>
        <summary>{messages.sourceCreditsLabel}</summary>
        {product.dataSource && <p><strong>{messages.catalogSourceLabel}: </strong>
          {product.dataSource.url ? <a href={product.dataSource.url} target="_blank" rel="noreferrer">{product.dataSource.name}</a> : product.dataSource.name}
          {product.dataSource.license && <> · {product.dataSource.licenseUrl ? <a href={product.dataSource.licenseUrl} target="_blank" rel="noreferrer">{product.dataSource.license}</a> : product.dataSource.license}</>}
        </p>}
        {product.images.some((image) => image.attribution) && <div><strong>{messages.imageSourcesLabel}</strong><ul>
          {product.images.filter((image) => image.attribution).map((image) => <li key={image.id}>
            {image.sourceUrl ? <a href={image.sourceUrl} target="_blank" rel="noreferrer">{image.attribution}</a> : image.attribution}
            {image.license && <> · {image.licenseUrl ? <a href={image.licenseUrl} target="_blank" rel="noreferrer">{image.license}</a> : image.license}</>}
          </li>)}
        </ul></div>}
      </details>}
      {recommendations.length > 0 && <section className={styles.recommendations} aria-labelledby="related-products-title">
        <div className={styles.recommendationsHeading}>
          <div><p className="eyebrow">{messages.collectionEyebrow}</p><h2 id="related-products-title">{messages.relatedProductsTitle}</h2></div>
          <Link href={`/${locale}/shop`}>{messages.shop}</Link>
        </div>
        <div className={`product-grid ${styles.recommendationsGrid}`}>
          {recommendations.map((related) => <ProductCard key={related.id} product={related} locale={locale} squareCorners actionsBelowPriceOnMobile />)}
        </div>
      </section>}
      <section className={`product-reviews ${styles.reviews}`} aria-labelledby="product-reviews-title">
        <div className="section-heading">
          <p className="eyebrow">{messages.customerFeedback}</p>
          <h2 id="product-reviews-title">{messages.productReviews}</h2>
          {reviewTotal > 0 && <p>{messages.reviewCount.replace("{count}", String(reviewTotal))}</p>}
        </div>
        {reviews.length === 0 ? <p>{messages.noProductReviews}</p> : <ProductReviewList productId={product.id} initialReviews={reviews} total={reviewTotal} locale={locale} className={styles.reviewList} />}
        <ProductReviewForm productId={product.id} locale={locale} />
      </section>
    </main>
  );
}
