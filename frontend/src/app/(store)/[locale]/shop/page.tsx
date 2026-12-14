import type { Metadata } from "next";
import Link from "next/link";
import { notFound, redirect } from "next/navigation";
import { CatalogProductList } from "@/components/catalog-product-list";
import { CatalogPagination } from "@/components/catalog-pagination";
import { getCategories, getProducts, type Category, type Product, type ProductFilters } from "@/lib/catalog";
import { parseCatalogPage } from "@/lib/catalog-query";
import { getMessages, isLocale, type Locale } from "@/lib/i18n";
import { localizedPageMetadata } from "@/lib/seo";
import styles from "./shop-page.module.css";

const PAGE_SIZE = 24;

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  if (!isLocale(locale)) return { title: "Shop" };
  const messages = getMessages(locale);
  return localizedPageMetadata(locale, "/shop", messages.shopSeoTitle, messages.shopSeoDescription);
}

export default async function ShopPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string }>;
  searchParams: Promise<{ page?: string | string[]; q?: string | string[]; category?: string | string[]; brand?: string | string[]; inStock?: string | string[] }>;
}) {
  const [{ locale: localeParam }, query] = await Promise.all([params, searchParams]);
  if (!isLocale(localeParam)) notFound();

  const locale: Locale = localeParam;
  const messages = getMessages(locale);
  const page = parseCatalogPage(query.page);
  if (page === null) redirect(`/${locale}/shop`);
  const filters: ProductFilters = {
    ...(typeof query.q === "string" && query.q.trim() ? { q: query.q.trim() } : {}),
    ...(typeof query.category === "string" && query.category ? { category: query.category } : {}),
    ...(typeof query.brand === "string" && query.brand ? { brand: query.brand } : {}),
    ...(query.inStock === "true" || query.inStock === "false" ? { inStock: query.inStock } : {}),
  };
  let totalPages = 0;
  let products: Product[] = [];
  let brands: string[] = [];
  let categories: Category[] = [];
  let totalItems = 0;
  let apiUnavailable = false;

  try {
    const [response, categoryResponse] = await Promise.all([
      getProducts(locale, page, PAGE_SIZE, filters),
      getCategories(locale, 1, 100),
    ]);
    products = response.data;
    totalPages = response.meta.pagination?.totalPages ?? 0;
    totalItems = response.meta.pagination?.totalItems ?? 0;
    brands = response.meta.facets?.brands ?? [];
    categories = categoryResponse.data;
  } catch {
    apiUnavailable = true;
  }
  if (!apiUnavailable && page > Math.max(totalPages, 1)) {
    const queryString = new URLSearchParams({ ...filters, page: String(totalPages || 1) }).toString();
    redirect(totalPages > 0 ? `/${locale}/shop?${queryString}` : `/${locale}/shop`);
  }

  return (
    <main id="main-content" className={`page-shell ${styles.shopPage}`}>
      <header className={styles.shopIntro}>
        <nav aria-label={messages.navigationLabel}>
          <ol className={styles.breadcrumb}>
            <li><Link href={`/${locale}`}>{messages.homeLabel}</Link></li>
            <li aria-current="page">{messages.shop}</li>
          </ol>
        </nav>
        <div className={styles.introMain}>
          <div className={styles.introCopy}>
            <p className={styles.eyebrow}>{messages.heroEyebrow}</p>
            <h1 id="shop-title">{messages.shop}</h1>
            <p className={styles.introDescription}>{messages.heroDescription}</p>
          </div>
          <nav className={styles.shopLinks} aria-label={messages.navigationLabel}>
            <Link href={`/${locale}/categories`}>{messages.categories}</Link>
            <Link href={`/${locale}/wishlist`}>{messages.wishlistTitle}</Link>
          </nav>
        </div>
      </header>

      {apiUnavailable ? (
        <div className={`catalogue-message ${styles.catalogueMessage}`} role="status">
          <h2>{messages.apiUnavailableTitle}</h2>
          <p>{messages.apiUnavailableDescription}</p>
        </div>
      ) : totalItems > 0 ? (
        <section className={styles.catalogue} aria-label={messages.shop}>
          <CatalogProductList products={products} locale={locale} squareCorners brands={brands} categories={categories} filters={filters} totalItems={totalItems} />
          <CatalogPagination locale={locale} pathname={`/${locale}/shop`} page={page} totalPages={totalPages} query={filters} />
        </section>
      ) : (filters.q || filters.category || filters.brand || filters.inStock) ? (
        <section className={styles.catalogue} aria-label={messages.shop}>
          <CatalogProductList products={[]} locale={locale} squareCorners brands={brands} categories={categories} filters={filters} totalItems={0} />
        </section>
      ) : (
        <div className={`catalogue-message ${styles.catalogueMessage}`} role="status">
          <h2>{messages.noProductsTitle}</h2>
          <p>{messages.noProductsDescription}</p>
        </div>
      )}
    </main>
  );
}
