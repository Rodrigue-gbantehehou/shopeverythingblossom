import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import type { ProductFilters } from "@/lib/catalog";
import styles from "./catalog-pagination.module.css";

export function CatalogPagination({ locale, pathname, page, totalPages, query = {} }: { locale: Locale; pathname: string; page: number; totalPages: number; query?: ProductFilters }) {
  const messages = getMessages(locale);
  if (totalPages < 2) return null;
  const href = (target: number) => {
    const params = new URLSearchParams({ page: String(target) });
    for (const [key, value] of Object.entries(query)) if (value) params.set(key, value);
    return `${pathname}?${params.toString()}`;
  };
  const endPage = Math.min(totalPages, Math.max(5, page + 2));
  const startPage = Math.max(1, Math.min(page - 2, endPage - 4));
  const visiblePages = Array.from({ length: endPage - startPage + 1 }, (_, index) => startPage + index);
  return (
    <nav className={styles.pagination} aria-label={messages.pageLabel}>
      {page > 1 ? <Link rel="prev" href={href(page - 1)}>{messages.previousPage}</Link> : <span aria-disabled="true">{messages.previousPage}</span>}
      <div className={styles.pageNumbers}>
        {visiblePages.map((pageNumber) => pageNumber === page
          ? <span key={pageNumber} aria-current="page" aria-label={messages.pageOf.replace("{page}", String(pageNumber)).replace("{total}", String(totalPages))}>{pageNumber}</span>
          : <Link key={pageNumber} href={href(pageNumber)} aria-label={messages.pageOf.replace("{page}", String(pageNumber)).replace("{total}", String(totalPages))}>{pageNumber}</Link>)}
      </div>
      {page < totalPages ? <Link rel="next" href={href(page + 1)}>{messages.nextPage}</Link> : <span aria-disabled="true">{messages.nextPage}</span>}
    </nav>
  );
}
