import type { Product } from "@/lib/catalog";

export type RoutineStep = { title: string; text: string };

/** Lines such as "Step 1 - Wash: …" or "Étape 1 - Laver : …" that the shop writes in a product description. */
const STEP = /^[ \t]*(?:step|[ée]tape)[ \t]*\d+[ \t]*[-–—:.][ \t]*([^:\n]{1,40}?)[ \t]*:[ \t]*(\S.*)$/gimu;
/** The home page repeats no skin lightening claim, even when a product page makes one. */
const LIGHTENING = /[ée]clairci|blanchi|d[ée]pigment|lighten|bleach|whiten|brighten/iu;

export function routineSteps(description: string | null): RoutineStep[] {
  const steps = [...(description ?? "").matchAll(STEP)].map(([, title, text]) => ({ title: title.trim(), text: text.trim() }));
  return steps.length >= 2 && steps.length <= 4 && !steps.some((step) => LIGHTENING.test(`${step.title} ${step.text}`)) ? steps : [];
}

/** The first product that can be bought now, has a photo and describes a routine. */
export function findRoutine(products: Product[]): { product: Product; steps: RoutineStep[] } | null {
  for (const product of products) {
    if (!product.inStock || !product.price || product.images.length === 0) continue;
    const steps = routineSteps(product.description);
    if (steps.length > 0) return { product, steps };
  }
  return null;
}

/** How many products the home grid shows: 7 and 9 would leave a hole at the end of the last row. */
export function homeGridSize(total: number): number {
  const shown = Math.min(total, 10);
  return shown === 7 || shown === 9 ? shown - 1 : shown;
}
