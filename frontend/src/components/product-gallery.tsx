import Image from "next/image";
import { getMessages, type Locale } from "@/lib/i18n";
import { resolveProductImage, type Product } from "@/lib/catalog";
import styles from "./product-gallery.module.css";

export function ProductGallery({ product, locale }: { product: Product; locale: Locale }) {
  const messages = getMessages(locale);
  const images = [...product.images].sort((a, b) => Number(b.cover) - Number(a.cover) || a.position - b.position);
  const availableImages = images.flatMap((image) => {
    const src = resolveProductImage(image.path);
    return src ? [{ ...image, src }] : [];
  });

  if (availableImages.length === 0) {
    return <div className={`${styles.gallery} ${styles.empty}`}>
      <span className="image-pending">{messages.productImageUnavailable}</span>
    </div>;
  }

  return <div className={styles.gallery}>
    {availableImages.map((image, index) => <div className={index === 0 ? styles.cover : styles.image} key={image.id}>
      <Image
        src={image.src}
        alt={image.altText ?? (index === 0 ? product.name ?? "" : "")}
        fill
        sizes={index === 0 ? "(max-width: 640px) 100vw, 55vw" : "(max-width: 640px) 46vw, 27vw"}
        priority={index === 0}
        unoptimized
      />
    </div>)}
  </div>;
}
