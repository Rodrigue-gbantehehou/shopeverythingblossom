const FALLBACK_SITE_URL = "https://shopeverythingblossom.com";

/** Canonical public origin. Configure NEXT_PUBLIC_SITE_URL for local/staging deployments. */
export function getSiteUrl(): URL {
  const configured = process.env.NEXT_PUBLIC_SITE_URL;
  if (configured) {
    try {
      const parsed = new URL(configured);
      if (parsed.protocol === "http:" || parsed.protocol === "https:") return parsed;
    } catch {
      // Keep metadata generation available when the optional value is malformed.
    }
  }

  return new URL(FALLBACK_SITE_URL);
}
