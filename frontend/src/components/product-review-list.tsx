"use client";

import { useState } from "react";
import { getProductReviews, type ProductReview } from "@/lib/catalog";
import { getMessages, type Locale } from "@/lib/i18n";

export function ProductReviewList({
  productId,
  initialReviews,
  total,
  locale,
  className,
}: {
  productId: string;
  initialReviews: ProductReview[];
  total: number;
  locale: Locale;
  className?: string;
}) {
  const messages = getMessages(locale);
  const [reviews, setReviews] = useState(initialReviews);
  const [page, setPage] = useState(1);
  const [isLoading, setIsLoading] = useState(false);
  const [error, setError] = useState(false);

  async function loadMore() {
    if (isLoading || reviews.length >= total) return;
    setIsLoading(true);
    setError(false);
    try {
      const nextPage = page + 1;
      const response = await getProductReviews(productId, locale, nextPage);
      setReviews((current) => [...current, ...response.data]);
      setPage(nextPage);
    } catch {
      setError(true);
    } finally {
      setIsLoading(false);
    }
  }

  return <>
    <div className={`product-review-list${className ? ` ${className}` : ""}`}>
      {reviews.map((review) => (
        <article className="product-review" key={review.id}>
          <div className="product-review-heading">
            <div>
              <h3>{review.title || messages.customerReview}</h3>
              <p className="product-review-rating" aria-label={messages.reviewRating.replace("{rating}", String(review.rating))}>{"★".repeat(review.rating)}{"☆".repeat(Math.max(0, 5 - review.rating))}</p>
            </div>
            <time dateTime={review.createdAt}>{new Intl.DateTimeFormat(locale === "fr" ? "fr-FR" : "en-US", { dateStyle: "medium" }).format(new Date(review.createdAt))}</time>
          </div>
          <p>{review.content}</p>
        </article>
      ))}
    </div>
    {error && <p role="status">{messages.reviewLoadError}</p>}
    {reviews.length < total && <button className="product-reviews-more" type="button" disabled={isLoading} onClick={() => void loadMore()}>
      {isLoading ? messages.loading : messages.loadMoreReviews}
    </button>}
  </>;
}
