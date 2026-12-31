// Sends the "www" address and plain http to the one public address, before Next.js handles the request.
// It reads the headers exactly as the hosting proxy sent them: Next.js fills in a missing protocol itself.
const FALLBACK_SITE_URL = "https://shopeverythingblossom.com";
const LOOP_GUARD_COOKIE = "https_redirect";

function siteUrl(value) {
  try {
    const url = new URL(value || FALLBACK_SITE_URL);
    return url.protocol === "https:" ? url : null;
  } catch {
    return new URL(FALLBACK_SITE_URL);
  }
}

/** Returns the redirect to answer with, or null when Next.js must handle the request. */
function canonicalRedirect(request, configuredSiteUrl) {
  const site = siteUrl(configuredSiteUrl);
  const path = request.url || "/";
  if (!site || !path.startsWith("/")) return null;

  const host = String(request.headers.host || "").toLowerCase().replace(/:\d+$/, "");
  const location = `${site.origin}${path}`;
  if (host === `www.${site.hostname}`) return { status: 308, headers: { Location: location } };
  if (host !== site.hostname) return null;

  // Without this header the original protocol is unknown: never guess, it could redirect for ever.
  const protocol = String(request.headers["x-forwarded-proto"] || "").split(",")[0].trim().toLowerCase();
  if (protocol !== "http") return null;
  // A proxy that calls https requests "http" would loop: a visitor is redirected at most once a minute.
  const cookies = String(request.headers.cookie || "").split(";").map((cookie) => cookie.trim());
  if (cookies.includes(`${LOOP_GUARD_COOKIE}=1`)) return null;
  return { status: 308, headers: { Location: location, "Set-Cookie": `${LOOP_GUARD_COOKIE}=1; Max-Age=60; Path=/; HttpOnly; SameSite=Lax` } };
}

/** Wraps the listener that Next.js gives to http.createServer. */
function installCanonicalRedirect(http, configuredSiteUrl) {
  const createServer = http.createServer;
  http.createServer = function (...args) {
    const index = args.findIndex((argument) => typeof argument === "function");
    if (index >= 0) {
      const listener = args[index];
      args[index] = function (request, response) {
        const redirect = canonicalRedirect(request, configuredSiteUrl);
        if (!redirect) return listener.call(this, request, response);
        response.writeHead(redirect.status, { ...redirect.headers, "Cache-Control": "no-store", "Content-Length": "0" });
        response.end();
      };
    }
    return createServer.apply(this, args);
  };
}

module.exports = { canonicalRedirect, installCanonicalRedirect };
