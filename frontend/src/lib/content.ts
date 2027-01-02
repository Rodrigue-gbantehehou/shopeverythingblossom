import type { Locale } from "@/lib/i18n";

type ApiEnvelope<T> = { data: T; meta: Record<string, unknown>; errors: { code?: string; message?: string }[] };

export type PublishedCmsPage = {
  key: string;
  locale: Locale;
  title: string;
  body: string;
  seoTitle: string | null;
  seoDescription: string | null;
  /** Last time the page was saved while published. */
  updatedAt?: string | null;
};

export type PublishedFaq = {
  id: string;
  position: number;
  question: string;
  answer: string;
  contentLocale: Locale;
};

function apiBaseUrl(): string {
  return (process.env.API_BASE_URL ?? "http://localhost:8000").replace(/\/$/, "");
}

async function fetchPublic<T>(path: string, locale: Locale): Promise<T | null> {
  try {
    const response = await fetch(`${apiBaseUrl()}${path}`, {
      headers: { Accept: "application/json", "Accept-Language": locale },
      cache: "no-store",
    });
    if (!response.ok) return null;
    const envelope = await response.json() as ApiEnvelope<T>;
    return envelope.data ?? null;
  } catch {
    return null;
  }
}

export function getPublishedCmsPage(key: string, locale: Locale): Promise<PublishedCmsPage | null> {
  return fetchPublic<PublishedCmsPage>(`/api/v1/content/pages/${encodeURIComponent(key)}?lang=${locale}`, locale);
}

export async function getPublishedFaqs(locale: Locale): Promise<PublishedFaq[]> {
  const result = await fetchPublic<PublishedFaq[]>(`/api/v1/faqs?page=1&size=100&lang=${locale}`, locale);
  return result ?? [];
}

export type HomeBanner = {
  id: string;
  kind: "product" | "message";
  imagePath: string | null;
  mobileImagePath: string | null;
  heading: string;
  body: string | null;
  callToActionLabel: string | null;
  callToActionReference: string | null;
};

/** Active campaign banners (admin › Banners) for the home hero, already localized by the API. */
export async function getActiveBanners(locale: Locale): Promise<HomeBanner[]> {
  return (await fetchPublic<HomeBanner[]>(`/api/v1/banners?lang=${locale}`, locale)) ?? [];
}
