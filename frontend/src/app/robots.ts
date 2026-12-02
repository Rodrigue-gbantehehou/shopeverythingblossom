import type { MetadataRoute } from "next";
import { getSiteUrl } from "@/lib/site-url";

export default function robots(): MetadataRoute.Robots {
  return {
    rules: {
      userAgent: "*",
      allow: ["/", "/en/", "/fr/"],
      disallow: ["/en/account", "/fr/account", "/en/admin", "/fr/admin", "/en/cart", "/fr/cart", "/en/checkout", "/fr/checkout", "/en/wishlist", "/fr/wishlist", "/en/about", "/fr/about", "/en/contact", "/fr/contact", "/en/faq", "/fr/faq", "/en/shipping", "/fr/shipping", "/en/returns", "/fr/returns", "/en/privacy", "/fr/privacy", "/en/terms", "/fr/terms", "/en/orders", "/fr/orders", "/en/order-tracking", "/fr/order-tracking", "/en/register", "/fr/register", "/en/forgot-password", "/fr/forgot-password", "/en/verify-email", "/fr/verify-email"],
    },
    sitemap: new URL("/sitemap.xml", getSiteUrl()).toString(),
  };
}
