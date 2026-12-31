import type { Metadata } from "next";
import NextImage from "next/image";
import Link from "next/link";
import { ProductCard } from "@/components/product-card";
import { ProductCarousel } from "@/components/product-carousel";
import { CategoryIcon } from "@/components/category-icon";
import { WholePhoto } from "@/components/whole-photo";
import { HomeHeroSlider, type HeroSlide } from "@/components/home-hero-slider";
import { formatPrice, getCategories, getProducts, resolveProductImage, type Category, type Product } from "@/lib/catalog";
import { getActiveBanners, getPublishedCmsPage, getPublishedFaqs } from "@/lib/content";
import { findRoutine, homeGridSize } from "@/lib/home";
import { getMessages, isLocale, type Locale } from "@/lib/i18n";
import { notFound } from "next/navigation";
import { localizedPageMetadata, organization } from "@/lib/seo";
import { getSiteUrl } from "@/lib/site-url";
import { StructuredData } from "@/components/structured-data";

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
  const [catalog, faqs, banners, allCategories] = await Promise.all([
    getProducts(locale, 1, 100).then(
      (result) => ({ products: result.data, apiUnavailable: false }),
      () => ({ products: [] as Product[], apiUnavailable: true }),
    ),
    getPublishedFaqs(locale),
    getActiveBanners(locale).catch(() => []),
    getCategories(locale, 1, 100).then((result) => result.data, () => [] as Category[]),
  ]);
  const contactPage = await getPublishedCmsPage("contact", locale).catch(() => null);
  const whatsappNumber = contactPage?.body.match(/WhatsApp\s*:?\s*([+\d][\d\s().-]+)/i)?.[1]?.replace(/\D/g, "");
  const whatsappHref = whatsappNumber ? `https://wa.me/${whatsappNumber}` : null;
  const { products, apiUnavailable } = catalog;
  const homeGridProducts = products.slice(0, homeGridSize(products.length));
  const routine = findRoutine(products);
  const collectionProducts = products.slice(10, 22);
  // --- Storefront hero: rotating banners, "new in" + "deals" tiles, category circles, trust bar.
  const coverOf = (product: Product) => {
    const image = product.images.find((candidate) => candidate.cover) ?? product.images[0];
    return image ? resolveProductImage(image.path) : null;
  };
  const productHref = (product: Product) => `/${locale}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`;
  const withImages = products.filter((product) => product.images.length > 0);
  const orderedWithImages = [...withImages.filter((product) => product.featured), ...withImages.filter((product) => !product.featured)];
  const heroProducts = orderedWithImages.flatMap((product) => {
    const sourceImages = [...product.images].sort((a, b) => Number(b.cover) - Number(a.cover) || a.position - b.position);
    const candidates = product.dataSource?.name.startsWith("DEMO:")
      ? sourceImages.filter((image) => /^https?:\/\//i.test(image.path))
      : sourceImages;
    const imageCandidates = candidates.map((image) => resolveProductImage(image.path)).filter((image): image is string => image !== null);
    return imageCandidates.length > 0 ? [{ product, imageCandidates }] : [];
  });
  const productSlide = (product: Product, imageCandidates: string[], id = `product-${product.id}`): HeroSlide => {
    const price = product.promotionPrice ?? product.price;
    const isDemo = product.dataSource?.name.startsWith("DEMO:") ?? false;
    return {
      id,
      kind: "product",
      imageCandidates,
      imageAlt: product.name ?? product.slug,
      kicker: product.categories[0]?.name ?? product.brand,
      heading: product.name ?? product.slug,
      body: isDemo ? messages.demoCatalogNotice : (product.description ? `${product.description.slice(0, 160).replace(/\s+\S*$/, "")}…` : null),
      priceLabel: price ? formatPrice(price.amountMinor, "XOF", locale) : messages.priceToBeConfirmed,
      href: productHref(product),
      ctaLabel: messages.heroPickCta,
    };
  };
  // A campaign can promote a catalogue product only when its image is already attached to that product in the API.
  const bannerSlides = banners.flatMap((banner) => {
    if (banner.kind === "message") {
      const reference = banner.callToActionReference ?? "";
      const categoryId = reference.startsWith("category:") ? reference.slice("category:".length) : null;
      const category = categoryId ? allCategories.find((item) => item.id === categoryId) : null;
      const href = reference === "shop" ? `/${locale}/shop` : category ? `/${locale}/shop?category=${encodeURIComponent(category.id)}` : null;
      if (!href || !banner.callToActionLabel) return [];
      return [{ id: banner.id, kind: "message" as const, imageCandidates: [], imageAlt: "", kicker: messages.heroCampaignLabel, heading: banner.heading, body: banner.body, priceLabel: "", href, ctaLabel: banner.callToActionLabel }];
    }
    if (!banner.imagePath && !banner.mobileImagePath) return [];
    const match = heroProducts.find(({ product }) => product.images.some((image) => image.path === banner.imagePath || image.path === banner.mobileImagePath));
    return match ? [productSlide(match.product, match.imageCandidates, `banner-${banner.id}`)] : [];
  });
  const marketingSlides = bannerSlides.filter((slide) => slide.kind === "message");
  const campaignProductSlides = bannerSlides.filter((slide) => slide.kind === "product");
  const campaignProductIds = new Set(campaignProductSlides.map((slide) => slide.href));
  const productSlides = [
    ...campaignProductSlides,
    ...heroProducts
      .filter(({ product }) => !campaignProductIds.has(productHref(product)))
      .map(({ product, imageCandidates }) => productSlide(product, imageCandidates)),
  ];
  // Alternate catalogue products with owner-authored message campaigns when available.
  const slides: HeroSlide[] = [];
  let productIndex = 0;
  let marketingIndex = 0;
  while (slides.length < 4 && (productIndex < productSlides.length || marketingIndex < marketingSlides.length)) {
    if (productIndex < productSlides.length) slides.push(productSlides[productIndex++]);
    if (slides.length < 4 && marketingIndex < marketingSlides.length) slides.push(marketingSlides[marketingIndex++]);
  }
  const heroImageOf = (product: Product) => heroProducts.find((item) => item.product.id === product.id)?.imageCandidates[0] ?? null;
  // The API returns products newest first; use the first one with a usable hero image.
  const newInProduct = products.find((product) => heroImageOf(product) !== null);
  const discountOf = (product: Product) => product.price && product.promotionPrice && product.promotionPrice.amountMinor < product.price.amountMinor
    ? Math.round((1 - product.promotionPrice.amountMinor / product.price.amountMinor) * 100) : 0;
  const bestDeal = heroProducts.map(({ product }) => product).filter((product) => discountOf(product) > 0).sort((a, b) => discountOf(b) - discountOf(a))[0];
  const secondTile = bestDeal ?? heroProducts.map(({ product }) => product).find((product) => product.featured && product.id !== newInProduct?.id) ?? heroProducts[2]?.product ?? heroProducts[0]?.product;
  const usedCategoryIds = new Set(products.flatMap((product) => product.categories.map((category) => category.id)));
  const topCategories = allCategories.filter((category) => !category.parentId);
  const childrenOf = (id: string) => allCategories.filter((category) => category.parentId === id).map((category) => category.id);
  const shownCategories = topCategories.filter((category) => products.length === 0 || usedCategoryIds.has(category.id) || childrenOf(category.id).some((child) => usedCategoryIds.has(child))).slice(0, 9);

  return (
    <main id="main-content">
      <StructuredData data={organization(getSiteUrl())} />
      <section className="hs" aria-labelledby={slides.length > 0 ? "home-title" : undefined} aria-label={slides.length === 0 ? messages.heroCategoriesLabel : undefined}>
        <div className="hs-top">
          {slides.length > 0 && <HomeHeroSlider slides={slides} previousLabel={messages.heroPrevious} nextLabel={messages.heroNext} slideLabel={messages.heroSlideLabel} />}
          <div className="hs-tiles">
            {newInProduct && <Link className="hs-tile hs-tile-new" href={productHref(newInProduct)}>
              <span className="hs-tile-new-media" aria-hidden="true"><NextImage className="photo-backdrop" src={heroImageOf(newInProduct)!} alt="" fill sizes="(max-width: 900px) 24vw, 14vw" /></span>
              <span className="hs-tile-new-photo" aria-hidden="true"><NextImage className="photo-whole" src={heroImageOf(newInProduct)!} alt="" fill sizes="(max-width: 900px) 24vw, 14vw" /></span>
              <span className="hs-tile-new-content">
                <span className="hs-tile-new-label">{messages.heroNewTitle}</span>
                <span className="hs-tile-new-name">{newInProduct.name ?? newInProduct.slug}</span>
                {(newInProduct.promotionPrice ?? newInProduct.price) && <span className="hs-tile-new-price">{formatPrice((newInProduct.promotionPrice ?? newInProduct.price)!.amountMinor, "XOF", locale)}</span>}
              </span>
            </Link>}
            {secondTile && <Link className="hs-tile hs-tile-promo" href={productHref(secondTile)}>
              {heroImageOf(secondTile) && <span className="hs-tile-product" aria-hidden="true"><WholePhoto src={heroImageOf(secondTile)!} alt="" sizes="(max-width: 900px) 20vw, 12vw" /></span>}
              {bestDeal && <span className="hs-tile-badge">−{discountOf(bestDeal)}%</span>}
              <span className="hs-tile-title">{bestDeal ? messages.heroPromoTitle : messages.heroPickTitle}</span>
              <span className="hs-tile-text">{secondTile.name ?? (bestDeal ? messages.heroPromoText : messages.heroPickText)}</span>
              <span className="hs-tile-cta">{bestDeal ? messages.heroPromoCta : messages.heroPickCta} →</span>
            </Link>}
          </div>
        </div>

        {shownCategories.length > 0 && <nav className="hs-cats" aria-label={messages.heroCategoriesLabel}>
          <ul>
            {shownCategories.map((category) => <li key={category.id}>
              <Link href={`/${locale}/shop?category=${encodeURIComponent(category.id)}`}>
                <span className="hs-cat-circle"><CategoryIcon icon={category.icon} className="hs-cat-icon" /></span>
                <span className="hs-cat-name">{category.name ?? category.slug}</span>
              </Link>
            </li>)}
            <li>
              <Link href={`/${locale}/categories`}>
                <span className="hs-cat-circle hs-cat-all">{messages.heroSeeAll}</span>
                <span className="hs-cat-name">{messages.heroAllCategories}</span>
              </Link>
            </li>
          </ul>
        </nav>}
      </section>

      {homeGridProducts.length > 0 && <section className="home-product-section" aria-labelledby="home-products-title">
        <div className="section-heading">
          <div>
            <p className="eyebrow">{messages.homeProductsEyebrow}</p>
            <h2 id="home-products-title">{messages.homeProductsTitle}</h2>
            <p className="section-description">{messages.homeProductsDescription}</p>
          </div>
          <Link className="text-link" href={`/${locale}/shop`}>{messages.shop}</Link>
        </div>
        <div className="product-grid home-static-product-grid" data-count={homeGridProducts.length}>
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

      {routine && <section className="home-routine" aria-labelledby="home-routine-title">
        <div className="home-routine-inner">
          <Link className="home-routine-photo" href={productHref(routine.product)} tabIndex={-1} aria-hidden="true">
            <WholePhoto src={coverOf(routine.product)!} alt="" sizes="(max-width: 700px) 92vw, 36rem" />
          </Link>
          <div className="home-routine-copy">
            <p className="eyebrow">{messages.homeRoutineEyebrow}</p>
            <h2 id="home-routine-title">{messages.homeRoutineTitle.replace("{count}", String(routine.steps.length))}</h2>
            <p className="home-routine-product">{routine.product.name ?? routine.product.slug}</p>
            <ol>
              {routine.steps.map((step) => <li key={step.title}><div><h3>{step.title}</h3><p>{step.text}</p></div></li>)}
            </ol>
            <div className="home-routine-buy">
              <strong>{formatPrice((routine.product.promotionPrice ?? routine.product.price)!.amountMinor, "XOF", locale)}</strong>
              <Link className="button button-primary" href={productHref(routine.product)}>{messages.homeRoutineCta}</Link>
            </div>
          </div>
        </div>
      </section>}

      <section className="home-facts" aria-label={messages.homeFactsLabel}>
        <ul>
          <li>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z" /><circle cx="7" cy="18" r="1.6" /><circle cx="17.5" cy="18" r="1.6" /></svg>
            <span><strong>{messages.homeFactDelivery}</strong><small>{messages.homeFactDeliveryNote}</small></span>
          </li>
          <li>
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="3" width="10" height="18" rx="2" /><path d="M10.5 18h3" /></svg>
            <span><strong>{messages.homeFactPayment}</strong><small>{messages.homeFactPaymentNote}</small></span>
          </li>
          {whatsappHref && <li>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20l1.3-4A8 8 0 1 1 8.5 19z" /><path d="M8.5 10.5h7M8.5 13.5h4.5" /></svg>
            <span><a href={whatsappHref} target="_blank" rel="noopener noreferrer">{messages.homeFactHelp}</a><small>{messages.homeFactHelpNote}</small></span>
          </li>}
        </ul>
      </section>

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

    </main>
  );
}
