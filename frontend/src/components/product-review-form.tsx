"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";
import { ApiRequestError, useSession } from "@/lib/session";
import { getMessages, type Locale } from "@/lib/i18n";
import styles from "./product-review-form.module.css";

export function ProductReviewForm({ productId, locale }: { productId: string; locale: Locale }) {
  const messages = getMessages(locale);
  const { isAuthenticated, isRestoring, request } = useSession();
  const [rating, setRating] = useState("5");
  const [title, setTitle] = useState("");
  const [content, setContent] = useState("");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [submitted, setSubmitted] = useState(false);
  const [error, setError] = useState("");

  async function submitReview(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (isSubmitting) return;
    setIsSubmitting(true);
    setError("");
    setSubmitted(false);
    try {
      await request(`/api/v1/products/${encodeURIComponent(productId)}/reviews?lang=${locale}`, {
        method: "POST",
        body: JSON.stringify({ rating: Number(rating), title: title.trim() || null, content: content.trim() }),
      }, { requiresAuth: true });
      setTitle("");
      setContent("");
      setSubmitted(true);
    } catch (reason) {
      setError(reason instanceof ApiRequestError && reason.code === "rate_limit_exceeded" ? messages.reviewTooMany : messages.reviewSubmitError);
    } finally {
      setIsSubmitting(false);
    }
  }

  return <section className={styles.reviewForm} aria-labelledby="leave-review-title">
    <h3 id="leave-review-title">{messages.reviewFormTitle}</h3>
    {isRestoring ? <p role="status">{messages.loading}</p> : !isAuthenticated ? <div className={styles.signInPrompt}>
      <p>{messages.reviewSignInPrompt}</p>
      <div>
        <Link href={`/${locale}/account/login`}>{messages.signIn}</Link>
        <Link href={`/${locale}/register`}>{messages.createAccount}</Link>
      </div>
    </div> : <>
      <p className={styles.moderationNote}>{messages.reviewModerationNote}</p>
      <form onSubmit={(event) => void submitReview(event)}>
        <label>
          <span>{messages.reviewRatingLabel}</span>
          <select value={rating} onChange={(event) => setRating(event.target.value)}>
            {[5, 4, 3, 2, 1].map((value) => <option key={value} value={value}>{value} ★</option>)}
          </select>
        </label>
        <label>
          <span>{messages.reviewTitleLabel}</span>
          <input type="text" maxLength={180} value={title} onChange={(event) => setTitle(event.target.value)} />
        </label>
        <label>
          <span>{messages.reviewContentLabel}</span>
          <textarea required maxLength={5000} rows={5} value={content} onChange={(event) => setContent(event.target.value)} />
        </label>
        {error && <p className={styles.error} role="alert">{error}</p>}
        {submitted && <p className={styles.success} role="status">{messages.reviewSubmittedPending}</p>}
        <button type="submit" disabled={isSubmitting || content.trim().length === 0}>
          {isSubmitting ? messages.loading : messages.reviewSubmit}
        </button>
      </form>
    </>}
  </section>;
}
