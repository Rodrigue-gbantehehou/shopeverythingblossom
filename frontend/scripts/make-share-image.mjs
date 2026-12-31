// Makes public/brand/share-1200x630.jpg (picture shown when the home page is shared) and src/app/favicon.ico.
// Usage: node scripts/make-share-image.mjs photo1.jpg photo2.jpg photo3.jpg (real photos of the shop's products)
import { writeFile } from "node:fs/promises";
import sharp from "sharp";

const photos = process.argv.slice(2);
if (photos.length !== 3) throw new Error("Give three product photos.");

const [width, height, photoWidth, gap] = [1200, 630, 384, 24];
const photoHeight = 408;
const logo = await sharp("public/brand/blossom-treasure-cosmetics-20261206.png").resize({ height: 150 }).toBuffer({ resolveWithObject: true });
const tiles = await Promise.all(photos.map((photo) => sharp(photo).rotate().resize(photoWidth - gap, photoHeight, { fit: "cover" }).toBuffer()));
const left = Math.round((width - 3 * (photoWidth - gap) - 2 * gap) / 2);
await sharp({ create: { width, height, channels: 3, background: "#F8F5F1" } })
  .composite([
    { input: logo.data, top: 24, left: Math.round((width - logo.info.width) / 2) },
    ...tiles.map((input, index) => ({ input, top: 198, left: left + index * photoWidth })),
  ])
  .jpeg({ quality: 84, mozjpeg: true })
  .toFile("public/brand/share-1200x630.jpg");

// An .ico file is a small index followed by the PNG pictures.
const sizes = [16, 32, 48];
const icons = await Promise.all(sizes.map((size) => sharp("src/app/icon.png").resize(size, size).png().toBuffer()));
const head = Buffer.alloc(6 + 16 * sizes.length);
head.writeUInt16LE(1, 2);
head.writeUInt16LE(sizes.length, 4);
let offset = head.length;
icons.forEach((icon, index) => {
  const at = 6 + 16 * index;
  head.writeUInt8(sizes[index], at);
  head.writeUInt8(sizes[index], at + 1);
  head.writeUInt16LE(1, at + 4);
  head.writeUInt16LE(32, at + 6);
  head.writeUInt32LE(icon.length, at + 8);
  head.writeUInt32LE(offset, at + 12);
  offset += icon.length;
});
await writeFile("src/app/favicon.ico", Buffer.concat([head, ...icons]));
