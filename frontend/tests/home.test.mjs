import "./tsx-loader.mjs";
import assert from "node:assert/strict";
import test from "node:test";

const { findRoutine, homeGridSize, routineSteps } = await import("../src/lib/home.ts");
const french = "Une routine fictive.\n\nÉtape 1 - Laver : Le gel nettoie.\nÉtape 2 - Hydrater : L'huile hydrate.";
const product = (id, extra = {}) => ({ id, inStock: true, price: { amountMinor: 100, currency: "XOF" }, images: [{}], description: french, ...extra });

test("the steps are read from the description, in both languages", () => {
  assert.deepEqual(routineSteps(french), [{ title: "Laver", text: "Le gel nettoie." }, { title: "Hydrater", text: "L'huile hydrate." }]);
  assert.deepEqual(routineSteps("Step 1 - Wash: The gel cleans.\r\nStep 2 - Moisturize: The oil hydrates.").map((step) => step.title), ["Wash", "Moisturize"]);
});

test("no routine without two steps, or with a lightening claim", () => {
  for (const text of [null, "", "Un gel douche.", "Étape 1 - Laver : Le gel nettoie.", french.replace("hydrate", "est éclaircissante"), french.replace("nettoie", "brightens")]) assert.deepEqual(routineSteps(text), []);
});

test("only a product that can be bought is shown", () => {
  assert.equal(findRoutine([product("a", { inStock: false }), product("b", { price: null }), product("c", { images: [] }), product("d", { description: null }), product("e")]).product.id, "e");
  assert.equal(findRoutine([product("a", { inStock: false })]), null);
});

test("the grid never ends with a hole", () => {
  assert.deepEqual([0, 1, 4, 5, 7, 8, 9, 10, 30].map(homeGridSize), [0, 1, 4, 5, 6, 8, 8, 10, 10]);
});
