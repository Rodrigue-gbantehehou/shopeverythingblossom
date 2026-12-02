// Passenger entry point. Next.js standalone owns the HTTP server and listens
// through Node's server API, which Passenger intercepts for socket binding.
process.env.NODE_ENV = process.env.NODE_ENV || "production";
require("./.next/standalone/server.js");
