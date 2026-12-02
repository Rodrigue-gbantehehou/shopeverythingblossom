import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { getProducts, type Product } from "@/lib/catalog";
import styles from "./catalog-sources.module.css";

export async function CatalogSources({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  let products: Product[] = [];
  let unavailable = false;

  try {
    const firstPage = await getProducts(locale, 1, 100);
    products = firstPage.data;
    const totalPages = firstPage.meta.pagination?.totalPages ?? 1;
    for (let page = 2; page <= totalPages; page += 1) {
      const nextPage = await getProducts(locale, page, 100);
      products.push(...nextPage.data);
    }
  } catch {
    unavailable = true;
  }

  const referencedProducts = products.filter((product) => product.dataSource || product.images.some((image) => image.attribution));
  return <main id="main-content" className={`page-shell ${styles.sourcesPage}`}>
    <header className="page-intro"><h1>{messages.sourcesPage}</h1><p>{messages.sourcesIntro}</p></header>
    <p className={styles.databaseCredit}>
      <a href="https://world.openbeautyfacts.org/" target="_blank" rel="noreferrer">Open Beauty Facts</a>
      {" · "}<a href="https://opendatacommons.org/licenses/odbl/1-0/" target="_blank" rel="noreferrer">Open Database License (ODbL) 1.0</a>
    </p>
    {unavailable ? <p role="status">{messages.sourcesUnavailable}</p> : referencedProducts.length === 0 ? <p>{messages.noProductsDescription}</p> :
      <ul className={styles.sourceList}>{referencedProducts.map((product) => <li key={product.id}>
        <article className={styles.sourceItem}>
          <h2><Link href={`/${locale}/products/${encodeURIComponent(product.slug)}/${encodeURIComponent(product.id)}`}>{product.name ?? product.slug}</Link></h2>
          {product.dataSource && <p><strong>{messages.catalogSourceLabel}: </strong>
            <a href={product.dataSource.url ?? undefined} target="_blank" rel="noreferrer">{product.dataSource.name}</a>
            {product.dataSource.license && product.dataSource.licenseUrl && <> · <a href={product.dataSource.licenseUrl} target="_blank" rel="noreferrer">{product.dataSource.license}</a></>}
          </p>}
          {product.images.some((image) => image.attribution) && <div><strong>{messages.imageSourcesLabel}</strong><ul>
            {product.images.filter((image) => image.attribution).map((image) => <li key={image.id}>
              <a href={image.sourceUrl ?? undefined} target="_blank" rel="noreferrer">{image.attribution}</a>
              {image.license && image.licenseUrl && <> · <a href={image.licenseUrl} target="_blank" rel="noreferrer">{image.license}</a></>}
            </li>)}
          </ul></div>}
        </article>
      </li>)}</ul>}
  </main>;
}
