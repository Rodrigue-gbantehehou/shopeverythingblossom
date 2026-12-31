import assert from "node:assert/strict";
import { createRequire } from "node:module";
import test from "node:test";

const require = createRequire(import.meta.url);
const { canonicalRedirect, installCanonicalRedirect } = require("../canonical-host.js");
const SITE = "https://shopeverythingblossom.com";
const go = (host, headers = {}, url = "/fr/shop?page=2&q=a%20b") => canonicalRedirect({ url, headers: { host, ...headers } }, SITE);

test("www goes to the main address, with its path and parameters", () => {
  for (const proto of ["http", "https", undefined]) {
    const redirect = go("www.shopeverythingblossom.com", proto ? { "x-forwarded-proto": proto } : {});
    assert.equal(redirect.status, 308);
    assert.equal(redirect.headers.Location, `${SITE}/fr/shop?page=2&q=a%20b`);
  }
});

test("http goes to https", () => {
  assert.equal(go("shopeverythingblossom.com", { "x-forwarded-proto": "http" }).headers.Location, `${SITE}/fr/shop?page=2&q=a%20b`);
});

test("https, an unknown protocol and other hosts are left alone", () => {
  assert.equal(go("shopeverythingblossom.com", { "x-forwarded-proto": "https" }), null);
  assert.equal(go("shopeverythingblossom.com"), null);
  assert.equal(go("localhost:3000", { "x-forwarded-proto": "http" }), null);
  assert.equal(go("evil.example", { "x-forwarded-proto": "http" }), null);
});

test("a proxy that always says http cannot make a browser loop", () => {
  const first = go("shopeverythingblossom.com", { "x-forwarded-proto": "http" });
  const cookie = first.headers["Set-Cookie"].split(";")[0];
  assert.equal(go("shopeverythingblossom.com", { "x-forwarded-proto": "http", cookie: `a=b; ${cookie}` }), null);
});

test("the redirect never leaves the site", () => {
  assert.equal(new URL(go("www.shopeverythingblossom.com", {}, "//evil.example/x").headers.Location).host, "shopeverythingblossom.com");
  assert.equal(go("www.shopeverythingblossom.com", {}, "http://evil.example/"), null);
});

test("the server answers the redirect itself and passes the rest on", async () => {
  const http = { ...require("node:http") };
  installCanonicalRedirect(http, SITE);
  const server = http.createServer((request, response) => response.end("next"));
  await new Promise((resolve) => server.listen(0, "127.0.0.1", resolve));
  const get = (host) => new Promise((resolve, reject) => http.get({ port: server.address().port, host: "127.0.0.1", path: "/fr", headers: { host } }, (response) => { response.resume(); resolve(response); }).on("error", reject));
  const redirected = await get("www.shopeverythingblossom.com");
  assert.equal(redirected.statusCode, 308);
  assert.equal(redirected.headers.location, `${SITE}/fr`);
  assert.equal((await get("shopeverythingblossom.com")).statusCode, 200);
  server.close();
});
