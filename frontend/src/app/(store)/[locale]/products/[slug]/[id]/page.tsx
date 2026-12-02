import type { Metadata } from "next";
import Link from "next/link";
import { notFound, permanentRedirect } from "next/navigation";
import { getProduct, formatPrice, resolveProductImage, type Product } from "@/lib/catalog";
import { getMessages, isLocale, type Locale } from "@/lib/i18n";
import { ProductPurchasePanel } from "@/components/product-purchase-panel";
import { WishlistToggle } from "@/components/wishlist-toggle";
import { getSiteUrl } from "@/lib/site-url";
import { ProductGallery } from "@/components/product-gallery";
import { cookies } from "next/headers";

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

  if (product.slug !== slug) {
    permanentRedirect(`/${locale}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`);
  }

  const cover = product.images.find((image) => image.cover) ?? product.images[0];
  const imageUrl = cover ? resolveProductImage(cover.path) : null;
  const prices = Object.values(product.pricesFrom);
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
    <main id="main-content" className="page-shell product-page">
      <Link className="back-link" href={`/${locale}/shop`}>← {messages.backToCollection}</Link>
      <article className="product-detail">
        <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(structuredProduct).replace(/</g, "\\u003c") }} />
        <ProductGallery product={product} locale={locale} />
        <div className="product-detail-copy">
          <p className="eyebrow">{product.categories.map((category) => category.name ?? category.slug).join(" · ")}</p>
          <h1>{product.name ?? product.slug}</h1>
          <WishlistToggle productId={product.id} locale={locale} />
          {prices.length > 0 ? (
            <p className="detail-prices">
              {prices.map((price) => (
                <span key={price.currency}>
                  {prices.length > 1 ? `${price.currency} ` : ""}
                  {formatPrice(price.amountMinor, price.currency, locale)}
                </span>
              ))}
            </p>
          ) : <p className="detail-prices">{messages.priceToBeConfirmed}</p>}
          {product.variants.length > 0 && <p className="stock-status" data-available={product.inStock}>
            {product.inStock ? messages.inStock : messages.outOfStock}
          </p>}
          {product.description && <p className="product-description">{product.description}</p>}
          <div className="variant-list">
            {product.variants.map((variant) => (
              <div className="variant-row" key={variant.id}>
                <div>
                  <span className="variant-label">{Object.values(variant.options).filter(Boolean).join(" · ") || variant.sku}</span>
                  <span className="variant-availability">{variant.available ? messages.inStock : messages.outOfStock}</span>
                </div>
                <span>{formatPrice(variant.price.amountMinor, variant.price.currency, locale)}</span>
              </div>
            ))}
          </div>
          <ProductPurchasePanel product={product} locale={locale} />
        </div>
      </article>
    </main>
  );
}
