/* Lets `node --test` import the components as they are, with what the project already has:
 * TypeScript compiles them, and the two modules that need a browser or an account are replaced. */
import { registerHooks } from "node:module";
import { existsSync, readFileSync } from "node:fs";
import { fileURLToPath, pathToFileURL } from "node:url";
import path from "node:path";
import ts from "typescript";

const src = path.join(import.meta.dirname, "..", "src");
const stubs = {
  "next/navigation": `export const usePathname = () => globalThis.testPathname; export const useRouter = () => ({ push() {}, replace() {} });`,
  "@/lib/session": `export class ApiRequestError extends Error {} export const useSession = () => ({ request: async () => [], isAuthenticated: true, isRestoring: false });`,
  "next/link": `import { jsx } from "react/jsx-runtime"; export default (props) => jsx("a", props);`,
  "next/image": `import { jsx } from "react/jsx-runtime"; export default ({ src, alt }) => jsx("img", { src, alt });`,
};
const withExtension = (file) => [file, `${file}.tsx`, `${file}.ts`].find((candidate) => /\.\w+$/.test(candidate) && existsSync(candidate));

registerHooks({
  resolve(specifier, context, next) {
    if (stubs[specifier]) return { url: `stub:${specifier}`, format: "module", shortCircuit: true };
    const base = specifier.startsWith("@/") ? path.join(src, specifier.slice(2)) : specifier.startsWith(".") && context.parentURL?.startsWith("file:") ? path.resolve(path.dirname(fileURLToPath(context.parentURL)), specifier) : null;
    const file = base?.startsWith(src) ? withExtension(base) : undefined;
    if (file) return { url: pathToFileURL(file).href, format: "module", shortCircuit: true };
    return next(specifier, context.parentURL?.startsWith("stub:") ? { ...context, parentURL: import.meta.url } : context);
  },
  load(url, context, next) {
    if (url.startsWith("stub:")) return { format: "module", source: stubs[url.slice(5)], shortCircuit: true };
    if (url.endsWith(".css")) return { format: "module", source: "export default {};", shortCircuit: true };
    if (!url.startsWith(pathToFileURL(src).href) || !/\.tsx?$/.test(url)) return next(url, context);
    const source = ts.transpileModule(readFileSync(fileURLToPath(url), "utf8"), { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.ReactJSX } }).outputText;
    return { format: "module", source, shortCircuit: true };
  },
});
