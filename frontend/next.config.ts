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

const nextConfig: NextConfig = {
  reactStrictMode: true,
  output: "standalone",
};

export default nextConfig;
