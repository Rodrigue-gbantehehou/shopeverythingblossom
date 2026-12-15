import type { Locale } from "@/lib/i18n";

export type ProductImage = {
  id: string;
  path: string;
  position: number;
  cover: boolean;
  altText: string | null;
  attribution: string | null;
  sourceUrl: string | null;
  license: string | null;
  licenseUrl: string | null;
};

export type Product = {
  id: string;
  slug: string;
  brand: string | null;
  barcode: string | null;
  packageQuantity: string | null;
  dataSource: { name: string; url: string | null; license: string | null; licenseUrl: string | null } | null;
  name: string | null;
  description: string | null;
  seoTitle: string | null;
  seoDescription: string | null;
  contentLocale: Locale | null;
  price: { amountMinor: number; currency: "XOF" } | null;
  promotionPrice: { amountMinor: number; currency: "XOF" } | null;
  stockQuantity: number;
  categories: { id: string; slug: string; name: string | null; contentLocale: Locale | null }[];
  inStock: boolean;
  images: ProductImage[];
  featured: boolean;
  /** Approved reviews only; null when the product has none (older APIs omit it). */
  rating?: { average: number; count: number } | null;
};

export type ProductReview = {
  id: string;
  productId: string;
  rating: number;
  locale: Locale;
  title: string | null;
  content: string;
  createdAt: string;
};

type ApiEnvelope<T> = {
  data: T;
  meta: {
    pagination?: PaginationMeta;
    facets?: { brands?: string[] };
    [key: string]: unknown;
  };
  errors: { code?: string; message?: string }[];
};

export type PaginationMeta = { page: number; size: number; totalItems: number; totalPages: number };
export type CmsPage = { key: string; locale: Locale; title: string; body: string; seoTitle: string | null; seoDescription: string | null };

export type Category = {
  id: string;
  slug: string;
  imagePath: string | null;
  name: string | null;
  description: string | null;
  contentLocale: Locale | null;
  parentId: string | null;
};

/** Keeps only categories that hold at least one product, directly or through a subcategory, so empty departments never show in menus. */
export function categoriesWithProducts(categories: Category[], products: Product[]): Category[] {
  const used = new Set(products.flatMap((product) => product.categories.map((category) => category.id)));
  const byId = new Map(categories.map((category) => [category.id, category]));
  for (const id of [...used]) {
    let parentId = byId.get(id)?.parentId ?? null;
    while (parentId && !used.has(parentId)) { used.add(parentId); parentId = byId.get(parentId)?.parentId ?? null; }
  }
  return categories.filter((category) => used.has(category.id));
}

export function withCategoryImages(categories: Category[], products: Product[]): Category[] {
  return categories.map((category) => {
    if (category.imagePath) return category;
    const relatedCategoryIds = new Set([category.id]);
    let foundChild = true;
    while (foundChild) {
      foundChild = false;
      for (const candidate of categories) {
        if (candidate.parentId && relatedCategoryIds.has(candidate.parentId) && !relatedCategoryIds.has(candidate.id)) {
          relatedCategoryIds.add(candidate.id);
          foundChild = true;
        }
      }
    }
    const relatedProduct = products.find((product) =>
      product.categories.some((productCategory) => relatedCategoryIds.has(productCategory.id))
      && product.images.length > 0,
    );
    const cover = relatedProduct?.images.find((image) => image.cover) ?? relatedProduct?.images[0];
    return cover ? { ...category, imagePath: cover.path } : category;
  });
}

function apiBaseUrl(): string {
  return (process.env.NEXT_PUBLIC_API_BASE_URL ?? process.env.API_BASE_URL ?? "http://localhost:8000").replace(/\/$/, "");
}

async function fetchApi<T>(path: string, locale: Locale): Promise<ApiEnvelope<T>> {
  const response = await fetch(`${apiBaseUrl()}${path}`, {
    headers: { Accept: "application/json", "Accept-Language": locale },
    cache: "no-store",
  });

  if (!response.ok) {
    throw new Error(`Catalogue API returned ${response.status}`);
  }

  return (await response.json()) as ApiEnvelope<T>;
}

export type ProductFilters = { q?: string; category?: string; brand?: string; inStock?: "true" | "false" };

export async function getProducts(locale: Locale, page = 1, size = 24, filters: ProductFilters = {}) {
  const query = new URLSearchParams({ page: String(page), size: String(size), lang: locale });
  if (filters.q) query.set("q", filters.q);
  if (filters.category) query.set("category", filters.category);
  if (filters.brand) query.set("brand", filters.brand);
  if (filters.inStock) query.set("inStock", filters.inStock);
  return fetchApi<Product[]>(`/api/v1/products?${query.toString()}`, locale);
}

export async function getCategories(locale: Locale, page = 1, size = 50) {
  return fetchApi<Category[]>(`/api/v1/categories?page=${page}&size=${size}&lang=${locale}`, locale);
}

export async function getPublishedPage(key: string, locale: Locale): Promise<CmsPage | null> {
  try {
    return (await fetchApi<CmsPage>(`/api/v1/content/pages/${encodeURIComponent(key)}?lang=${locale}`, locale)).data;
  } catch {
    return null;
  }
}

export async function getProduct(id: string, locale: Locale) {
  return fetchApi<Product>(`/api/v1/products/${encodeURIComponent(id)}?lang=${locale}`, locale);
}

export async function getProductReviews(productId: string, locale: Locale, page = 1, size = 20) {
  return fetchApi<ProductReview[]>(`/api/v1/products/${encodeURIComponent(productId)}/reviews?page=${page}&size=${Math.min(100, Math.max(1, size))}`, locale);
}

export function resolveProductImage(path: string): string | null {
  try {
    const url = new URL(path, `${apiBaseUrl()}/`);
    if (url.protocol !== "http:" && url.protocol !== "https:") return null;
    return url.toString();
  } catch {
    return null;
  }
}

export function formatPrice(amountMinor: number, currency: string, locale: Locale): string {
  try {
    const formatter = new Intl.NumberFormat(locale === "fr" ? "fr-FR" : "en-US", {
      style: "currency",
      currency,
    });
    const fractionDigits = formatter.resolvedOptions().maximumFractionDigits ?? 2;
    return formatter.format(amountMinor / 10 ** fractionDigits);
  } catch {
    return `${amountMinor} ${currency}`;
  }
}
