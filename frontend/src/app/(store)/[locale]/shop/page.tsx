import type { Metadata } from "next";
import Link from "next/link";
import { notFound, redirect } from "next/navigation";
import { CatalogProductList } from "@/components/catalog-product-list";
import { CatalogPagination } from "@/components/catalog-pagination";
import { getProducts, type Product } from "@/lib/catalog";
import { parseCatalogPage } from "@/lib/catalog-query";
import { getMessages, isLocale, type Locale } from "@/lib/i18n";
import styles from "./shop-page.module.css";
import { cookies } from "next/headers";

const PAGE_SIZE = 24;

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  if (!isLocale(locale)) return { title: "Shop" };
  return { title: getMessages(locale).shop };
}

export default async function ShopPage({
  params,
  searchParams,
}: {
  params: Promise<{ locale: string }>;
  searchParams: Promise<{ page?: string | string[] }>;
}) {
  const [{ locale: localeParam }, query] = await Promise.all([params, searchParams]);
  if (!isLocale(localeParam)) notFound();

  const locale: Locale = localeParam;
  const messages = getMessages(locale);
  const page = parseCatalogPage(query.page);
  if (page === null) redirect(`/${locale}/shop`);
  let totalPages = 0;
  let products: Product[] = [];
  let apiUnavailable = false;

  try {
    const marketId = (await cookies()).get("sales_market")?.value ?? null;
    const response = await getProducts(locale, page, PAGE_SIZE, marketId);
    products = response.data;
    totalPages = response.meta.pagination?.totalPages ?? 0;
  } catch {
    apiUnavailable = true;
  }
  if (!apiUnavailable && page > Math.max(totalPages, 1)) {
    redirect(totalPages > 0 ? `/${locale}/shop?page=${totalPages}` : `/${locale}/shop`);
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
      ) : products.length > 0 ? (
        <section className={styles.catalogue} aria-label={messages.shop}>
          <CatalogProductList products={products} locale={locale} squareCorners />
          <CatalogPagination locale={locale} pathname={`/${locale}/shop`} page={page} totalPages={totalPages} />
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
