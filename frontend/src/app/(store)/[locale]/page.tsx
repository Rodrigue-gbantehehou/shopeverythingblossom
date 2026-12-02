import NextImage from "next/image";
import Link from "next/link";
import { ProductCard } from "@/components/product-card";
import { ProductCarousel } from "@/components/product-carousel";
import { formatPrice, getProducts, resolveProductImage, type Product } from "@/lib/catalog";
import { getMessages, isLocale, type Locale } from "@/lib/i18n";
import { notFound } from "next/navigation";
import { cookies } from "next/headers";

export default async function HomePage({
  params,
}: {
  params: Promise<{ locale: string }>;
}) {
  const { locale: localeParam } = await params;
  if (!isLocale(localeParam)) notFound();

  const locale: Locale = localeParam;
  const messages = getMessages(locale);
  let products: Product[] = [];
  const marketId = (await cookies()).get("sales_market")?.value ?? null;
  let apiUnavailable = false;
  try {
    products = (await getProducts(locale, 1, 11, marketId)).data;
  } catch {
    apiUnavailable = true;
  }

  const heroProducts = products
    .filter((product) => product.images.length > 0)
    .sort((a, b) => Number(b.featured) - Number(a.featured))
    .slice(0, 3);
  const heroProductIds = new Set(heroProducts.map((product) => product.id));
  const collectionProducts = products.filter((product) => !heroProductIds.has(product.id));

  return (
    <main id="main-content">
      <section className="beauty-hero" aria-labelledby="home-title">
        <div className="beauty-hero-inner">
          <div className="beauty-hero-copy">
            <p className="beauty-hero-kicker">{messages.heroEyebrow}</p>
            <h1 id="home-title">{messages.heroTitle}</h1>
            <p className="beauty-hero-description">{messages.heroDescription}</p>
            <Link className="beauty-hero-cta" href={`/${locale}/shop`}>
              {messages.exploreCollection}
            </Link>
          </div>
          {heroProducts.length > 0 && (
            <div className={`beauty-hero-products beauty-hero-products-${heroProducts.length}`} aria-label={messages.heroProductLabel}>
              {heroProducts.map((product, index) => {
                const cover = product.images.find((image) => image.cover) ?? product.images[0];
                const imageUrl = cover ? resolveProductImage(cover.path) : null;
                const prices = Object.values(product.pricesFrom);
                const productHref = `/${locale}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`;
                return (
                  <Link className={`beauty-hero-product beauty-hero-product-${index + 1}`} href={productHref} key={product.id}>
                    <span className="beauty-hero-product-image">
                      {imageUrl ? <NextImage src={imageUrl} alt={cover?.altText ?? product.name ?? ""} fill priority={index === 0} sizes="(max-width: 760px) 42vw, 22vw" unoptimized /> : <span>{messages.productImageUnavailable}</span>}
                    </span>
                    <span className="beauty-hero-product-name">{product.name ?? product.slug}</span>
                    <span className="beauty-hero-product-prices">{prices.length > 0 ? prices.map((price) => <span className="beauty-hero-product-price" key={price.currency}>{prices.length > 1 ? `${price.currency} ` : ""}{formatPrice(price.amountMinor, price.currency, locale)}</span>) : <span className="beauty-hero-product-price">{messages.priceToBeConfirmed}</span>}</span>
                  </Link>
                );
              })}
            </div>
          )}
        </div>
      </section>

      {(apiUnavailable || collectionProducts.length > 0 || products.length === 0) && <section className="collection-section" aria-labelledby="collection-title">
        <div className="section-heading">
          <div>
            <p className="eyebrow">{messages.collectionEyebrow}</p>
            <h2 id="collection-title">{messages.collectionTitle}</h2>
            <p className="section-description">{messages.collectionDescription}</p>
          </div>
          <Link className="text-link" href={`/${locale}/shop`}>
            {messages.shop}
          </Link>
        </div>

        {apiUnavailable ? (
          <div className="catalogue-message" role="status">
            <h3>{messages.apiUnavailableTitle}</h3>
            <p>{messages.apiUnavailableDescription}</p>
          </div>
        ) : collectionProducts.length > 0 ? (
          <ProductCarousel label={messages.collectionTitle} previousLabel={messages.previousProducts} nextLabel={messages.nextProducts}>
            {collectionProducts.map((product) => <ProductCard key={product.id} product={product} locale={locale} actionsBelowPriceOnMobile />)}
          </ProductCarousel>
        ) : (
          <div className="catalogue-message" role="status">
            <h3>{messages.noProductsTitle}</h3>
            <p>{messages.noProductsDescription}</p>
          </div>
        )}
      </section>}

      <section className="treatment-comparisons" aria-label={messages.homeEditorialEyebrow}>
        <div className="treatment-comparisons-inner">
          <div className="treatment-comparisons-grid">
            <article className="home-editorial-copy">
              <p className="home-editorial-eyebrow">{messages.homeEditorialEyebrow}</p>
              <h3>{messages.homeEditorialCopyTitle}</h3>
              <p>{messages.homeEditorialDescription}</p>
              <Link className="button button-primary" href={`/${locale}/shop`}>{messages.exploreCollection}</Link>
            </article>
            <figure className="home-editorial-image">
              <NextImage src="/images/campaign/home-editorial.webp" alt={messages.homeEditorialImageAlt} fill sizes="(max-width: 760px) 100vw, 50vw" />
              <figcaption>{messages.homeEditorialImageCaption}</figcaption>
            </figure>
          </div>
        </div>
      </section>

      <section className="home-closing-note" aria-label={messages.homeClosingLabel}>
        <div className="home-closing-inner">
          <span className="home-closing-mark" aria-hidden="true" />
          <p>{messages.homeClosingCopy}</p>
          <Link href={`/${locale}/shop`}>{messages.shop}</Link>
        </div>
      </section>
    </main>
  );
}
