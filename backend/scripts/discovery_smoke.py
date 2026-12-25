"""Local unconfigured-provider smoke test; requires disposable discovery-test admin."""
import requests
from urllib.parse import unquote

base = "http://localhost:8000"
s = requests.Session()
s.headers.update({"Origin": "http://localhost:3000", "Accept": "application/json"})
s.get(base + "/sanctum/csrf-cookie").raise_for_status()

def call(method, path, data=None, expected=200):
    s.headers["X-XSRF-TOKEN"] = unquote(s.cookies.get("XSRF-TOKEN"))
    r = s.request(method, base + "/api/v1" + path, json=data)
    assert r.status_code == expected, (path, r.status_code, r.text[:600])
    return r.json()

call("POST", "/auth/login", {"email": "discovery-test@example.invalid", "password": "CorrectPassword123!"})
provider = call("GET", "/discovery/providers")["data"][0]
assert not provider["available"]
search = {"name": "Adyar bakeries", "country": "India", "state": "Tamil Nadu", "city": "Chennai", "area": "Adyar", "category": "Bakery", "service": "seo", "result_limit": 10}
assert call("POST", "/discovery/searches", {**search, "pin": "invalid"}, 422)["error"]["code"] == "VALIDATION_ERROR"
assert call("POST", "/discovery/searches", search, 409)["error"]["code"] == "PROVIDER_UNAVAILABLE"
call("PATCH", "/discovery/providers/geoapify", {"enabled": True, "monthly_request_cap": 100, "monthly_credit_cap": 200})
schedule = call("POST", "/discovery/schedules", {**search, "frequency": "daily", "next_run_at": "2026-01-01T00:00:00Z"}, 201)["data"]
assert schedule["enabled"]
call("PATCH", f"/discovery/schedules/{schedule['id']}/enabled", {"enabled": False})
assert not call("GET", f"/discovery/schedules/{schedule['id']}")["data"]["enabled"]
call("PATCH", f"/discovery/schedules/{schedule['id']}/enabled", {"enabled": True})
assert call("GET", "/discovery/runs")["meta"]["total"] == 0
print("Discovery API unavailable/setup smoke passed", schedule["id"])
