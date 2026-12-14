import type { NextConfig } from "next";

if (process.env.NODE_ENV === "production") {
  const apiBaseUrl = process.env.NEXT_PUBLIC_API_BASE_URL?.trim();
  if (!apiBaseUrl) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL must be set to the production API URL before building or starting the frontend.");
  }

  let parsedApiUrl: URL;
  try {
    parsedApiUrl = new URL(apiBaseUrl);
  } catch {
    throw new Error("NEXT_PUBLIC_API_BASE_URL must be an absolute HTTP(S) URL in production.");
  }

  if (!/^https?:$/.test(parsedApiUrl.protocol) || /^(localhost|127(?:\.\d{1,3}){3}|0\.0\.0\.0|\[::1\])$/i.test(parsedApiUrl.hostname)) {
    throw new Error("NEXT_PUBLIC_API_BASE_URL must point to the deployed API, never localhost, in production.");
  }
}

// Product images are served by the API: let Next.js resize them and convert them to WebP/AVIF in production.
// In development the API runs on localhost, which the Next.js image optimizer refuses, so images stay as-is there.
const imageHosts = [process.env.NEXT_PUBLIC_API_BASE_URL, process.env.API_BASE_URL]
  .map((value) => { try { return value ? new URL(value) : null; } catch { return null; } })
  .filter((url): url is URL => url !== null);

const nextConfig: NextConfig = {
  reactStrictMode: true,
  output: "standalone",
  images: {
    unoptimized: process.env.NODE_ENV !== "production",
    formats: ["image/avif", "image/webp"],
    remotePatterns: [
      ...imageHosts.map((url) => ({ protocol: url.protocol.replace(":", "") as "http" | "https", hostname: url.hostname, pathname: "/media/**" })),
      // Demo catalogue imports keep their open-data image URLs.
      { protocol: "https", hostname: "images.openbeautyfacts.org" },
      { protocol: "https", hostname: "images.openproductsfacts.org" },
    ],
  },
};

export default nextConfig;
