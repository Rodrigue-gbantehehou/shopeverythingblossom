import type { MetadataRoute } from "next";
import { getSiteUrl } from "@/lib/site-url";

export default function robots(): MetadataRoute.Robots {
  return {
    rules: {
      userAgent: "*",
      disallow: ["/en/account", "/fr/account", "/en/admin", "/fr/admin", "/en/cart", "/fr/cart", "/en/checkout", "/fr/checkout", "/en/wishlist", "/fr/wishlist", "/en/orders", "/fr/orders", "/en/order-tracking", "/fr/order-tracking", "/en/register", "/fr/register", "/en/forgot-password", "/fr/forgot-password", "/en/verify-email", "/fr/verify-email", "/en/reset-password", "/fr/reset-password", "/en/newsletter/unsubscribe", "/fr/newsletter/unsubscribe"],
    },
    sitemap: new URL("/sitemap.xml", getSiteUrl()).toString(),
  };
}
