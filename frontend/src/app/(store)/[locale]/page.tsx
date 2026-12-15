import type { Metadata } from "next";
import NextImage from "next/image";
import Link from "next/link";
import { ProductCard } from "@/components/product-card";
import { ProductCarousel } from "@/components/product-carousel";
import { HeroProductStack } from "@/components/hero-product-stack";
import { getProducts, resolveProductImage, type Product } from "@/lib/catalog";
import { getPublishedCmsPage, getPublishedFaqs } from "@/lib/content";
import { getMessages, isLocale, type Locale } from "@/lib/i18n";
import { notFound } from "next/navigation";
import { localizedPageMetadata } from "@/lib/seo";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }): Promise<Metadata> {
  const { locale } = await params;
  if (!isLocale(locale)) return {};
  const messages = getMessages(locale);
  return localizedPageMetadata(locale, "", `${messages.homeSeoTitle} | Blossom Treasure Cosmetics`, messages.homeSeoDescription);
}

export default async function HomePage({
  params,
}: {
  params: Promise<{ locale: string }>;
}) {
  const { locale: localeParam } = await params;
  if (!isLocale(localeParam)) notFound();

  const locale: Locale = localeParam;
  const messages = getMessages(locale);
  const [catalog, faqs] = await Promise.all([
    getProducts(locale, 1, 23).then(
      (result) => ({ products: result.data, apiUnavailable: false }),
      () => ({ products: [] as Product[], apiUnavailable: true }),
    ),
    getPublishedFaqs(locale),
  ]);
  const contactPage = await getPublishedCmsPage("contact", locale).catch(() => null);
  const whatsappNumber = contactPage?.body.match(/WhatsApp\s*:?\s*([+\d][\d\s().-]+)/i)?.[1]?.replace(/\D/g, "");
  const whatsappHref = whatsappNumber ? `https://wa.me/${whatsappNumber}` : null;
  const { products, apiUnavailable } = catalog;
  const heroProducts = products
    .filter((product) => product.images.length > 0)
    .sort((a, b) => Number(b.featured) - Number(a.featured))
    .slice(0, 3);
  const heroProductIds = new Set(heroProducts.map((product) => product.id));
  const remainingProducts = products.filter((product) => !heroProductIds.has(product.id));
  // With a small catalogue the hero takes most products; show the whole catalogue instead of one lonely card.
  const homeGridProducts = (remainingProducts.length >= 4 ? remainingProducts : products).slice(0, 10);
  const collectionProducts = remainingProducts.slice(10);
  // The editorial block shows a real catalogue product (featured first, ideally one not already in the hero).
  const editorialCandidates = products.filter((product) => product.images.length > 0).sort((a, b) => Number(b.featured) - Number(a.featured));
  const editorialProduct = editorialCandidates.find((product) => !heroProductIds.has(product.id)) ?? editorialCandidates[0];
  const editorialCover = editorialProduct ? editorialProduct.images.find((image) => image.cover) ?? editorialProduct.images[0] : undefined;
  const editorialImage = editorialCover ? resolveProductImage(editorialCover.path) : null;

  return (
    <main id="main-content">
      <section className="beauty-hero" aria-labelledby="home-title">
        <div className={`beauty-hero-inner${heroProducts.length ? "" : " beauty-hero-inner-empty"}`}>
          <div className="beauty-hero-copy">
            <p className="beauty-hero-kicker">{messages.heroEyebrow}</p>
            <h1 id="home-title">{messages.heroTitle}</h1>
            <p className="beauty-hero-description">{messages.heroDescription}</p>
            <Link className="beauty-hero-cta" href={`/${locale}/shop`}>
              {messages.exploreCollection}
            </Link>
          </div>
          {heroProducts.length > 0 && <HeroProductStack
            products={heroProducts}
            locale={locale}
            label={messages.heroProductLabel}
            featuredLabel={messages.featured}
            previousLabel={messages.previousProducts}
            nextLabel={messages.nextProducts}
            priceMissingLabel={messages.priceToBeConfirmed}
          />}
        </div>
      </section>

      <div className="home-marquee" role="region" aria-label={messages.announcement}>
        <ul className="visually-hidden">{messages.marqueeItems.split("|").map((item) => <li key={item}>{item}</li>)}</ul>
        <div className="home-marquee-track" aria-hidden="true">
          {[0, 1].map((copy) => <div className="home-marquee-group" key={copy}>{messages.marqueeItems.split("|").map((item) => <span key={item}>{item}</span>)}</div>)}
        </div>
      </div>

      {homeGridProducts.length > 0 && <section className="home-product-section" aria-labelledby="home-products-title">
        <div className="section-heading">
          <div>
            <p className="eyebrow">{messages.homeProductsEyebrow}</p>
            <h2 id="home-products-title">{messages.homeProductsTitle}</h2>
            <p className="section-description">{messages.homeProductsDescription}</p>
          </div>
          <Link className="text-link" href={`/${locale}/shop`}>{messages.shop}</Link>
        </div>
        <div className="product-grid home-static-product-grid">
          {homeGridProducts.map((product, index) => <ProductCard key={product.id} product={product} locale={locale} eagerImage={index < 5} />)}
        </div>
      </section>}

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
            {collectionProducts.map((product) => <ProductCard key={product.id} product={product} locale={locale} />)}
          </ProductCarousel>
        ) : (
          <div className="catalogue-message" role="status">
            <h3>{messages.noProductsTitle}</h3>
            <p>{messages.noProductsDescription}</p>
          </div>
        )}
      </section>}

      {faqs.length > 0 && <section className="home-faq-section" aria-labelledby="home-faq-title">
        <div className="home-faq-section-inner home-faq-columns">
          <div className="home-faq-intro">
            <p className="eyebrow">{messages.homeFaqEyebrow}</p>
            <h2 id="home-faq-title">{messages.homeFaqTitle}</h2>
            <p className="section-description">{messages.homeFaqDescription}</p>
            <div className="home-faq-help">
              <p className="home-faq-help-title">{messages.homeFaqHelpTitle}</p>
              <p>{messages.homeFaqHelpText}</p>
              <div className="home-faq-help-actions">
                {whatsappHref && <a className="button button-primary" href={whatsappHref} target="_blank" rel="noopener noreferrer">{messages.whatsappChatLabel}</a>}
                <Link className="text-link" href={`/${locale}/faq`}>{messages.homeFaqViewAll}</Link>
              </div>
            </div>
          </div>
          <div className="home-faq-list">
            {faqs.slice(0, 5).map((faq, index) => <details className="home-faq-item" name="home-faq" open={index === 0} key={faq.id}>
              <summary>{faq.question}</summary>
              <p>{faq.answer}</p>
            </details>)}
          </div>
        </div>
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
            {editorialProduct && editorialImage ? (
              <figure className="home-editorial-image">
                <Link href={`/${locale}/products/${encodeURIComponent(editorialProduct.slug)}/${encodeURIComponent(editorialProduct.id)}`}>
                  <NextImage src={editorialImage} alt={editorialCover?.altText ?? editorialProduct.name ?? ""} fill sizes="(max-width: 760px) 100vw, 50vw" />
                  <figcaption>{editorialProduct.name ?? editorialProduct.slug}</figcaption>
                </Link>
              </figure>
            ) : (
              <figure className="home-editorial-image">
                <NextImage src="/images/campaign/home-editorial.webp" alt={messages.homeEditorialImageAlt} fill sizes="(max-width: 760px) 100vw, 50vw" />
                <figcaption>{messages.homeEditorialImageCaption}</figcaption>
              </figure>
            )}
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
