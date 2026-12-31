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

// Sent in production only: the development server needs eval and websockets.
const apiOrigins = [...new Set(imageHosts.map((url) => url.origin))].join(" ");
const securityHeaders = [
  // 30 days, for this address only: no subdomains and no preload list, so it stays reversible.
  { key: "Strict-Transport-Security", value: "max-age=2592000" },
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "X-Frame-Options", value: "SAMEORIGIN" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=()" },
];
const contentSecurityHeaders = [
  { key: "Content-Security-Policy", value: "frame-ancestors 'self'; base-uri 'self'; object-src 'none'" },
  // The complete policy only reports in the browser console for now: it blocks nothing.
  {
    key: "Content-Security-Policy-Report-Only",
    value: [
      "default-src 'self'",
      "script-src 'self' 'unsafe-inline'",
      "style-src 'self' 'unsafe-inline'",
      `img-src 'self' data: blob: ${apiOrigins} https://images.openbeautyfacts.org https://images.openproductsfacts.org`,
      "font-src 'self'",
      `connect-src 'self' ${apiOrigins}`,
      "frame-src 'self' blob:",
    ].join("; "),
  },
];

const nextConfig: NextConfig = {
  async headers() {
    if (process.env.NODE_ENV !== "production") return [];
    return [
      { source: "/:path*", headers: securityHeaders },
      // Resized images already carry their own, stricter policy.
      { source: "/((?!_next/image).*)", headers: contentSecurityHeaders },
    ];
  },
  async redirects() {
    // Former addresses: a customer follows orders in the account.
    return ["orders", "order-tracking"].map((page) => ({ source: `/:locale(en|fr)/${page}`, destination: "/:locale/account?tab=orders", permanent: true }));
  },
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
