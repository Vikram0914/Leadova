import { createServer } from "node:http";

const response = (res, status, body) => {
  res.writeHead(status, { "content-type": "application/json" });
  res.end(JSON.stringify(body));
};

createServer((req, res) => {
  const url = new URL(req.url ?? "/", "http://127.0.0.1:8101");
  if (url.searchParams.get("apiKey") !== "leadova_e2e_dummy_key") {
    return response(res, 401, { message: "Invalid test key" });
  }
  if (url.pathname === "/v1/geocode/autocomplete") {
    return response(res, 200, { results: [{ country_code: "in", state: "Tamil Nadu", city: "Chennai" }] });
  }
  if (url.pathname === "/v1/geocode/search") {
    return response(res, 200, { results: [{ place_id: "e2e-chennai", country_code: "in", state: "Tamil Nadu", city: "Chennai" }] });
  }
  if (url.pathname === "/v2/places") {
    if (url.searchParams.get("categories")?.includes("restaurant")) {
      return response(res, 401, { message: "Controlled provider failure" });
    }
    return response(res, 200, { features: [] });
  }
  return response(res, 404, { message: "Unexpected fixture request" });
}).listen(8101, "127.0.0.1");
