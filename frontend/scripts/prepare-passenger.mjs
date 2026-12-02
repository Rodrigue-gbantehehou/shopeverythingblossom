import { cp, mkdir, rm } from "node:fs/promises";
import path from "node:path";
import { fileURLToPath } from "node:url";

const frontendRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const standaloneRoot = path.join(frontendRoot, ".next", "standalone");
const deployRoot = path.join(frontendRoot, "passenger-dist");

await rm(deployRoot, { recursive: true, force: true });
await mkdir(deployRoot, { recursive: true });
await cp(standaloneRoot, deployRoot, { recursive: true });
await cp(path.join(frontendRoot, ".next", "static"), path.join(deployRoot, ".next", "static"), { recursive: true });

const publicRoot = path.join(frontendRoot, "public");
await cp(publicRoot, path.join(deployRoot, "public"), { recursive: true, force: true });

console.log(`Passenger deployment directory prepared: ${deployRoot}`);
