/**
 * Category icons chosen in the admin (stored as a key on the category) and shown on the storefront.
 * Line icons, 24x24, drawn with currentColor. To add one: add a key here; the API accepts any lowercase key.
 */
export const categoryIcons: Record<string, { en: string; fr: string; d: string }> = {
  beauty: { en: "Beauty", fr: "Beauté", d: "M6.8 14.2c-1-1.4-1.4-3.1-1.4-5.1a6.6 6.6 0 0 1 13.2 0v2.1l-1.8 3.1-1-2.1c-1.8.6-4.2.1-5.4-1.4-.5 1.7-1.8 3-3.6 3.4zM8.2 9.4c0-2.1 1.7-3.8 3.8-3.8s3.8 1.7 3.8 3.8v3.2a3.8 3.8 0 0 1-7.6 0zM4 21c.2-2.9 2.4-5.1 5.2-5.1h5.6c2.8 0 5 2.2 5.2 5.1M10 10.5h.01M14 10.5h.01M10.5 13.3c.9.8 2.1.8 3 0" },
  perfume: { en: "Perfume", fr: "Parfum", d: "M10 3h4v3h-4zM12 6v2M7 8h10a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1zM9 14h6" },
  skincare: { en: "Skincare", fr: "Soins", d: "M6 9h12v10a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2zM8 5h8v4H8zM9 14h6" },
  makeup: { en: "Makeup", fr: "Maquillage", d: "M8 12h8v9H8zM9 12l1-4h4l1 4M10 8c0-2 1-4 2-5 1 1 2 3 2 5M8 16h8" },
  hair: { en: "Hair", fr: "Cheveux", d: "M6 3v18M10 3v18M6 8h4M14 4l4 16M18 4l-4 16" },
  bag: { en: "Bags", fr: "Sacs", d: "M5 8h14l-1 13H6zM9 8V6a3 3 0 0 1 6 0v2" },
  fashion: { en: "Fashion", fr: "Mode", d: "M8 3l-5 4 3 3 2-1v12h8V9l2 1 3-3-5-4a4 4 0 0 1-8 0z" },
  shoes: { en: "Shoes", fr: "Chaussures", d: "M3 17v-6l5-1 3 3 6 1a4 4 0 0 1 4 3v1zM3 17h18v2H3z" },
  jewelry: { en: "Jewellery", fr: "Bijoux", d: "M6 3h12l3 5-9 13L3 8zM3 8h18M9 3l3 5 3-5M12 8v13" },
  watch: { en: "Watches", fr: "Montres", d: "M9 2h6l1 4H8zM8 18h8l-1 4H9zM12 9v3l2 2M12 6a6 6 0 1 1 0 12 6 6 0 0 1 0-12z" },
  home: { en: "Home", fr: "Maison", d: "M3 11l9-7 9 7M5 9.5V20h14V9.5M10 20v-6h4v6" },
  kitchen: { en: "Kitchen", fr: "Cuisine", d: "M4 10h16v3a6 6 0 0 1-6 6h-4a6 6 0 0 1-6-6zM2 10h20M9 6c0-1 1-1 1-2M13 6c0-1 1-1 1-2" },
  decor: { en: "Decoration", fr: "Décoration", d: "M8 21h8M12 21v-6M7 15h10l-2-8H9zM12 7V3" },
  electronics: { en: "Electronics", fr: "High-tech", d: "M7 2h10a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zM11 18h2" },
  computer: { en: "Computers", fr: "Informatique", d: "M4 5h16v10H4zM2 19h20M9 15v4M15 15v4" },
  audio: { en: "Audio", fr: "Audio", d: "M4 14a8 8 0 0 1 16 0M4 14v4a2 2 0 0 0 2 2h1v-7H6a2 2 0 0 0-2 2M20 14v4a2 2 0 0 1-2 2h-1v-7h1a2 2 0 0 1 2 2" },
  baby: { en: "Baby & kids", fr: "Bébé & enfants", d: "M12 4a7 7 0 1 1 0 14 7 7 0 0 1 0-14zM9.5 10h.01M14.5 10h.01M10 14c1 1 3 1 4 0M12 4c0-1 1-2 2-2" },
  toys: { en: "Toys", fr: "Jouets", d: "M8 4a3 3 0 1 1 0 6 3 3 0 0 1 0-6zM16 4a3 3 0 1 1 0 6 3 3 0 0 1 0-6zM6 13h12l-1 8H7z" },
  food: { en: "Groceries", fr: "Épicerie", d: "M4 7h16l-2 13H6zM8 7l2-4M16 7l-2-4M9 12v4M15 12v4M12 12v4" },
  drinks: { en: "Drinks", fr: "Boissons", d: "M7 3h10l-1 18H8zM7.5 8h9" },
  health: { en: "Health", fr: "Santé", d: "M12 20s-8-5-8-11a4 4 0 0 1 8-1 4 4 0 0 1 8 1c0 6-8 11-8 11zM9 11h6M12 8v6" },
  sport: { en: "Sport", fr: "Sport", d: "M12 3a9 9 0 1 1 0 18 9 9 0 0 1 0-18zM3.5 9h17M3.5 15h17M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18" },
  books: { en: "Books", fr: "Livres", d: "M4 4h6a2 2 0 0 1 2 2v14a2 2 0 0 0-2-2H4zM20 4h-6a2 2 0 0 0-2 2v14a2 2 0 0 1 2-2h6z" },
  gift: { en: "Gifts", fr: "Cadeaux", d: "M3 9h18v4H3zM5 13h14v8H5zM12 9v12M12 9c-2-4-6-3-5 0M12 9c2-4 6-3 5 0" },
  tools: { en: "Tools", fr: "Bricolage", d: "M14 6a4 4 0 0 0 5 5l-9 9a2 2 0 0 1-3-3l9-9a4 4 0 0 0-2-2z" },
  car: { en: "Auto", fr: "Auto", d: "M3 16v-4l2-5h14l2 5v4zM3 16h18v2H3zM7 18v2M17 18v2M7 13h.01M17 13h.01" },
  pets: { en: "Pets", fr: "Animaux", d: "M12 13c3 0 5 3 5 5s-2 2-5 1-5 1-5-1 2-5 5-5zM6 10a1.5 2 0 1 1 0 .1zM18 10a1.5 2 0 1 1 0 .1zM9.5 6a1.5 2 0 1 1 0 .1zM14.5 6a1.5 2 0 1 1 0 .1z" },
  phone: { en: "Phones", fr: "Téléphones", d: "M8 2h8a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM10 5h4" },
  other: { en: "Other", fr: "Divers", d: "M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z" },
};

export function CategoryIcon({ icon, className }: { icon: string | null | undefined; className?: string }) {
  const entry = categoryIcons[icon ?? ""] ?? categoryIcons.other;
  return <svg className={className} viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth={1.5} strokeLinecap="round" strokeLinejoin="round"><path d={entry.d} /></svg>;
}
