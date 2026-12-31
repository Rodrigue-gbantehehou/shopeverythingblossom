import type { MetadataRoute } from "next";
import { getSiteUrl } from "@/lib/site-url";
import type { Product } from "@/lib/catalog";
import { getPublishedFaqs } from "@/lib/content";

type ProductPage = {
  data: Product[];
  meta?: { pagination?: { totalPages?: number } };
  errors?: unknown[];
};

const API_BASE_URL = (process.env.API_BASE_URL ?? "http://localhost:8000").replace(/\/$/, "");
const PRODUCT_UUID = /^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i;
const PRODUCT_SLUG = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;

async function getPublicProducts(): Promise<Product[]> {
  const first = await fetchProductPage(1);
  if (!first) return [];

  const pages = Math.max(1, first.meta?.pagination?.totalPages ?? 1);
  const products = [...first.data];
  for (let page = 2; page <= pages; page += 1) {
    const next = await fetchProductPage(page);
    if (!next) break;
    products.push(...next.data);
  }
  return products;
}

async function fetchProductPage(page: number): Promise<ProductPage | null> {
  try {
    const response = await fetch(`${API_BASE_URL}/api/v1/products?page=${page}&size=100&lang=en`, {
      headers: { Accept: "application/json", "Accept-Language": "en" },
      next: { revalidate: 3600 },
    });
    if (!response.ok) return null;
    const result = (await response.json()) as ProductPage;
    if (!Array.isArray(result.data) || result.errors?.length) return null;
    return result;
  } catch {
    return null;
  }
}

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const origin = getSiteUrl();
  const entries: MetadataRoute.Sitemap = [
    ...(["en", "fr"] as const).flatMap((locale) => [
      { url: new URL(`/${locale}`, origin).toString(), alternates: { languages: { en: new URL("/en", origin).toString(), "x-default": new URL("/en", origin).toString(), fr: new URL("/fr", origin).toString() } } },
      { url: new URL(`/${locale}/shop`, origin).toString(), alternates: { languages: { en: new URL("/en/shop", origin).toString(), "x-default": new URL("/en/shop", origin).toString(), fr: new URL("/fr/shop", origin).toString() } } },
      { url: new URL(`/${locale}/categories`, origin).toString(), alternates: { languages: { en: new URL("/en/categories", origin).toString(), "x-default": new URL("/en/categories", origin).toString(), fr: new URL("/fr/categories", origin).toString() } } },
      ...(["about", "contact"] as const).map((page) => ({
        url: new URL(`/${locale}/${page}`, origin).toString(),
        alternates: { languages: { en: new URL(`/en/${page}`, origin).toString(), "x-default": new URL(`/en/${page}`, origin).toString(), fr: new URL(`/fr/${page}`, origin).toString() } },
      })),
    ]),
  ];

  for (const locale of ["en", "fr"] as const) {
    if ((await getPublishedFaqs(locale)).length > 0) {
      entries.push({
        url: new URL(`/${locale}/faq`, origin).toString(),
        alternates: { languages: { en: new URL("/en/faq", origin).toString(), "x-default": new URL("/en/faq", origin).toString(), fr: new URL("/fr/faq", origin).toString() } },
      });
    }
  }

  const seen = new Set<string>();
  for (const product of await getPublicProducts()) {
    if (!PRODUCT_UUID.test(product.id) || !PRODUCT_SLUG.test(product.slug)) continue;
    const key = product.id.toLowerCase();
    if (seen.has(key)) continue;
    seen.add(key);

    const route = (locale: "en" | "fr") => `/${locale}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`;
    const englishUrl = new URL(route("en"), origin).toString();
    const frenchUrl = new URL(route("fr"), origin).toString();
    entries.push(
      { url: englishUrl, alternates: { languages: { en: englishUrl, "x-default": englishUrl, fr: frenchUrl } } },
      { url: frenchUrl, alternates: { languages: { en: englishUrl, "x-default": englishUrl, fr: frenchUrl } } },
    );
  }

  return entries;
}
