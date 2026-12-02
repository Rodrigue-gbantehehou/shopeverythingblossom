"use client";

import { useWishlist } from "@/lib/wishlist";
import { getMessages, type Locale } from "@/lib/i18n";

export function WishlistToggle({ productId, locale }: { productId: string; locale: Locale }) {
  const messages = getMessages(locale);
  const { contains, toggle, ready } = useWishlist();
  const saved = contains(productId);
  return <button className="wishlist-toggle" type="button" disabled={!ready} aria-pressed={saved} aria-label={saved ? messages.removeFromWishlist : messages.addToWishlist} onClick={() => toggle(productId)}>
    <span aria-hidden="true">{saved ? "♥" : "♡"}</span><span>{saved ? messages.saved : messages.save}</span>
  </button>;
}
