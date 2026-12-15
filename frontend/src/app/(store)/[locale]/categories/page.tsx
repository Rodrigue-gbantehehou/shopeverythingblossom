import type { Metadata } from "next";
import { notFound, redirect } from "next/navigation";
import { CategoryList } from "@/components/category-list";
import { categoriesWithProducts, getCategories, getProducts, withCategoryImages, type Category } from "@/lib/catalog";
import { parseCatalogPage } from "@/lib/catalog-query";
import { getMessages, isLocale, type Locale } from "@/lib/i18n";
import { localizedPageMetadata } from "@/lib/seo";

const PAGE_SIZE = 50;

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }): Promise<Metadata> {
  const { locale } = await params;
  if (!isLocale(locale)) return { title: "Categories" };
  const messages = getMessages(locale);
  return localizedPageMetadata(locale, "/categories", messages.categoriesSeoTitle, messages.categoriesSeoDescription);
}

export default async function CategoriesPage({ params, searchParams }: { params: Promise<{ locale: string }>; searchParams: Promise<{ page?: string | string[] }> }) {
  const [{ locale: localeParam }, query] = await Promise.all([params, searchParams]);
  if (!isLocale(localeParam)) notFound();
  const locale: Locale = localeParam;
  const page = parseCatalogPage(query.page);
  if (page === null) redirect(`/${locale}/categories`);
  const messages = getMessages(locale);
  let categories: Category[] = [];
  let totalPages = 0;
  let apiUnavailable = false;
  const [categoryResult, productResult] = await Promise.allSettled([
    getCategories(locale, page, PAGE_SIZE),
    getProducts(locale, 1, 100),
  ]);
  if (categoryResult.status === "fulfilled") {
    categories = categoryResult.value.data;
    totalPages = categoryResult.value.meta.pagination?.totalPages ?? 0;
  } else {
    apiUnavailable = true;
  }
  if (productResult.status === "fulfilled") categories = withCategoryImages(categoriesWithProducts(categories, productResult.value.data), productResult.value.data);
  if (!apiUnavailable && page > Math.max(totalPages, 1)) {
    redirect(totalPages > 0 ? `/${locale}/categories?page=${totalPages}` : `/${locale}/categories`);
  }

  return <main id="main-content" className="page-shell">
    <section className="page-intro">
      <p className="eyebrow">{messages.shop}</p>
      <h1>{messages.categories}</h1>
      <p className="section-description">{messages.categoryBrowseDescription}</p>
    </section>
    {apiUnavailable ? <div className="catalogue-message" role="status"><h2>{messages.categoryApiUnavailable}</h2></div> : <CategoryList categories={categories} locale={locale} page={page} totalPages={totalPages} />}
  </main>;
}
