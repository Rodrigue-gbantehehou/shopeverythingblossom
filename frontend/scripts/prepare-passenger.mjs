import { cp, mkdir } from "node:fs/promises";
import path from "node:path";
import { fileURLToPath } from "node:url";

const frontendRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const standaloneRoot = path.join(frontendRoot, ".next", "standalone");
const standaloneNext = path.join(standaloneRoot, ".next");

await mkdir(standaloneNext, { recursive: true });
await cp(path.join(frontendRoot, ".next", "static"), path.join(standaloneNext, "static"), { recursive: true, force: true });

const publicRoot = path.join(frontendRoot, "public");
await cp(publicRoot, path.join(standaloneRoot, "public"), { recursive: true, force: true });

console.log(`Passenger standalone runtime prepared: ${standaloneRoot}`);
