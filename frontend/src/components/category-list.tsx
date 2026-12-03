import Image from "next/image";
import Link from "next/link";
import type { Category } from "@/lib/catalog";
import { resolveProductImage } from "@/lib/catalog";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { CatalogPagination } from "@/components/catalog-pagination";
import styles from "./category-list.module.css";

export function CategoryList({ categories, locale, page, totalPages }: { categories: Category[]; locale: Locale; page: number; totalPages: number }) {
  const messages = getMessages(locale);
  return <>
    {categories.length ? <ul className={styles.grid}>
      {categories.map((category) => {
        const image = category.imagePath ? resolveProductImage(category.imagePath) : null;
        return <li className={`${styles.card}${image ? ` ${styles.withImage}` : ""}`} id={`category-${category.slug}`} key={category.id}>
          <div className={styles.visual} aria-hidden="true">
            {image && <Image className={styles.image} src={image} alt="" fill sizes="(max-width: 760px) 92vw, 31vw" unoptimized />}
          </div>
          <div className={styles.copy}>
            {category.parentId && <span className={styles.parent}>{messages.categoryParent}</span>}
            <h2>{category.name ?? category.slug}</h2>
            {category.description && <p>{category.description}</p>}
          </div>
          <Link className={styles.categoryLink} href={`/${locale}/shop?category=${encodeURIComponent(category.id)}`}>{messages.viewCategoryProducts}<span aria-hidden="true">→</span></Link>
        </li>;
      })}
    </ul> : <div className="catalogue-message"><h2>{messages.categoryEmpty}</h2></div>}
    <CatalogPagination locale={locale} pathname={`/${locale}/categories`} page={page} totalPages={totalPages} />
  </>;
}
