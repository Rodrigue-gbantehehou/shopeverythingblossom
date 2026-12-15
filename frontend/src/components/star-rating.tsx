/** Average customer rating (approved reviews only). Renders nothing when a product has no review yet. */
export function StarRating({ rating, label, className }: { rating: { average: number; count: number } | null | undefined; label: string; className?: string }) {
  if (!rating || rating.count < 1) return null;
  const percent = Math.max(0, Math.min(100, (rating.average / 5) * 100));
  const accessibleLabel = label.replace("{average}", rating.average.toFixed(1)).replace("{count}", String(rating.count));
  return (
    <p className={`star-rating${className ? ` ${className}` : ""}`} aria-label={accessibleLabel} title={accessibleLabel}>
      <span className="star-rating-stars" aria-hidden="true">
        <span className="star-rating-empty">★★★★★</span>
        <span className="star-rating-fill" style={{ width: `${percent}%` }}>★★★★★</span>
      </span>
      <span className="star-rating-count" aria-hidden="true">({rating.count})</span>
    </p>
  );
}
