import type { Metadata } from "next";
import Link from "next/link";
import { notFound, permanentRedirect } from "next/navigation";
import { CatalogApiError, getProduct, getProductReviews, getProducts, formatPrice, resolveProductImage, type Product, type ProductReview } from "@/lib/catalog";
import { getMessages, isLocale, type Locale } from "@/lib/i18n";
import { ProductPurchasePanel } from "@/components/product-purchase-panel";
import { getSiteUrl } from "@/lib/site-url";
import { breadcrumbList, languageAlternates, pageTitle } from "@/lib/seo";
import { StructuredData } from "@/components/structured-data";
import { ProductGallery } from "@/components/product-gallery";
import { ProductCard } from "@/components/product-card";
import { ProductReviewList } from "@/components/product-review-list";
import { ProductReviewForm } from "@/components/product-review-form";
import { StarRating } from "@/components/star-rating";
import styles from "./product-page.module.css";

function structuredOffer(product: Product): Record<string, string> | null {
  const price = product.price;
  if (!price) return null;
  const activePromo = product.promotionPrice;
  return { "@type": "Offer", priceCurrency: "XOF", price: String((activePromo ?? price).amountMinor), availability: product.inStock ? "https://schema.org/InStock" : "https://schema.org/OutOfStock" };
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string; id: string }>;
}): Promise<Metadata> {
  const { locale: localeParam, id } = await params;
  if (!isLocale(localeParam)) return { title: "Product" };

  try {
    const product = (await getProduct(id, localeParam)).data;
    const route = (language: Locale) => `/${language}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`;
    const cover = product.images.find((image) => image.cover) ?? product.images[0];
    const image = cover ? resolveProductImage(cover.path) : null;
    const title = product.seoTitle?.trim() || product.name || product.slug;
    const description = product.seoDescription?.trim() || product.description || undefined;
    return {
      title: pageTitle(title),
      ...(description ? { description } : {}),
      alternates: {
        canonical: route(localeParam),
        languages: languageAlternates(route),
      },
      openGraph: {
        title,
        ...(description ? { description } : {}),
        type: "website",
        siteName: "Blossom Treasure Cosmetics",
        url: route(localeParam),
        locale: localeParam === "fr" ? "fr_FR" : "en_US",
        ...(image ? { images: [{ url: image, alt: cover?.altText ?? product.name ?? title }] } : {}),
      },
      twitter: { card: "summary_large_image", title, ...(description ? { description } : {}), ...(image ? { images: [image] } : {}) },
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
    product = (await getProduct(id, locale)).data;
  } catch (error) {
    // Only a product that does not exist is a 404: when the API is down, Google must not forget the page.
    if (error instanceof CatalogApiError && error.status === 404) notFound();
    throw error;
  }

  if (product.slug !== slug) {
    permanentRedirect(`/${locale}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`);
  }

  // Both are optional: the page stays available without them.
  const [reviewResponse, categoryResponse] = await Promise.all([
    getProductReviews(id, locale).catch(() => null),
    product.categories[0] ? getProducts(locale, 1, 5, { category: product.categories[0].id }).catch(() => null) : null,
  ]);
  const reviews: ProductReview[] = reviewResponse?.data ?? [];
  const reviewTotal = reviewResponse?.meta.pagination?.totalItems ?? reviews.length;
  let recommendations: Product[] = (categoryResponse?.data ?? []).filter((candidate) => candidate.id !== product.id && candidate.images.length > 0);
  if (recommendations.length < 4 && product.brand) {
    try {
      const response = await getProducts(locale, 1, 8, { brand: product.brand });
      const combined = [...recommendations, ...response.data.filter((candidate) => candidate.id !== product.id && candidate.images.length > 0)];
      recommendations = Array.from(new Map(combined.map((candidate) => [candidate.id, candidate])).values()).slice(0, 4);
    } catch {
      // Never substitute invented catalogue entries for unavailable recommendations.
    }
  }

  const cover = product.images.find((image) => image.cover) ?? product.images[0];
  const imageUrl = cover ? resolveProductImage(cover.path) : null;
  const offers = structuredOffer(product);
  const siteUrl = getSiteUrl();
  const absolute = (path: string) => new URL(path, siteUrl).toString();
  const productPath = `/${locale}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`;
  const structuredProduct = {
    "@context": "https://schema.org",
    "@type": "Product",
    name: product.name ?? product.slug,
    sku: product.id,
    ...(product.brand ? { brand: { "@type": "Brand", name: product.brand } } : {}),
    ...(product.description ? { description: product.description } : {}),
    ...(imageUrl ? { image: [imageUrl] } : {}),
    url: absolute(productPath),
    ...(offers ? { offers } : {}),
  };
  // The same trail as the one shown at the top of the page.
  const structuredBreadcrumb = breadcrumbList([
    { name: messages.breadcrumbHome, url: absolute(`/${locale}`) },
    { name: messages.shop, url: absolute(`/${locale}/shop`) },
    ...(product.categories[0] ? [{ name: product.categories[0].name ?? product.categories[0].slug, url: absolute(`/${locale}/shop?category=${encodeURIComponent(product.categories[0].id)}`) }] : []),
    { name: product.name ?? product.slug, url: absolute(productPath) },
  ]);

  const price = product.price;
  const promo = price && product.promotionPrice && product.promotionPrice.amountMinor < price.amountMinor ? product.promotionPrice : null;
  const discount = price && promo ? Math.round((1 - promo.amountMinor / price.amountMinor) * 100) : 0;
  const description = product.description?.trim() ?? "";
  const longDescription = description.length > 220;
  const lead = longDescription ? `${description.slice(0, 200).replace(/\s+\S*$/, "")}…` : description;
  const lowStock = product.inStock && product.stockQuantity > 0 && product.stockQuantity <= 5;
  const hasDetails = Boolean(product.packageQuantity || product.categories.length > 0 || product.brand);
  return (
    <main id="main-content" className={`ds-page ${styles.productPage}`}>
      <StructuredData data={structuredProduct} />
      <StructuredData data={structuredBreadcrumb} />
      <nav className={styles.breadcrumbs} aria-label={messages.breadcrumbNavigationLabel}>
        <ol className="ds-breadcrumb">
          <li><Link href={`/${locale}`}>{messages.breadcrumbHome}</Link></li>
          <li><Link href={`/${locale}/shop`}>{messages.shop}</Link></li>
          {product.categories[0] && <li><Link href={`/${locale}/shop?category=${encodeURIComponent(product.categories[0].id)}`}>{product.categories[0].name ?? product.categories[0].slug}</Link></li>}
          <li aria-current="page">{product.name ?? product.slug}</li>
        </ol>
      </nav>

      <article className={styles.layout}>
        <div className={styles.visual}>
          <ProductGallery product={product} locale={locale} />
        </div>

        <div className={styles.info}>
          {product.brand && <p className={styles.brand}>{product.brand}</p>}
          <h1 className={styles.title}>{product.name ?? product.slug}</h1>
          {product.rating && product.rating.count > 0 && <a className={styles.ratingLink} href="#product-reviews-title">
            <StarRating rating={product.rating} label={messages.ratingSummary} />
          </a>}

          <div className={styles.priceRow}>
            {price ? <>
              <strong className={styles.price}>{formatPrice((promo ?? price).amountMinor, "XOF", locale)}</strong>
              {promo && <del className={styles.oldPrice}><span className="visually-hidden">{messages.storePromoOriginalPrice}: </span>{formatPrice(price.amountMinor, "XOF", locale)}</del>}
              {discount > 0 && <span className={styles.discount}>−{discount}%</span>}
            </> : <span className={styles.priceTbc}>{messages.priceToBeConfirmed}</span>}
          </div>

          <p className={styles.stock} data-state={!product.inStock ? "out" : lowStock ? "low" : "in"}>
            <span aria-hidden="true" className={styles.stockDot} />
            {!product.inStock ? messages.outOfStock : lowStock ? messages.pdpLowStock.replace("{count}", String(product.stockQuantity)) : messages.inStock}
          </p>

          {lead && <p className={styles.lead}>{lead}</p>}

          <ProductPurchasePanel product={product} locale={locale} />

          <ul className={styles.assurances}>
            <li>
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z" /><circle cx="7" cy="18" r="1.6" /><circle cx="17.5" cy="18" r="1.6" /></svg>
              <span>{messages.footerDelivery}</span>
            </li>
            <li>
              <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="13" rx="1.5" /><path d="M3 10h18M7 15h4" /></svg>
              <span>{messages.footerPayment}</span>
            </li>
          </ul>

          <div className={styles.accordions}>
            {longDescription && <details className={styles.accordion} open>
              <summary>{messages.productDescriptionLabel}</summary>
              <p className={styles.description}>{description}</p>
            </details>}
            {hasDetails && <details className={styles.accordion}>
              <summary>{messages.productDetailsLabel}</summary>
              <dl className={styles.facts}>
                {product.brand && <div><dt>{messages.productBrandLabel}</dt><dd>{product.brand}</dd></div>}
                {product.packageQuantity && <div><dt>{messages.productQuantityLabel}</dt><dd>{product.packageQuantity}</dd></div>}
                {product.categories.length > 0 && <div><dt>{messages.productCategoriesLabel}</dt><dd>{product.categories.map((category) => category.name ?? category.slug).join(" · ")}</dd></div>}
              </dl>
            </details>}
          </div>
        </div>
      </article>

      <section className={`ds-section ${styles.reviews}`} aria-labelledby="product-reviews-title">
        <div className="ds-section-head">
          <h2 id="product-reviews-title" className="ds-h2">{messages.productReviews}</h2>
          {reviewTotal > 0 && <p className={styles.reviewCount}>{messages.reviewCount.replace("{count}", String(reviewTotal))}</p>}
        </div>
        <div className={styles.reviewsBody}>
          <div>
            {reviews.length === 0 ? <p className={styles.noReviews}>{messages.noProductReviews}</p> : <ProductReviewList productId={product.id} initialReviews={reviews} total={reviewTotal} locale={locale} className={styles.reviewList} />}
          </div>
          <div className={styles.reviewForm}>
            <ProductReviewForm productId={product.id} locale={locale} />
          </div>
        </div>
      </section>

      {recommendations.length > 0 && <section className="ds-section" aria-labelledby="related-products-title">
        <div className="ds-section-head">
          <h2 id="related-products-title" className="ds-h2">{messages.relatedProductsTitle}</h2>
          <Link className="ds-link" href={`/${locale}/shop`}>{messages.shop}</Link>
        </div>
        <div className={`product-grid ${styles.recommendationsGrid}`}>
          {recommendations.map((related) => <ProductCard key={related.id} product={related} locale={locale} />)}
        </div>
      </section>}
    </main>
  );
}
